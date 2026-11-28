<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\DocumentMetadata;
use Tests\Support\FakeAccountingBase;
use Tests\TestCase;

class XmlDocumentUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_upload_and_retry_read_the_commerceml_invoice_without_a_provider(): void
    {
        $metadata = DocumentMetadata::append(FakeAccountingBase::METADATA, [
            'Document_СчетНаОплатуПоставщика' => ['Date' => 'Edm.DateTime', 'Posted' => 'Edm.Boolean', 'СуммаДокумента' => 'Edm.Double'],
        ]);
        FakeAccountingBase::fake([], [
            'Catalog_Контрагенты' => [['Ref_Key' => 'supplier']],
            'Catalog_Организации' => [['Ref_Key' => 'org']],
            'Catalog_Номенклатура' => [['Ref_Key' => 'item', 'Description' => 'Болт']],
        ], $metadata);
        $xml = <<<'XML'
<?xml version="1.0" encoding="windows-1251"?>
<КоммерческаяИнформация xmlns="urn:1C.ru:commerceml_2">
  <Документ>
    <Номер>123</Номер><Дата>2026-10-01</Дата><ХозОперация>Счет на оплату</ХозОперация><Сумма>100</Сумма>
    <Контрагенты>
      <Контрагент><Роль>Продавец</Роль><ИНН>7701234567</ИНН><Наименование>Поставщик</Наименование></Контрагент>
      <Контрагент><Роль>Покупатель</Роль><ИНН>7799999999</ИНН><Наименование>Покупатель</Наименование></Контрагент>
    </Контрагенты>
    <Налоги><Налог><Наименование>НДС</Наименование><УчтеноВСумме>false</УчтеноВСумме><Сумма>20</Сумма></Налог></Налоги>
    <Товары><Товар><Наименование>Болт</Наименование><Количество>2</Количество><ЦенаЗаЕдиницу>50</ЦенаЗаЕдиницу><Сумма>100</Сумма>
      <Налоги><Налог><Наименование>НДС</Наименование><УчтеноВСумме>false</УчтеноВСумме><Ставка>20</Ставка><Сумма>20</Сумма></Налог></Налоги>
    </Товар></Товары>
  </Документ>
</КоммерческаяИнформация>
XML;
        $id = $this->upload(mb_convert_encoding($xml, 'Windows-1251', 'UTF-8'))->assertAccepted()
            ->assertJsonPath('ready', true)
            ->assertJsonPath('data.type', 'invoice')
            ->assertJsonPath('data.number', '123')
            ->assertJsonPath('data.total', 120)
            ->assertJsonPath('data.vat_total', 20)
            ->assertJsonPath('data.items.0.name', 'Болт')
            ->assertJsonPath('data.items.0.price', 60)
            ->json('id');

        $this->postJson("/api/documents/{$id}/retry")->assertOk()->assertJsonPath('data.number', '123');
        $this->postJson("/api/documents/{$id}/write")->assertOk()->assertJsonPath('status', 'written');
        Http::assertNotSent(fn (Request $request): bool => ! str_contains($request->url(), '/odata'));
    }

    #[DataProvider('invalidFiles')]
    public function test_non_primary_or_invalid_xml_reports_a_specific_error_before_1c(string $xml, string $message): void
    {
        Http::fake();

        $this->upload($xml)->assertAccepted()
            ->assertJsonPath('processing_status', 'failed')
            ->assertJsonPath('processing_error', $message);
        Http::assertNothingSent();
    }

    public static function invalidFiles(): array
    {
        return [
            ['<?xml version="1.0"?><ContainerDescription><DocFlow/></ContainerDescription>',
                'Это служебный файл пакета ЭДО. Загрузите основной XML документа.'],
            ['<?xml version="1.0"?><Файл ИдФайл="ON_NSCHFDOPPOK_ID"><Документ><ИдИнфПрод/></Документ></Файл>',
                'Это ответный титул ЭДО. Загрузите основной XML от продавца или исполнителя.'],
            ['<?xml version="1.0"?><Файл ИдФайл="ON_AKTSVEROTP_ID"><Документ><ТаблАкт/></Документ></Файл>',
                'Загрузите титул отправителя акта сверки с периодом и таблицей расчётов.'],
            ['<?xml version="1.0"?><Файл ИдФайл="ON_AKTSVERPOL_ID"><Документ><СвДокКрАкт/><ТаблАкт/></Документ></Файл>',
                'Это ответный титул акта сверки. Загрузите титул отправителя.'],
            ['<?xml version="1.0"?><Document><Broken></Document>', 'XML повреждён или имеет неподдерживаемую кодировку.'],
            ['<?xml version="1.0"?><!DOCTYPE Document><Document/>', 'XML с DTD или объявлениями сущностей не поддерживается.'],
            ['<?xml version="1.0"?><Export><Document/><Document/></Export>',
                'В XML несколько документов. Выгрузите каждый из них отдельным файлом.'],
        ];
    }

    private function upload(string $source): TestResponse
    {
        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create(['odata_url' => 'https://base.test/odata']);
        $this->actingAs($company, 'company');

        return $this->post('/api/documents', [
            'integration_id' => $integration->id,
            'file' => UploadedFile::fake()->createWithContent('document.xml', $source),
        ], ['Accept' => 'application/json']);
    }
}
