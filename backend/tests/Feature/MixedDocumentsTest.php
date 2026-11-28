<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Integration;
use App\Services\Documents\DocumentClassifier;
use App\Services\Documents\PartyMatcher;
use App\Services\OneCClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\DocumentMetadata;
use Tests\Support\FakeAccountingBase;
use Tests\TestCase;

class MixedDocumentsTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('documents')]
    public function test_writes_goods_and_services_together(
        string $profile, string $type, string $target, string $original, array $parts,
    ): void {
        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create();
        $this->actingAs($company, 'company');
        $this->fake($profile, $type, $target, $original, $parts);

        $draft = $this->post('/api/documents', [
            'integration_id' => $integration->id,
            'file' => FakeAccountingBase::file(),
        ], ['Accept' => 'application/json'])->assertAccepted()
            ->assertJsonPath('profile', $profile)
            ->assertJsonPath('kind.mixed_items', true)
            ->assertJsonPath('data.items.0.line_type', 'goods')
            ->assertJsonPath('data.items.1.line_type', 'services')
            ->assertJsonPath('ready', true);

        $url = '/api/documents/'.$draft->json('id');
        $data = $draft->json('data');
        $data['items'][1]['line_type'] = null;
        $this->patchJson($url, ['data' => $data])->assertOk()->assertJsonPath('ready', false);
        $this->postJson($url.'/write')->assertUnprocessable();
        $this->patchJson($url, ['data' => $draft->json('data')])->assertOk()->assertJsonPath('ready', true);
        $this->postJson($url.'/write')->assertOk();

        [$request] = Http::recorded(fn (Request $request): bool => $request->method() === 'POST'
            && str_contains(urldecode($request->url()), $target.'?'))->sole();
        $payload = $request->data();
        self::assertFalse($payload['Posted']);
        [$goods, $services] = $parts;
        $goodsRow = $payload[$goods][0];
        $servicesRow = $payload[$services][$goods === $services ? 1 : 0];
        self::assertSame('product', $goodsRow['Номенклатура_Key'] ?? $goodsRow['Номенклатура']);
        self::assertSame('service', $servicesRow['Номенклатура_Key']);
        if ($goods === $services) {
            self::assertTrue($goodsRow['ТипНоменклатурыЗапас']);
            self::assertFalse($servicesRow['ТипНоменклатурыЗапас']);
            self::assertSame('2', $servicesRow['LineNumber']);
        }
        if ($original !== '') {
            self::assertSame('basis', $payload['ДокументОснование'] ?? $payload['ДокументПоступления'] ?? $payload['ДокументРеализации']);
            self::assertEquals(150, $servicesRow['СуммаДоКорректировки']);
        }
    }

    public static function documents(): array
    {
        $incoming = 'Document_КорректировкаПоступления';
        $outgoing = 'Document_КорректировкаРеализации';
        $bpReceipt = 'Document_ПоступлениеТоваровУслуг';
        $bpSale = 'Document_РеализацияТоваровУслуг';
        $unfReceipt = 'Document_ПриходнаяНакладная';
        $unfSale = 'Document_РасходнаяНакладная';
        $bp = ['Товары', 'Услуги'];
        $unfIn = ['Запасы', 'Расходы'];
        $unfOut = ['Запасы', 'Запасы'];

        return [
            ['accounting', 'receipt_mixed', $bpReceipt, '', $bp],
            ['accounting', 'sale_mixed', $bpSale, '', $bp],
            ['accounting', 'correction_receipt_mixed', $incoming, $bpReceipt, $bp],
            ['accounting', 'correction_sale_mixed', $outgoing, $bpSale, $bp],
            ['unf', 'receipt_mixed', $unfReceipt, '', $unfIn],
            ['unf', 'sale_mixed', $unfSale, '', $unfOut],
            ['unf', 'correction_receipt_mixed', $incoming, $unfReceipt, $unfIn],
            ['unf', 'correction_sale_mixed', $outgoing, $unfSale, $unfOut],
        ];
    }

    public function test_recognition_uses_the_types_of_both_rows_to_choose_a_mixed_document(): void
    {
        $partyMatcher = $this->mock(PartyMatcher::class);
        $partyMatcher->shouldReceive('isOwnOrganization')->twice()->andReturn(false, true);
        $classifier = new DocumentClassifier($partyMatcher);
        $result = $classifier->classify(new OneCClient(new Integration), [
            'form' => 'ukd', 'items_kind' => 'goods', 'items' => $this->rows(),
        ], 'Универсальный корректировочный документ');

        self::assertSame('correction_receipt_mixed', $result['type']);
        self::assertSame($this->rows(), $result['items']);
    }

    private function fake(string $profile, string $type, string $target, string $original, array $parts): void
    {
        $header = ['Ref_Key', 'Number', 'Date', 'Posted', 'DeletionMark', 'Организация_Key', 'Контрагент_Key',
            'ВидОперации', 'СуммаДокумента', 'СуммаВключаетНДС', 'НалогообложениеНДС', 'ДокументОснование',
            'ДокументПоступления', 'ДокументРеализации', 'ИсправляемыйДокументПоступления', 'ИсправляемыйДокументРеализации'];
        $fields = array_fill_keys($header, 'Edm.String') + array_fill_keys($parts, 'Collection(StandardODATA.Line_RowType)');
        $entities = [$target => $fields, 'Catalog_СтавкиНДС' => ['Ref_Key' => 'Edm.Guid']];
        foreach (array_filter([$target, $original]) as $name) {
            $entities[$name] = $fields;
            $entities[$name.'_Запасы'] = ['ТипНоменклатурыЗапас' => 'Edm.Boolean'];
        }
        $metadata = $profile === 'unf'
            ? str_replace('ПоступлениеТоваровУслуг', 'ПриходнаяНакладная', FakeAccountingBase::METADATA)
            : FakeAccountingBase::METADATA;
        $rows = $this->rows();
        $basis = ['Ref_Key' => 'basis', 'Number' => '77', 'Date' => '2026-11-09T00:00:00', 'Posted' => true];
        foreach ($parts as $index => $part) {
            $row = $rows[$index];
            $basis[$part][] = [
                'LineNumber' => (string) ($index + 1), 'Номенклатура_Key' => $index === 0 ? 'product' : 'service',
                'ТипНоменклатурыЗапас' => $index === 0, 'Количество' => $row['before_quantity'],
                'Всего' => $row['before_amount'], 'СуммаНДС' => 0, 'СтавкаНДС_Key' => 'no-vat',
            ];
        }

        $catalogs = [
            'Catalog_СтавкиНДС' => [['Ref_Key' => 'no-vat', 'НеОблагается' => true]],
            'Catalog_Контрагенты' => [['Ref_Key' => 'supplier', 'Description' => 'ООО Ромашка']],
            'Catalog_Организации' => [['Ref_Key' => 'org', 'Description' => 'ООО Наш']],
            'Catalog_Номенклатура' => [['Ref_Key' => 'product', 'Description' => 'Болт М8'], ['Ref_Key' => 'service', 'Description' => 'Доставка']],
        ];
        if ($original !== '') {
            $catalogs[$original] = [$basis];
        }

        FakeAccountingBase::fake([
            'type' => $type, 'items' => $rows, 'total' => 300,
            'base_document' => ['number' => '77', 'date' => '2026-11-09'],
        ] + FakeAccountingBase::DOCUMENT, $catalogs, DocumentMetadata::append($metadata, $entities));
    }

    private function rows(): array
    {
        return [
            ['name' => 'Болт М8', 'line_type' => 'goods', 'quantity' => 2, 'price' => 100, 'amount' => 200,
                'before_quantity' => 3, 'before_price' => 100, 'before_amount' => 300, 'vat_rate' => 'Без НДС'],
            ['name' => 'Доставка', 'line_type' => 'services', 'quantity' => 1, 'price' => 100, 'amount' => 100,
                'before_quantity' => 1, 'before_price' => 150, 'before_amount' => 150, 'vat_rate' => 'Без НДС'],
        ];
    }
}
