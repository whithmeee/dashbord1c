<?php

namespace Tests\Feature;

use App\Models\Integration;
use App\Services\OneCClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OneCPagesOrderTest extends TestCase
{
    use RefreshDatabase;

    private OneCClient $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = new OneCClient(Integration::factory()->create(['odata_url' => 'https://base.test/odata']));
        Http::fake(['*' => Http::response(['value' => []])]);
    }

    private function sentUrl(): string
    {
        $urls = Http::recorded()->map(fn (array $pair): string => urldecode($pair[0]->url()));

        return (string) $urls->last();
    }

    public function test_paged_catalog_is_read_in_a_stable_order_so_pages_do_not_repeat_or_skip_rows(): void
    {
        $this->client->fetchAll('Catalog_Контрагенты', ['$select' => 'Ref_Key'], 1);

        $this->assertStringContainsString('$orderby=Ref_Key', $this->sentUrl());
    }

    public function test_paged_documents_and_windows_are_ordered_by_key(): void
    {
        $this->client->fetchAll('Document_РеализацияТоваровУслуг', [], 1);
        $this->assertStringContainsString('$orderby=Ref_Key', $this->sentUrl());

        $this->client->fetchWindows('Document_РеализацияТоваровУслуг', [['$select' => 'Date']], 1, 1);
        $this->assertStringContainsString('$orderby=Ref_Key', $this->sentUrl());
    }

    public function test_an_explicit_order_registers_and_virtual_tables_are_left_alone(): void
    {
        $this->client->fetchAll('Catalog_Контрагенты', ['$orderby' => 'Description'], 1);
        $this->assertStringContainsString('$orderby=Description', $this->sentUrl());
        $this->assertStringNotContainsString('Ref_Key', $this->sentUrl());

        $this->client->fetchAll('AccumulationRegister_Продажи_RecordType', [], 1);
        $this->assertStringNotContainsString('$orderby', $this->sentUrl());

        $this->client->fetchAll('AccumulationRegister_Продажи', [], 1, '/Turnovers()');
        $this->assertStringNotContainsString('$orderby', $this->sentUrl());
    }

    public function test_a_transient_server_error_is_retried_before_the_read_fails(): void
    {
        Http::swap(new Factory);
        Http::fake(['*' => Http::sequence()->push('', 500)->push(['value' => [['Ref_Key' => 'a']]])]);

        $rows = $this->client->fetchAll('Catalog_Контрагенты', [], 1);

        $this->assertSame([['Ref_Key' => 'a']], $rows);
    }
}
