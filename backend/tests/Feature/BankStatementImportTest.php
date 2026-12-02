<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BankExchangeFile;
use Tests\Support\BankStatementMetadata;
use Tests\TestCase;

class BankStatementImportTest extends TestCase
{
    use RefreshDatabase;

    private const ACCOUNT_NUMBER = '40702810000000000001';

    private const ACCOUNT = 'a1407ca0-086b-497b-9f75-b15b05543000';

    private const OWNER = 'b1407ca0-086b-497b-9f75-b15b05543000';

    private const PARTY = 'c1407ca0-086b-497b-9f75-b15b05543000';

    private const CONTRACT = 'd1407ca0-086b-497b-9f75-b15b05543000';

    private const RUB = 'e1407ca0-086b-497b-9f75-b15b05543000';

    #[DataProvider('connections')]
    public function test_preview_review_and_unposted_payment_for_each_configuration(string $profile, string $url, array $map): void
    {
        $base = $this->login($url);
        $writes = [];
        $this->fake($profile, $map, $writes);
        $preview = $this->preview($base)->assertOk()
            ->assertJsonPath('balanced', true)->assertJsonCount(3, 'rows')
            ->assertJsonPath('rows.0.direction', 'incoming')->assertJsonPath('rows.0.amount_minor', 125025)
            ->assertJsonPath('rows.0.parties.0.key', self::PARTY)->assertJsonPath('rows.1.status', 'ready')
            ->assertJsonPath('rows.2.status', 'manual')->json('id');
        self::assertCount(0, $writes);

        $url = "/api/bank-statements/{$preview}/write";
        $selection = ['integration_id' => $base->id, 'party' => self::PARTY];
        $this->postJson($url, ['row' => 3] + $selection)->assertUnprocessable();
        $this->postJson($url, ['row' => 1, 'party' => self::OWNER] + $selection)->assertUnprocessable();
        $this->postJson($url, ['row' => 1] + $selection)->assertOk()->assertJsonPath('status', 'written');
        $this->postJson($url, ['row' => 1] + $selection)->assertOk()->assertJsonPath('status', 'duplicate');
        $exchange = $this->post('/api/bank-statements/preview', [
            'integration_id' => $base->id, 'file' => BankExchangeFile::upload(),
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('rows.0.status', 'duplicate')->assertJsonPath('rows.1.status', 'ready')->json('id');
        $this->postJson("/api/bank-statements/{$exchange}/write", ['row' => 2] + $selection)->assertOk()->assertJsonPath('status', 'written');
        $this->assertDatabaseCount('bank_statement_writes', 2);
        $this->preview($base)->assertOk()->assertJsonPath('rows.0.status', 'duplicate');

        self::assertCount(2, $writes);
        foreach (array_values($writes) as [$request, $payload]) {
            $outgoing = str_contains(urldecode($request), $map['outgoing']);
            self::assertFalse($payload['Posted']);
            self::assertSame($outgoing ? $map['out_op'] : $map['in_op'], $payload['ВидОперации']);
            self::assertSame(self::ACCOUNT, $payload[$map['account']]);
            self::assertSame(self::PARTY, $payload[$map['party']]);
            self::assertSame(self::CONTRACT, $payload['РасшифровкаПлатежа'][0][$map['contract']]);
        }
    }

    public function test_ambiguous_network_result_blocks_retry_and_preview_belongs_to_its_author(): void
    {
        [$profile, $url, $map] = self::connections()['БП'];
        $base = $this->login($url);
        $writes = [];
        $this->fake($profile, $map, $writes, failing: true);
        $preview = $this->preview($base)->assertOk()->json('id');
        $url = "/api/bank-statements/{$preview}/write";
        $data = ['integration_id' => $base->id, 'party' => self::PARTY, 'row' => 1];
        $this->postJson($url, $data)->assertOk()->assertJsonPath('status', 'uncertain');
        $this->postJson($url, $data)->assertOk()->assertJsonPath('status', 'uncertain');
        $this->preview($base)->assertOk()->assertJsonPath('rows.0.status', 'uncertain');
        self::assertCount(1, $writes);

        $employee = Employee::factory()->for($base->company)->create(['sections' => ['documents']]);
        $this->app['auth']->forgetGuards();
        $this->actingAs($employee, 'employee');
        $this->postJson($url, $data)->assertUnprocessable();
    }

    public function test_preview_flags_an_existing_one_c_payment_and_blocks_an_unbalanced_statement(): void
    {
        [$profile, $url, $map] = self::connections()['БП'];
        $base = $this->login($url);
        $writes = [];
        $this->fake($profile, $map, $writes, existing: true);
        $this->preview($base)->assertOk()->assertJsonPath('rows.0.status', 'duplicate');
        $id = $this->preview($base, '1700,00')->assertOk()->assertJsonPath('balanced', false)->json('id');
        $this->postJson("/api/bank-statements/{$id}/write", [
            'integration_id' => $base->id, 'row' => 2, 'party' => self::PARTY,
        ])->assertUnprocessable();
        self::assertCount(0, $writes);
    }

    public function test_unfamiliar_csv_returns_columns_before_contacting_one_c(): void
    {
        $base = $this->login('https://bp.test/odata');
        $writes = [];
        $this->fake('accounting', self::connections()['БП'][2], $writes);
        $file = UploadedFile::fake()->createWithContent('table.csv', "Дата;Сумма;ИНН;Счёт контрагента;Номер\n30.11.2026;100;7700000002;40702810000000000002;1");
        $upload = ['integration_id' => $base->id, 'file' => $file];
        $layout = $this->post('/api/bank-statements/preview', $upload, ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('kind', 'mapping')->assertJsonPath('suggestions.date', 0)->assertJsonPath('suggestions.amount', 1);
        Http::assertNothingSent();

        $this->post('/api/bank-statements/preview', $upload + [
            'account' => self::ACCOUNT_NUMBER, 'header' => 1, 'mode' => 'signed',
            'mapping' => $layout->json('suggestions'), 'opening' => '100', 'closing' => '200',
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('balanced', true)->assertJsonPath('rows.0.status', 'ready');
    }

    public static function connections(): array
    {
        $bp = ['incoming' => 'Document_ПоступлениеНаРасчетныйСчет', 'outgoing' => 'Document_СписаниеСРасчетногоСчета',
            'in_op' => 'ОплатаПокупателя', 'out_op' => 'ОплатаПоставщику', 'account' => 'СчетОрганизации_Key', 'party' => 'Контрагент',
            'currency' => 'ВалютаДокумента_Key', 'contract' => 'ДоговорКонтрагента_Key', 'settlement' => 'СуммаВзаиморасчетов'];
        $unf = ['incoming' => 'Document_ПоступлениеНаСчет', 'outgoing' => 'Document_РасходСоСчета',
            'in_op' => 'ОтПокупателя', 'out_op' => 'Поставщику', 'account' => 'БанковскийСчет_Key', 'party' => 'Контрагент_Key',
            'currency' => 'ВалютаДенежныхСредств_Key', 'contract' => 'Договор_Key', 'settlement' => 'СуммаРасчетов'];

        return [
            'БП' => ['accounting', 'https://bp.test/odata', $bp],
            'УНФ' => ['unf', 'https://unf.test/odata', $unf],
            'Фреш' => ['accounting', 'https://1cfresh.com/a/ea/1234/odata/standard.odata', $bp],
        ];
    }

    private function login(string $url): Integration
    {
        $company = Company::factory()->create();
        $this->actingAs($company, 'company');

        return Integration::factory()->for($company)->create(['odata_url' => $url]);
    }

    private function preview(Integration $base, string $closing = '1730,25'): TestResponse
    {
        $csv = <<<'CSV'
1;2;3;4;5;6;7;8;9;10
Входящий остаток;30.11.2026;;;;;;;1000,00;
30.11.2026;001;;"Банк A\Банк Б";"Наша организация\Контрагент";"7700000001\7700000002";"ACCOUNT\40702810000";;1250,25;"Оплата; по договору"
;;;;;;000000002;;;за услуги
30.11.2026;002;;"Банк A\Банк Б";"Наша организация\Контрагент";"7700000001\7700000002";"ACCOUNT\40702810000000000002";500,00;;Оплата поставщику
30.11.2026;003;;"Банк A\Банк Б";"Наша организация\Контрагент";"7700000001\7700000002";"ACCOUNT\40702810000000000002";20,00;;Комиссия банка
Итого обороты;;;;;;;;;
Исходящий остаток;;;;;;;;CLOSING;
CSV;
        $file = UploadedFile::fake()->createWithContent('statement_'.self::ACCOUNT_NUMBER.'.csv', str_replace(
            ['ACCOUNT', 'CLOSING'], [self::ACCOUNT_NUMBER, $closing], $csv,
        ));

        return $this->post('/api/bank-statements/preview', ['integration_id' => $base->id, 'file' => $file], ['Accept' => 'application/json']);
    }

    private function fake(string $profile, array $map, array &$writes, bool $failing = false, bool $existing = false): void
    {
        $metadata = BankStatementMetadata::build($profile, $map);
        Http::fake(function (Request $request) use ($metadata, $map, &$writes, $failing, $existing) {
            $url = urldecode($request->url());
            $rows = match (true) {
                str_contains($url, 'Catalog_Валюты?') => [['Ref_Key' => self::RUB]],
                str_contains($url, 'Catalog_БанковскиеСчета?') => [['Ref_Key' => self::ACCOUNT, 'Owner' => self::OWNER, 'ВалютаДенежныхСредств_Key' => self::RUB]],
                str_contains($url, 'Catalog_Организации?') => [['Ref_Key' => self::OWNER, 'ИНН' => '7700000001', 'Description' => 'Наша организация']],
                str_contains($url, 'Catalog_Контрагенты?') => [['Ref_Key' => self::PARTY, 'ИНН' => '7700000002', 'Description' => 'Контрагент']],
                str_contains($url, 'Catalog_ДоговорыКонтрагентов?') => [['Ref_Key' => self::CONTRACT, 'Owner_Key' => self::PARTY, 'Организация_Key' => self::OWNER, 'ВалютаВзаиморасчетов_Key' => self::RUB]],
                $existing && str_contains($url, $map['incoming'].'?') => [['Date' => '2026-11-30T00:00:00', 'СуммаДокумента' => 1250.25, 'НомерВходящегоДокумента' => '1']],
                default => [],
            };

            if (str_contains($url, '$metadata')) {
                return Http::response($metadata);
            }
            if ($request->method() === 'POST') {
                $writes[] = [$request->url(), $request->data()];

                return $failing ? Http::response([], 502) : Http::response(['Ref_Key' => self::CONTRACT, 'Number' => '001'], 201);
            }

            return Http::response(['value' => $rows]);
        });
    }
}
