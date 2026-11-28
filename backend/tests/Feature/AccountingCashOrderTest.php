<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\DocumentMetadata;
use Tests\Support\FakeAccountingBase;
use Tests\TestCase;

class AccountingCashOrderTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('orders')]
    public function test_upload_gives_an_unposted_cash_order_in_accounting(
        string $type, string $name, string $label, string $enum, string $operation, string $party, string $direction,
    ): void {
        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create();
        $this->actingAs($company, 'company');
        FakeAccountingBase::fake([
            'type' => $type,
            'items' => [],
            'total' => 1200,
            'vat_total' => 200,
            'cash' => ['operation' => $direction, 'vat_rate' => '20%', 'base' => 'Договор'],
        ] + FakeAccountingBase::DOCUMENT, [
            'Catalog_Контрагенты' => [['Ref_Key' => 'cp', 'Description' => 'ООО Ромашка']],
            'Catalog_Организации' => [['Ref_Key' => 'org', 'Description' => 'ООО Наш']],
            'Catalog_ДоговорыКонтрагентов' => [['Ref_Key' => 'contract', 'Owner_Key' => 'cp', 'Организация_Key' => 'org', 'ВалютаВзаиморасчетов_Key' => 'rub']],
            'Catalog_Валюты' => [['Ref_Key' => 'rub']],
            'ChartOfAccounts_Хозрасчетный' => [['Ref_Key' => 'account-50', 'Description' => 'Касса организации']],
        ], $this->metadata($name, $enum, $operation, $party));

        $draft = $this->post('/api/documents', [
            'integration_id' => $integration->id,
            'file' => UploadedFile::fake()->createWithContent('order.txt', $label.' № 418'),
        ], ['Accept' => 'application/json'])->assertAccepted()
            ->assertJsonPath('profile', 'accounting')
            ->assertJsonPath('data.type', $type)
            ->assertJsonPath('data.cash.cash_key', 'account-50')
            ->assertJsonPath('data.contract.currency_key', 'rub')
            ->assertJsonPath('ready', true);

        $this->postJson('/api/documents/'.$draft->json('id').'/write')->assertOk();
        [$request] = Http::recorded(fn (Request $request): bool => $request->method() === 'POST'
            && str_contains(urldecode($request->url()), $name.'?'))->sole();
        $payload = $request->data();
        self::assertFalse($payload['Posted']);
        self::assertSame($operation, $payload['ВидОперации']);
        self::assertSame('cp', $payload['Контрагент']);
        self::assertSame('StandardODATA.Catalog_Контрагенты', $payload['Контрагент_Type']);
        self::assertSame('account-50', $payload['СчетКасса_Key']);
        self::assertSame('ООО Ромашка', $payload[$party]);
        self::assertSame('contract', $payload['РасшифровкаПлатежа'][0]['ДоговорКонтрагента_Key']);
        self::assertSame('НДС20', $payload['РасшифровкаПлатежа'][0]['СтавкаНДС']);
    }

    public static function orders(): array
    {
        return [
            ['cash_receipt', 'Document_ПриходныйКассовыйОрдер', 'Приходный кассовый ордер', 'ВидыОперацийПКО', 'ОплатаПокупателя', 'ПринятоОт', 'customer_payment'],
            ['cash_expense', 'Document_РасходныйКассовыйОрдер', 'Расходный кассовый ордер', 'ВидыОперацийРКО', 'ОплатаПоставщику', 'Выдать', 'supplier_payment'],
        ];
    }

    private function metadata(string $name, string $enum, string $operation, string $party): string
    {
        return DocumentMetadata::append(FakeAccountingBase::METADATA, [
            'Catalog_Валюты' => ['Ref_Key' => 'Edm.Guid'],
            'Catalog_ДоговорыКонтрагентов' => array_fill_keys(['Ref_Key', 'Owner_Key', 'Организация_Key'], 'Edm.Guid'),
            $name => array_fill_keys(['Date', 'Posted', 'Организация_Key', 'Контрагент', 'СчетКасса_Key', 'ВидОперации', 'СуммаДокумента', 'ВалютаДокумента_Key', $party], 'Edm.String')
                + ['РасшифровкаПлатежа' => 'Collection(StandardODATA.Payment_RowType)'],
            $name.'_РасшифровкаПлатежа' => array_fill_keys([
                'LineNumber', 'ДоговорКонтрагента_Key', 'СуммаПлатежа', 'СуммаВзаиморасчетов', 'СпособПогашенияЗадолженности',
                'КурсВзаиморасчетов', 'КратностьВзаиморасчетов', 'СтавкаНДС', 'СуммаНДС',
            ], 'Edm.String'),
        ], [$enum => [$operation], 'СтавкиНДС' => ['БезНДС', 'НДС20']]);
    }
}
