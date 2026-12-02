<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FakeAccountingBase;
use Tests\TestCase;

class UnfCashOrderTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('orders')]
    public function test_cash_order_upload_and_write_use_a_verified_operation_and_payment_breakdown(
        bool $incoming, string $title, string $type, string $entity, string $operation, string $partyField,
    ): void {
        $this->fakeBase($incoming, $entity, $operation);
        $response = $this->upload($title)->assertAccepted()
            ->assertJsonPath('data.type', $type)
            ->assertJsonPath('kind.has_items', false)
            ->assertJsonPath('data.cash.cash_key', 'cash-1')
            ->assertJsonPath('data.buyer.ref_key', 'org')
            ->assertJsonPath('data.counterparty.ref_key', 'party')
            ->assertJsonPath('ready', true);

        $this->postJson('/api/documents/'.$response->json('id').'/write')->assertOk()->assertJsonPath('status', 'written');
        [$request] = Http::recorded(fn (Request $request): bool => $request->method() === 'POST'
            && str_contains(urldecode($request->url()), $entity.'?'))->sole();
        $this->assertSame($operation, $request['ВидОперации']);
        $this->assertSame('cash-1', $request['Касса_Key']);
        $this->assertSame('rub', $request['ВалютаДенежныхСредств_Key']);
        $this->assertSame('Контрагент', $request[$partyField]);
        $this->assertSame('Договор поставки', $request['Основание']);
        $this->assertSame('Договор поставки', $request['Приложение']);
        $this->assertFalse($request['Posted']);
        $this->assertArrayNotHasKey('Number', $request->data());
        $this->assertArrayNotHasKey('Запасы', $request->data());
        $row = $request['РасшифровкаПлатежа'][0];
        $this->assertSame('contract', $row['Договор_Key']);
        $this->assertSame(1200.0, (float) $row['СуммаПлатежа']);
        $this->assertSame(200.0, (float) $row['СуммаНДС']);
        $this->assertSame('vat-20', $row['СтавкаНДС_Key']);
    }

    public function test_multiple_cash_desks_require_selection_and_other_operations_are_blocked(): void
    {
        $this->fakeBase(true, 'Document_ПоступлениеВКассу', 'ОтПокупателя', cashCount: 2, supported: false);
        $response = $this->upload('Приходный кассовый ордер')->assertAccepted()
            ->assertJsonPath('data.cash.cash_key', null)
            ->assertJsonCount(2, 'data.cash.options')
            ->assertJsonPath('ready', false);

        $fields = array_column($response->json('issues'), 'field');
        $this->assertContains('cash.cash_key', $fields);
        $this->assertContains('cash.operation', $fields);
        $this->postJson('/api/documents/'.$response->json('id').'/write')->assertUnprocessable();
        Http::assertNotSent(fn (Request $request): bool => $request->method() === 'POST' && str_contains(urldecode($request->url()), 'Document_'));
    }

    public function test_cash_drafts_use_only_the_selected_company_database(): void
    {
        $entity = 'Document_ПоступлениеВКассу';
        $this->fakeBase(true, $entity, 'ОтПокупателя');
        $first = Integration::factory()->for(Company::factory())->create(['odata_url' => 'https://first.test/odata']);
        $second = Integration::factory()->for(Company::factory())->create(['odata_url' => 'https://second.test/odata']);
        $firstId = $this->upload('Приходный кассовый ордер', $first)->assertAccepted()->assertJsonPath('data.cash.cash_key', 'cash-1')->json('id');
        $this->postJson("/api/documents/{$firstId}/write")->assertOk();
        $secondId = $this->upload('Приходный кассовый ордер', $second)->assertAccepted()->assertJsonPath('data.cash.cash_key', 'second-cash-1')->json('id');
        $this->postJson("/api/documents/{$firstId}/write")->assertForbidden();
        $this->postJson('/api/documents', ['integration_id' => $first->id])->assertJsonValidationErrors('integration_id');
        $this->postJson("/api/documents/{$secondId}/write")->assertOk();

        foreach (['first.test' => '', 'second.test' => 'second-'] as $host => $prefix) {
            [$request] = Http::recorded(fn (Request $request): bool => $request->method() === 'POST'
                && parse_url($request->url(), PHP_URL_HOST) === $host
                && str_contains(urldecode($request->url()), $entity.'?'))->sole();
            $this->assertSame($prefix.'org', $request['Организация_Key']);
            $this->assertSame($prefix.'party', $request['Контрагент_Key']);
            $this->assertSame($prefix.'cash-1', $request['Касса_Key']);
            $this->assertSame($prefix.'rub', $request['ВалютаДенежныхСредств_Key']);
            $this->assertSame($prefix.'contract', $request['РасшифровкаПлатежа'][0]['Договор_Key']);
            $this->assertSame($prefix.'vat-20', $request['РасшифровкаПлатежа'][0]['СтавкаНДС_Key']);
        }
    }

    public function test_cash_draft_requires_recheck_after_switching_the_connection(): void
    {
        $this->fakeBase(true, 'Document_ПоступлениеВКассу', 'ОтПокупателя');
        $integration = Integration::factory()->for(Company::factory())->create();
        $draft = $this->upload('Приходный кассовый ордер', $integration)->assertAccepted()
            ->assertJsonMissingPath('data.cash_connection')->assertJsonPath('ready', true)->json();
        $integration->update(['odata_url' => 'https://second.test/odata']);
        $url = '/api/documents/'.$draft['id'];

        $this->postJson($url.'/write')->assertUnprocessable()
            ->assertJsonPath('message', 'Подключение к 1С изменилось. Сохраните и проверьте черновик заново.');
        $this->postJson($url.'/contract')->assertUnprocessable()->assertJsonPath('message', 'Подключение к 1С изменилось. Сохраните и проверьте черновик заново.');
        Http::assertNotSent(fn (Request $request): bool => $request->method() === 'POST' && parse_url($request->url(), PHP_URL_HOST) === 'second.test');

        $this->patchJson($url, ['data' => $draft['data']])->assertOk()
            ->assertJsonPath('ready', true)->assertJsonPath('data.cash.cash_key', 'second-cash-1');
        $this->postJson($url.'/write')->assertOk();
    }

    public static function orders(): array
    {
        return [
            'receipt' => [true, 'Приходный кассовый ордер', 'cash_receipt', 'Document_ПоступлениеВКассу', 'ОтПокупателя', 'ПринятоОт'],
            'expense' => [false, 'Расходный кассовый ордер', 'cash_expense', 'Document_РасходИзКассы', 'Поставщику', 'Выдать'],
        ];
    }

    private function upload(string $title, ?Integration $integration = null)
    {
        $integration ??= Integration::factory()->for(Company::factory())->create();
        $this->app['auth']->forgetGuards();
        $this->actingAs($integration->company, 'company');

        return $this->post('/api/documents', [
            'integration_id' => $integration->id,
            'file' => UploadedFile::fake()->createWithContent('order.txt', $title.' № 418'),
        ], ['Accept' => 'application/json']);
    }

    private function fakeBase(bool $incoming, string $entity, string $operation, int $cashCount = 1, bool $supported = true): void
    {
        $metadata = $this->metadata($entity, $operation, $incoming);
        $own = ['name' => 'Своя организация', 'inn' => '7700000001'];
        $other = ['name' => 'Контрагент', 'inn' => '7700000002'];
        $document = [
            'form' => 'invoice',
            'number' => '418',
            'date' => '2026-11-10',
            'seller' => $incoming ? $own : $other,
            'buyer' => $incoming ? $other : $own,
            'items' => [],
            'total' => 1200,
            'vat_total' => 200,
            'cash' => [
                'operation' => $supported ? ($incoming ? 'customer_payment' : 'supplier_payment') : 'other',
                'base' => 'Договор поставки',
                'purpose' => 'Оплата по договору',
                'application' => 'Договор поставки',
                'vat_rate' => '20%',
            ],
        ];
        $cashOnly = preg_replace('/<EntitySet Name="(?:Catalog_Номенклатура|Document_ПриходнаяНакладная)"[^>]*\/>/u', '', $metadata);
        Http::fake(function (Request $request) use ($metadata, $cashOnly, $document, $cashCount) {
            $url = urldecode($request->url());
            $second = parse_url($url, PHP_URL_HOST) === 'second.test';
            $rows = match (true) {
                str_contains($url, 'Catalog_Организации?') => [['Ref_Key' => 'org', 'Description' => 'Своя организация']],
                str_contains($url, 'Catalog_Контрагенты?') => [['Ref_Key' => 'party', 'Description' => 'Контрагент']],
                str_contains($url, 'Catalog_Кассы?') => array_map(fn (int $i): array => ['Ref_Key' => "cash-{$i}", 'Description' => "Касса {$i}"], range(1, $cashCount)),
                str_contains($url, 'Catalog_Валюты?') => [['Ref_Key' => 'rub']],
                str_contains($url, 'Catalog_ДоговорыКонтрагентов?') => [['Ref_Key' => 'contract']],
                str_contains($url, 'Catalog_СтавкиНДС?') => [['Ref_Key' => 'vat-20', 'Ставка' => 20, 'НеОблагается' => false]],
                default => [],
            };

            if ($second) {
                $rows = array_map(fn (array $row): array => ['Ref_Key' => 'second-'.$row['Ref_Key']] + $row, $rows);
            }

            return match (true) {
                str_contains($url, '$metadata') => Http::response($second ? $cashOnly : $metadata),
                str_contains($url, 'deepseek') => Http::response(['choices' => [['message' => ['content' => json_encode($document, JSON_THROW_ON_ERROR)]]]]),
                $request->method() === 'POST' => Http::response(['Ref_Key' => '474940d0-eee7-47dd-a437-f01964766d2f', 'Number' => '001'], 201),
                default => Http::response(['value' => $rows]),
            };
        });
    }

    private function metadata(string $entity, string $operation, bool $incoming): string
    {
        $enum = $incoming ? 'ВидыОперацийПоступлениеВКассу' : 'ВидыОперацийРасходИзКассы';
        $types = "<EnumType Name=\"{$enum}\"><Member Name=\"{$operation}\"/></EnumType>";
        $sets = '';
        $fields = ['Date', 'Posted', 'Организация_Key', 'Контрагент_Key', 'Касса_Key', 'ВалютаДенежныхСредств_Key', 'ВидОперации', 'СуммаДокумента', 'Основание', 'Приложение', 'Комментарий', 'НалогообложениеНДС', $incoming ? 'ПринятоОт' : 'Выдать', 'РасшифровкаПлатежа'];
        foreach ([
            $entity => $fields,
            $entity.'_РасшифровкаПлатежа' => ['Договор_Key', 'LineNumber', 'СуммаПлатежа', 'СуммаРасчетов', 'СтавкаНДС_Key', 'СуммаНДС'],
            'Catalog_Кассы' => ['Ref_Key', 'Description', 'DeletionMark'],
            'Catalog_Валюты' => ['Ref_Key', 'Code'],
            'Catalog_СтавкиНДС' => ['Ref_Key'], 'Catalog_ДоговорыКонтрагентов' => ['Ref_Key'],
        ] as $name => $properties) {
            $types .= "<EntityType Name=\"{$name}\">".implode('', array_map(fn ($property) => "<Property Name=\"{$property}\" Type=\"Edm.String\"/>", $properties)).'</EntityType>';
            $sets .= "<EntitySet Name=\"{$name}\" EntityType=\"StandardODATA.{$name}\"/>";
        }
        $xml = str_replace('ПоступлениеТоваровУслуг', 'ПриходнаяНакладная', FakeAccountingBase::METADATA);

        return str_replace('<EntityContainer Name="Container">', $types.'<EntityContainer Name="Container">'.$sets, $xml);
    }
}
