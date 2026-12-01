<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class ReceivablesCheckExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_check_links_open_counterparties_and_export_includes_all_rows_of_that_check(): void
    {
        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create(['odata_url' => 'https://1cfresh.com/a/ea/123/odata/standard.odata/']);
        $this->actingAs($company, 'company');
        $issues = array_map(fn (int $index): array => [
            'check' => 'partial',
            'counterparty_key' => sprintf('7c3ffc88-16c9-11f1-a49b-aa6d2775%04x', $index),
            'counterparty' => "Покупатель {$index}",
            'shipped' => 600.5,
            'paid' => 200.25,
            'outstanding' => 400.25,
            'message' => 'Оплачено частично',
            'settlement' => ['debt' => 400.25, 'advance' => 300.25, 'due' => 100, 'as_of' => '2026-11-30'],
        ], range(1, 201));
        $issues[] = ['check' => 'unpaid', 'counterparty' => 'Из другой проверки'] + $issues[0];
        Cache::put($integration->onecCacheKey('receivables:v4:2026-11'), ['issues' => $issues, 'basis' => 'settlements']);

        $query = "?integration_id={$integration->id}&month=2026-11";
        $this->getJson('/api/receivables/checks/partial'.$query)->assertOk()
            ->assertJsonPath('total', 201)
            ->assertJsonCount(200, 'items')
            ->assertJsonPath('items.0.open_url', 'https://1cfresh.com/a/ea/123/#e1cib/data/Catalog.Контрагенты?ref=a49baa6d2775000111f116c97c3ffc88');

        $xlsx = $this->get('/api/receivables/checks/partial/export'.$query)->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="receivables-partial-2026-11.xlsx"');
        $path = tempnam(sys_get_temp_dir(), 'receivables-test');
        try {
            file_put_contents($path, $xlsx->getContent());
            $sheet = IOFactory::load($path)->getActiveSheet();
            $this->assertSame(202, $sheet->getHighestDataRow());
            $this->assertSame('Начислено', $sheet->getCell('B1')->getValue());
            $this->assertSame('Покупатель 201', $sheet->getCell('A202')->getValue());
            $this->assertSame(400.25, $sheet->getCell('D202')->getValue());
            $this->assertSame('Незачтённый аванс', $sheet->getCell('G1')->getValue());
            $this->assertSame(300.25, $sheet->getCell('G202')->getValue());
            $this->assertSame(100.0, $sheet->getCell('H202')->getValue());
            $this->assertSame('2026-11-30', $sheet->getCell('I202')->getValue());
        } finally {
            @unlink($path);
        }

        $this->getJson('/api/receivables/checks/unknown/export'.$query)->assertNotFound();
    }
}
