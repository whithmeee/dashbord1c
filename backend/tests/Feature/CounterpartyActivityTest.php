<?php

namespace Tests\Feature;

use App\Models\Integration;
use App\Services\CounterpartyActivity;
use App\Services\DataQualityRules;
use App\Services\OneCClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CounterpartyActivityTest extends TestCase
{
    use RefreshDatabase;

    private const SCHEMA = [
        'Document_РеализацияТоваровУслуг' => ['Date' => 'DateTime', 'DeletionMark' => 'Boolean', 'Контрагент_Key' => 'Guid'],
        'Document_ПоступлениеНаРасчетныйСчет' => ['Date' => 'DateTime', 'Контрагент_Key' => 'Guid'],
    ];

    private OneCClient $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = new OneCClient(Integration::factory()->create(['odata_url' => 'https://base.test/odata']));
    }

    public function test_counterparties_with_documents_of_the_last_year_are_collected_from_every_document_kind_the_base_has(): void
    {
        Http::fake(fn (Request $request) => str_contains(urldecode($request->url()), 'Реализация')
            ? Http::response(['value' => [['Контрагент_Key' => 'sold-to']]])
            : Http::response(['value' => [['Контрагент_Key' => 'paid-by'], ['Контрагент_Key' => 'sold-to'], ['Контрагент_Key' => '']]]));

        $keys = (new CounterpartyActivity)->tradeByCounterparty($this->client, self::SCHEMA);

        $this->assertSame(['sold-to' => true, 'paid-by' => false], $keys);
        Http::assertSent(fn (Request $request): bool => str_contains(urldecode($request->url()), 'DeletionMark eq false'));
    }

    public function test_one_unreadable_document_kind_does_not_hide_the_others(): void
    {
        Http::fake(fn (Request $request) => str_contains(urldecode($request->url()), 'Реализация')
            ? Http::response('', 500)
            : Http::response(['value' => [['Контрагент_Key' => 'paid-by']]]));

        $this->assertSame(['paid-by'], array_keys((new CounterpartyActivity)->tradeByCounterparty($this->client, self::SCHEMA)));
    }

    public function test_activity_is_unknown_when_no_document_kind_can_be_read(): void
    {
        Http::fake(['*' => Http::response('', 500)]);

        $this->assertNull((new CounterpartyActivity)->tradeByCounterparty($this->client, self::SCHEMA));
        $this->assertNull((new CounterpartyActivity)->tradeByCounterparty($this->client, []));
    }

    public function test_authorities_need_contract_checks_only_when_trade_documents_are_found(): void
    {
        $capabilities = ['tax_details' => true, 'inn_validation' => false, 'kpp_validation' => false, 'legal_type' => true, 'contracts' => true];
        $rows = [
            ['Ref_Key' => 'tax', 'Description' => 'МИ ФНС России по управлению долгом', 'ЮридическоеФизическоеЛицо' => 'ЮридическоеЛицо'],
            ['Ref_Key' => 'social', 'Description' => 'ОСФР по г. Москве и Московской области'],
            ['Ref_Key' => 'treasury', 'Description' => 'УФК по Московской области (ОСФР по г. Москве и Московской области)'],
            ['Ref_Key' => 'commercial-tax', 'Description' => 'МИФНС России № 21 по г. Москве'],
            ['Ref_Key' => 'company', 'Description' => 'СФР России ООО'],
        ];
        $activity = ['tax' => false, 'social' => false, 'treasury' => false, 'commercial-tax' => true, 'company' => false];

        $rules = new DataQualityRules;
        $issues = $rules->inspect($rows, [], $capabilities, $activity);
        $ids = array_column($issues, 'id');

        $this->assertContains('missing_inn:tax', $ids);
        $this->assertEqualsCanonicalizing(
            ['missing_contract:commercial-tax', 'missing_contract:company'],
            array_values(array_filter($ids, fn (string $id): bool => str_starts_with($id, 'missing_contract:'))),
        );

        $withoutActivity = array_column($rules->inspect($rows, [], $capabilities), 'id');
        $this->assertNotContains('missing_contract:tax', $withoutActivity);
    }

    public function test_the_contract_warning_is_only_for_counterparties_that_had_documents(): void
    {
        $capabilities = ['tax_details' => false, 'inn_validation' => false, 'kpp_validation' => false, 'legal_type' => false, 'contracts' => true];
        $rows = [['Ref_Key' => 'busy', 'Description' => 'Рабочий'], ['Ref_Key' => 'idle', 'Description' => 'Без документов']];
        $rules = new DataQualityRules;

        $withActivity = array_map(fn ($issue): string => $issue->objectId, $rules->inspect($rows, [], $capabilities, ['busy' => true]));
        $unknown = array_map(fn ($issue): string => $issue->objectId, $rules->inspect($rows, [], $capabilities, null));

        $this->assertSame(['busy'], $withActivity);
        $this->assertEqualsCanonicalizing(['busy', 'idle'], $unknown);
    }
}
