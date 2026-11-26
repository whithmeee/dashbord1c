<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class MonthCloseActionsTest extends TestCase
{
    use RefreshDatabase;

    private const SALE = '7c3ffc88-16c9-11f1-a49b-aa6d27756d10';

    private Integration $integration;

    protected function setUp(): void
    {
        parent::setUp();
        $company = Company::factory()->create();
        $this->integration = Integration::factory()->for($company)->create(['odata_url' => 'https://actions.test/base/odata/standard.odata']);
        $this->actingAs($company, 'company');
        $this->base([
            $this->document(self::SALE, ['Posted' => false, 'Number' => '=1+1', 'СуммаДокумента' => 1234.5]),
            $this->document('plain-key', ['Posted' => false]),
        ]);
    }

    public function test_every_problem_document_carries_a_link_to_open_it_in_1c(): void
    {
        $this->fetch('/checks/unposted')->assertOk()
            ->assertJsonPath('items.0.open_url', 'https://actions.test/base/#e1cib/data/Document.РеализацияТоваровУслуг?ref=a49baa6d27756d1011f116c97c3ffc88')
            ->assertJsonPath('items.1.open_url', null);
    }

    public function test_problems_are_exported_as_an_excel_friendly_csv_with_links(): void
    {
        $response = $this->fetch('/checks/unposted/export')->assertOk();

        $this->assertStringStartsWith('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('month-close-unposted-2026-09.csv', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith("\xEF\xBB\xBF", $response->getContent());
        $rows = array_map(
            fn (string $line): array => str_getcsv($line, ';', '"', ''),
            explode("\n", rtrim(substr($response->getContent(), 3))),
        );
        $this->assertSame(['Вид документа', 'Номер', 'Дата', 'Сумма', 'Замечание', 'Ссылка в 1С'], $rows[0]);
        $this->assertSame([
            'Реализация товаров и услуг',
            "'=1+1",
            '2026-09-10',
            '1234,5',
            'Документ не проведён.',
            'https://actions.test/base/#e1cib/data/Document.РеализацияТоваровУслуг?ref=a49baa6d27756d1011f116c97c3ffc88',
        ], $rows[1]);
        $this->assertSame('', $rows[2][5]);
        Http::assertNotSent(fn (Request $request): bool => $request->method() !== 'GET');
    }

    public function test_unknown_check_cannot_be_exported(): void
    {
        $this->fetch('/checks/unknown/export')->assertNotFound();
    }

    public function test_foreign_database_cannot_be_exported(): void
    {
        $foreign = Integration::factory()->for(Company::factory()->create())->create();

        $this->getJson('/api/month-close/checks/unposted/export?'.http_build_query(['integration_id' => $foreign->id, 'month' => '2026-09']))
            ->assertNotFound();
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function base(array $rows): void
    {
        $fields = ['Ref_Key', 'Number', 'Date', 'Posted', 'DeletionMark', 'Контрагент_Key', 'СуммаДокумента'];
        $properties = implode('', array_map(fn ($field) => "<Property Name=\"{$field}\" Type=\"Edm.String\"/>", $fields));
        $xml = '<Schema Namespace="StandardODATA"><EntityType Name="Document_РеализацияТоваровУслуг">'.$properties.'</EntityType>'
            .'<EntityContainer Name="Container"><EntitySet Name="Document_РеализацияТоваровУслуг" EntityType="StandardODATA.Document_РеализацияТоваровУслуг"/></EntityContainer></Schema>';

        Http::fake(fn (Request $request) => str_contains($request->url(), '$metadata')
            ? Http::response($xml)
            : Http::response(['value' => basename(urldecode(parse_url($request->url(), PHP_URL_PATH))) === 'Document_РеализацияТоваровУслуг' ? $rows : []]));
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function document(string $key, array $extra = []): array
    {
        return $extra + [
            'Ref_Key' => $key,
            'Number' => $key,
            'Date' => '2026-09-10T00:00:00',
            'Posted' => true,
            'Контрагент_Key' => 'cccccccc-cccc-cccc-cccc-cccccccccccc',
            'СуммаДокумента' => 100,
        ];
    }

    private function fetch(string $suffix): TestResponse
    {
        return $this->getJson('/api/month-close'.$suffix.'?'.http_build_query(['integration_id' => $this->integration->id, 'month' => '2026-09']));
    }
}
