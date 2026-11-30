<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class ReceivablesAgingTest extends TestCase
{
    use RefreshDatabase;

    private const FIELDS = '<Property Name="Ref_Key" Type="Edm.Guid"/><Property Name="Date" Type="Edm.DateTime"/>'
        .'<Property Name="Контрагент_Key" Type="Edm.Guid"/><Property Name="СуммаДокумента" Type="Edm.Decimal"/>';

    private Integration $integration;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::factory()->create();
        $this->integration = Integration::factory()->for($company)->create(['odata_url' => 'https://base.test/odata']);
        $this->actingAs($company, 'company');
        $this->fakeBase();
    }

    private function fakeBase(): void
    {
        $metadata = '<?xml version="1.0" encoding="UTF-8"?><edmx:Edmx xmlns:edmx="http://schemas.microsoft.com/ado/2007/06/edmx" Version="1.0">'
            .'<edmx:DataServices><Schema xmlns="http://schemas.microsoft.com/ado/2008/09/edm" Namespace="StandardODATA">'
            .'<EntityType Name="Catalog_Контрагенты"><Property Name="Ref_Key" Type="Edm.Guid"/><Property Name="Description" Type="Edm.String"/></EntityType>'
            .'<EntityType Name="Document_РеализацияТоваровУслуг">'.self::FIELDS.'</EntityType>'
            .'<EntityType Name="Document_ПоступлениеНаРасчетныйСчет">'.self::FIELDS.'</EntityType>'
            .'<EntityContainer Name="Container">'.collect(['Catalog_Контрагенты', 'Document_РеализацияТоваровУслуг', 'Document_ПоступлениеНаРасчетныйСчет'])
                ->map(fn (string $name): string => "<EntitySet Name=\"{$name}\" EntityType=\"StandardODATA.{$name}\"/>")
                ->implode('')
            .'</EntityContainer></Schema></edmx:DataServices></edmx:Edmx>';
        $sale = fn (string $buyer, string $date, int $amount): array => ['Ref_Key' => "sale-{$buyer}-{$date}", 'Контрагент_Key' => $buyer, 'Date' => "{$date}T00:00:00", 'СуммаДокумента' => $amount];

        Http::fake(function (Request $request) use ($metadata, $sale) {
            $url = urldecode($request->url());

            return match (true) {
                str_contains($url, '$metadata') => Http::response($metadata),
                str_contains($url, 'Catalog_Контрагенты') => Http::response(['value' => [
                    ['Ref_Key' => 'late-buyer', 'Description' => 'ООО Давний долг'],
                    ['Ref_Key' => 'fresh-buyer', 'Description' => 'ООО Свежий долг'],
                ]]),
                str_contains($url, 'Document_Реализация') => Http::response(['value' => [
                    $sale('late-buyer', '2026-05-15', 1000),
                    $sale('late-buyer', '2026-08-20', 500),
                    $sale('fresh-buyer', '2026-09-20', 300),
                ]]),
                default => Http::response(['value' => [$sale('late-buyer', '2026-06-01', 400)]]),
            };
        });
    }

    public function test_summary_splits_the_unpaid_debt_by_age(): void
    {
        $this->getJson($this->url('/api/receivables'))->assertOk()
            ->assertJsonPath('aging.as_of', '2026-09-30')
            ->assertJsonPath('aging.complete', false)
            ->assertJsonPath('aging.total', 1400)
            ->assertJsonPath('aging.buckets.0.amount', 300)
            ->assertJsonPath('aging.buckets.1.amount', 500)
            ->assertJsonPath('aging.buckets.2.amount', 0)
            ->assertJsonPath('aging.buckets.3.amount', 600)
            ->assertJsonMissingPath('debtors');
    }

    public function test_debtors_older_than_ninety_days_are_listed_with_their_age_split(): void
    {
        $this->getJson($this->url('/api/receivables/checks/long_overdue'))->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('items.0.counterparty', 'ООО Давний долг')
            ->assertJsonPath('items.0.outstanding', 1100)
            ->assertJsonPath('items.0.buckets.d90_plus', 600)
            ->assertJsonPath('items.0.buckets.d31_60', 500);
    }

    public function test_export_lists_every_debtor_in_an_excel_file(): void
    {
        $response = $this->get($this->url('/api/receivables/export'))->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'aging');
        file_put_contents($path, $response->getContent());
        $sheet = IOFactory::load($path)->getActiveSheet();
        @unlink($path);

        $this->assertSame('Покупатель', $sheet->getCell('A1')->getValue());
        $this->assertSame('ООО Давний долг', $sheet->getCell('A2')->getValue());
        $this->assertEquals(1100, $sheet->getCell('F2')->getValue());
        $this->assertSame('ООО Свежий долг', $sheet->getCell('A3')->getValue());
    }

    public function test_automation_compares_the_aged_amount_and_reports_partial_coverage(): void
    {
        $this->travelTo(now()->parse('2026-09-30 09:00:00 UTC'));
        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create(['odata_url' => 'https://base.test/odata']);
        $assignee = Employee::factory()->for($company)->create();
        $this->actingAs($company, 'company');

        $input = [
            'integration_id' => $integration->id,
            'employee_id' => $assignee->id,
            'minimum_amount' => 600,
            'age' => 60,
            'time' => '09:00',
            'weekdays' => true,
            'timezone' => 'UTC',
        ];

        $rule = $this->postJson('/api/automation/rules', $input)->assertCreated()->json('id');

        $this->postJson("/api/automation/rules/{$rule}/preview")->assertOk()->assertExactJson([
            'complete' => false, 'total' => 0, 'items' => [],
        ]);

        $input['minimum_amount'] = 599.99;
        $rule = $this->postJson('/api/automation/rules', $input)->assertCreated()->json('id');

        $this->postJson("/api/automation/rules/{$rule}/preview")->assertOk()->assertExactJson([
            'complete' => false,
            'total' => 1,
            'items' => [[
                'counterparty_key' => 'late-buyer',
                'counterparty' => 'ООО Давний долг',
                'amount' => 600,
                'age' => 60,
                'open_url' => null,
            ]],
        ]);
        $this->assertDatabaseCount('automation_tasks', 0);
    }

    private function url(string $path): string
    {
        return $path.'?'.http_build_query(['integration_id' => $this->integration->id, 'month' => '2026-09']);
    }
}
