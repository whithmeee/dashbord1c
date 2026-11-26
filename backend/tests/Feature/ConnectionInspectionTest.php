<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Integration;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Support\FakeAccountingBase;

#[TestDox('Inspection of a customer base when it is connected')]
class ConnectionInspectionTest extends AdminPanelTestBase
{
    private Integration $integration;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actAsAdmin();
        $this->integration = Integration::factory()->for(Company::factory())->create(['odata_url' => 'https://base.test/odata']);
    }

    public function test_the_report_names_the_configuration_and_what_the_base_does_not_publish(): void
    {
        FakeAccountingBase::fake([], [
            'Catalog_Организации' => [['Ref_Key' => 'org-1', 'Description' => 'Наш', 'ИНН' => '7799999999']],
            'Catalog_Контрагенты' => [['Ref_Key' => 'cp-1']],
            'Catalog_Номенклатура' => [['Ref_Key' => 'item-1']],
        ]);

        $report = $this->getJson("/admin-panel/integrations/{$this->integration->id}/test")->assertOk();

        $report->assertJsonPath('status', 'warning')
            ->assertJsonPath('configuration', ['key' => 'accounting', 'label' => 'Бухгалтерия предприятия']);
        $this->assertSame('ok', $this->level($report->json(), 'connection'));
        $this->assertSame('ok', $this->level($report->json(), 'configuration'));
        $this->assertSame('warning', $this->level($report->json(), 'documents'));
        $this->assertSame('ok', $this->level($report->json(), 'read:Catalog_Контрагенты'));
        $this->assertSame('warning', $this->level($report->json(), 'read:Catalog_ДоговорыКонтрагентов'));
        $this->assertSame('ok', $this->level($report->json(), 'organizations'));
        $this->assertSame('warning', $this->level($report->json(), 'units'));
        $this->assertSame('warning', $this->level($report->json(), 'warehouses'));
        $this->assertSame('info', $this->level($report->json(), 'write'));
    }

    public function test_organizations_with_the_same_tax_number_are_reported(): void
    {
        FakeAccountingBase::fake([], [
            'Catalog_Организации' => [
                ['Ref_Key' => 'org-1', 'Description' => 'Наш', 'ИНН' => '7799999999'],
                ['Ref_Key' => 'org-2', 'Description' => 'Наш дубль', 'ИНН' => '7799999999'],
            ],
        ]);

        $report = $this->getJson("/admin-panel/integrations/{$this->integration->id}/test")->json();
        $check = $this->check($report, 'organizations');

        $this->assertSame('warning', $check['level']);
        $this->assertStringContainsString('7799999999', $check['message']);
    }

    public function test_a_wrong_password_stops_the_inspection_with_a_clear_reason(): void
    {
        Http::fake(['*' => Http::response('', 401)]);

        $report = $this->getJson("/admin-panel/integrations/{$this->integration->id}/test")->assertOk()->json();

        $this->assertSame('error', $report['status']);
        $this->assertNull($report['configuration']);
        $this->assertCount(1, $report['checks']);
        $this->assertStringContainsString('Логин или пароль не подошли', $report['checks'][0]['message']);
    }

    public function test_a_published_service_without_objects_reports_an_empty_publication(): void
    {
        $metadata = '<edmx:Edmx xmlns:edmx="http://schemas.microsoft.com/ado/2007/06/edmx">'
            .'<edmx:DataServices><Schema xmlns="http://schemas.microsoft.com/ado/2008/09/edm" Namespace="StandardODATA">'
            .'<EntityContainer Name="StandardODATA"/></Schema></edmx:DataServices></edmx:Edmx>';
        Http::fake(['*' => Http::response($metadata)]);

        $report = $this->getJson("/admin-panel/integrations/{$this->integration->id}/test")->assertOk()->json();

        $this->assertSame('error', $report['status']);
        $this->assertSame('ok', $this->level($report, 'connection'));
        $this->assertSame('error', $this->level($report, 'publication'));
    }

    public function test_an_unknown_configuration_lists_the_missing_objects(): void
    {
        $metadata = '<?xml version="1.0"?><edmx:Edmx xmlns:edmx="http://schemas.microsoft.com/ado/2007/06/edmx" Version="1.0"><edmx:DataServices>'
            .'<Schema xmlns="http://schemas.microsoft.com/ado/2008/09/edm" Namespace="StandardODATA">'
            .'<EntityType Name="Catalog_Номенклатура"><Property Name="Ref_Key" Type="Edm.Guid"/></EntityType>'
            .'<EntityContainer Name="Container"><EntitySet Name="Catalog_Номенклатура" EntityType="StandardODATA.Catalog_Номенклатура"/></EntityContainer>'
            .'</Schema></edmx:DataServices></edmx:Edmx>';
        Http::fake(['*' => Http::response($metadata)]);

        $report = $this->getJson("/admin-panel/integrations/{$this->integration->id}/test")->json();
        $check = $this->check($report, 'configuration');

        $this->assertSame('error', $report['status']);
        $this->assertSame('error', $check['level']);
        $this->assertStringContainsString('Catalog_Контрагенты', $check['message']);
        $this->assertStringContainsString('Catalog_Организации', $check['message']);
    }

    public function test_the_report_recognizes_unf_from_the_schema_with_a_different_label(): void
    {
        $this->integration->update(['config_name' => 'Бухгалтерия']);
        $metadata = str_replace('ПоступлениеТоваровУслуг', 'ПриходнаяНакладная', FakeAccountingBase::METADATA);
        Http::fake(function (Request $request) use ($metadata) {
            return str_contains($request->url(), '$metadata')
                ? Http::response($metadata)
                : Http::response(['value' => [['Ref_Key' => 'row-1']]]);
        });

        $report = $this->getJson("/admin-panel/integrations/{$this->integration->id}/test")->assertOk();

        $report->assertJsonPath('configuration', ['key' => 'unf', 'label' => 'Управление нашей фирмой']);
        $this->assertSame('ok', $this->level($report->json(), 'configuration'));
        $this->assertSame('warning', $this->level($report->json(), 'write'));
    }

    public function test_missing_read_rights_on_a_catalog_are_an_error(): void
    {
        Http::fake(function (Request $request) {
            $url = urldecode($request->url());

            return match (true) {
                str_contains($url, '$metadata') => Http::response(FakeAccountingBase::METADATA),
                str_contains($url, 'Catalog_Контрагенты') => Http::response('', 403),
                default => Http::response(['value' => [['Ref_Key' => 'row-1']]]),
            };
        });

        $report = $this->getJson("/admin-panel/integrations/{$this->integration->id}/test")->json();
        $check = $this->check($report, 'read:Catalog_Контрагенты');

        $this->assertSame('error', $report['status']);
        $this->assertSame('error', $check['level']);
        $this->assertStringContainsString('нет прав на чтение', $check['message']);
    }

    public function test_the_inspection_reads_the_schema_again_instead_of_the_cached_one(): void
    {
        $unpublished = false;
        Http::fake(function () use (&$unpublished) {
            return $unpublished ? Http::response('', 404) : Http::response(FakeAccountingBase::METADATA);
        });
        $this->getJson("/admin-panel/integrations/{$this->integration->id}/test")->assertOk();

        $unpublished = true;
        $report = $this->getJson("/admin-panel/integrations/{$this->integration->id}/test")->json();

        $this->assertSame('error', $report['status']);
        $this->assertStringContainsString('Адрес OData не найден', $report['checks'][0]['message']);
    }

    private function check(array $report, string $key): array
    {
        return collect($report['checks'])->firstWhere('key', $key);
    }

    private function level(array $report, string $key): string
    {
        return $this->check($report, $key)['level'];
    }
}
