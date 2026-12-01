<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\DocumentMetadata;
use Tests\Support\FakeAccountingBase;
use Tests\TestCase;

class StockTransferUploadTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('connections')]
    public function test_transfer_upload_review_and_unposted_write(
        string $profile, string $url, string $entity, string $catalog,
        string $sourceField, string $destinationField, string $part, string $operation, string $format,
    ): void {
        $metadata = $this->metadata($profile, $entity, $catalog, $sourceField, $destinationField, $part);
        FakeAccountingBase::fake([
            'form' => 'stock_transfer',
            'date' => '2026-11-25',
            'organization' => ['inn' => '7799999999', 'name' => 'ООО Наш'],
            'transfer' => ['source_name' => 'Основной', 'destination_name' => 'Резервный'],
            'items' => [['name' => 'Болт', 'quantity' => 3.125]],
        ], [
            'Catalog_Организации' => [['Ref_Key' => 'org', 'Description' => 'ООО Наш']],
            'Catalog_Номенклатура' => [['Ref_Key' => 'item', 'Description' => 'Болт']],
            $catalog => [
                ['Ref_Key' => 'from', 'Description' => 'Основной'],
                ['Ref_Key' => 'to', 'Description' => 'Резервный'],
            ],
        ], $metadata);

        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create(['odata_url' => $url]);
        $this->actingAs($company, 'company');
        $draft = $this->post('/api/documents', [
            'integration_id' => $integration->id,
            'file' => match ($format) {
                'xml' => $this->xml(),
                'xlsx' => $this->spreadsheet(),
                default => UploadedFile::fake()->createWithContent('transfer.txt', 'Накладная на внутреннее перемещение товаров'),
            },
        ], ['Accept' => 'application/json'])->assertAccepted()
            ->assertJsonPath('profile', $profile)
            ->assertJsonPath('data.type', 'stock_transfer')
            ->assertJsonPath('data.transfer.source_key', 'from')
            ->assertJsonPath('data.transfer.destination_key', 'to')
            ->assertJsonPath('ready', true);

        $id = $draft->json('id');
        $data = $draft->json('data');
        $invalid = ['transfer' => ['source_key' => 'from', 'destination_key' => 'from']] + $data;
        $this->patchJson("/api/documents/{$id}", ['data' => $invalid])
            ->assertOk()->assertJsonPath('ready', false)->assertJsonPath('issues.0.field', 'transfer.destination_key');
        $this->postJson("/api/documents/{$id}/write")->assertUnprocessable();

        $invalid = ['transfer' => ['source_key' => 'from', 'destination_key' => 'unknown']] + $data;
        $this->patchJson("/api/documents/{$id}", ['data' => $invalid])
            ->assertOk()->assertJsonPath('ready', false)->assertJsonPath('data.transfer.destination_key', null);

        $this->patchJson("/api/documents/{$id}", ['data' => [
            'transfer' => ['source_key' => 'to', 'destination_key' => 'from'],
        ] + $data])->assertOk()->assertJsonPath('ready', true);
        $this->postJson("/api/documents/{$id}/write")->assertOk()->assertJsonPath('status', 'written');

        [$request] = Http::recorded(fn (Request $request): bool => $request->method() === 'POST'
            && str_contains(urldecode($request->url()), $entity.'?'))->sole();
        $payload = $request->data();
        self::assertFalse($payload['Posted']);
        self::assertSame('org', $payload['Организация_Key']);
        self::assertSame($operation, $payload['ВидОперации']);
        self::assertSame('to', $payload[$sourceField]);
        self::assertSame('from', $payload[$destinationField]);
        self::assertSame('item', $payload[$part][0]['Номенклатура_Key']);
        self::assertSame(3.125, $payload[$part][0]['Количество']);
        self::assertArrayNotHasKey('Контрагент_Key', $payload);
        Http::assertNotSent(fn (Request $request): bool => str_contains(urldecode($request->url()), 'Catalog_Контрагенты?'));
        if ($format === 'xml') {
            Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'deepseek'));
        }
    }

    public static function connections(): array
    {
        return [
            'БП' => ['accounting', 'https://bp.test/odata', 'Document_ПеремещениеТоваров', 'Catalog_Склады',
                'СкладОтправитель_Key', 'СкладПолучатель_Key', 'Товары', 'ПередачаМеждуСкладами', 'xlsx'],
            'УНФ' => ['unf', 'https://unf.test/odata', 'Document_ПеремещениеЗапасов', 'Catalog_СтруктурныеЕдиницы',
                'СтруктурнаяЕдиница_Key', 'СтруктурнаяЕдиницаПолучатель_Key', 'Запасы', 'Перемещение', 'txt'],
            'Фреш' => ['accounting', 'https://1cfresh.com/a/ea/1234/odata/standard.odata', 'Document_ПеремещениеТоваров', 'Catalog_Склады',
                'СкладОтправитель_Key', 'СкладПолучатель_Key', 'Товары', 'ПередачаМеждуСкладами', 'xml'],
        ];
    }

    private function metadata(string $profile, string $entity, string $catalog, string $source, string $destination, string $part): string
    {
        $base = FakeAccountingBase::METADATA;
        $types = [];
        if ($profile === 'unf') {
            $base = str_replace('Document_ПоступлениеТоваровУслуг', 'Document_ПриходнаяНакладная', $base);
            $types['Catalog_СтавкиНДС'] = ['Ref_Key' => 'Edm.Guid'];
            $types['Document_РасходнаяНакладная'] = array_fill_keys([
                'Date', 'Posted', 'Организация_Key', 'Контрагент_Key', 'СуммаДокумента', 'СуммаВключаетНДС', 'НалогообложениеНДС', 'ВидОперации', 'Запасы',
            ], 'Edm.String');
        }

        return DocumentMetadata::append($base, $types + [
            $catalog => ['Ref_Key' => 'Edm.Guid', 'Description' => 'Edm.String'],
            $entity => array_fill_keys(['Date', 'Posted', 'Организация_Key', 'ВидОперации', $source, $destination, 'Комментарий'], 'Edm.String')
                + [$part => "Collection(StandardODATA.{$entity}_{$part})"],
            "{$entity}_{$part}" => ['LineNumber' => 'Edm.Int64', 'Номенклатура_Key' => 'Edm.Guid', 'Количество' => 'Edm.Double'],
        ]);
    }

    private function spreadsheet(): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([
            ['Перемещение товаров между складами'],
            ['Склад-отправитель', 'Основной'],
            ['Склад-получатель', 'Резервный'],
            ['Наименование', 'Количество'],
            ['Болт', 3.125],
        ]);
        ob_start();
        try {
            (new Xlsx($spreadsheet))->save('php://output');
            $bytes = ob_get_contents();
        } finally {
            ob_end_clean();
            $spreadsheet->disconnectWorksheets();
        }

        return UploadedFile::fake()->createWithContent('transfer.xlsx', $bytes);
    }

    private function xml(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('transfer.xml', <<<'XML'
<?xml version="1.0"?>
<ПеремещениеТоваров Дата="2026-11-25">
  <Организация Наименование="ООО Наш" ИНН="7799999999" />
  <СкладОтправитель>Основной</СкладОтправитель>
  <СкладПолучатель>Резервный</СкладПолучатель>
  <Товары><Строка Наименование="Болт" Количество="3,125" /></Товары>
</ПеремещениеТоваров>
XML);
    }
}
