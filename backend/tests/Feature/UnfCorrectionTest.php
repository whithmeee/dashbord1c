<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FakeAccountingBase;
use Tests\TestCase;

class UnfCorrectionTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('corrections')]
    public function test_writes_the_correction_with_before_and_after_values(string $kind, string $target, string $part, string $basis, string $basisPart): void
    {
        $integration = $this->integration();
        $this->fakeBase($kind, $target, $part, $basis, $basisPart);

        $id = $this->post('/api/documents', [
            'integration_id' => $integration->id, 'file' => FakeAccountingBase::file(),
        ], ['Accept' => 'application/json'])->assertAccepted()
            ->assertJsonPath('ready', true)
            ->assertJsonPath('data.base_document.ref_key', 'basis-1')
            ->json('id');

        $this->postJson("/api/documents/{$id}/write")->assertOk()->assertJsonPath('status', 'written');

        [$request] = Http::recorded(fn (Request $request): bool => $request->method() === 'POST'
            && str_contains(urldecode($request->url()), $target.'?'))->sole();
        $payload = $request->data();
        $this->assertFalse($payload['Posted']);
        $this->assertSame('СогласованноеИзменение', $payload['ВидОперации']);
        $this->assertSame('basis-1', $payload['ДокументОснование']);
        $this->assertSame('StandardODATA.'.$basis, $payload['ДокументОснование_Type']);
        $this->assertSame(960.0, (float) $payload['СуммаДокумента']);
        $line = $payload[$part][0];
        if ($target === 'Document_КорректировкаРеализации') {
            $this->assertSame('3', $line['НомерСтрокиДокументаОснования']);
            $this->assertSame($basisPart === 'Запасы', $line['ТипНоменклатурыЗапас']);
        }
        $this->assertEquals([
            'Номенклатура_Key' => 'item-1',
            'КоличествоДоИзменения' => 10,
            'КоличествоДоКорректировки' => 10,
            'Количество' => 8,
            'ВсегоДоИзменения' => 1200,
            'ВсегоДоКорректировки' => 1200,
            'Всего' => 960,
            'СуммаНДСДоИзменения' => 200,
            'СуммаНДС' => 160,
        ], array_intersect_key($line, array_flip([
            'Номенклатура_Key', 'КоличествоДоИзменения', 'КоличествоДоКорректировки', 'Количество',
            'ВсегоДоИзменения', 'ВсегоДоКорректировки', 'Всего', 'СуммаНДСДоИзменения', 'СуммаНДС',
        ])));
    }

    public function test_does_not_write_a_correction_when_its_previous_amount_disagrees_with_the_original(): void
    {
        $integration = $this->integration();
        $entity = 'Document_КорректировкаПоступления';
        $this->fakeBase('correction_receipt', $entity, 'Запасы', 'Document_ПриходнаяНакладная', 'Запасы', beforeAmount: 1300);
        $id = $this->post('/api/documents', [
            'integration_id' => $integration->id, 'file' => FakeAccountingBase::file(),
        ], ['Accept' => 'application/json'])->assertAccepted()->json('id');

        $this->postJson("/api/documents/{$id}/write")->assertUnprocessable()
            ->assertJsonPath('message', 'Позиция «Болт М8» не совпадает однозначно со строкой документа-основания. Проверьте номенклатуру, количество и сумму до изменения.');
        Http::assertNotSent(fn (Request $request): bool => $request->method() === 'POST'
            && str_contains(urldecode($request->url()), $entity.'?'));
    }

    public static function corrections(): array
    {
        return [
            'purchase goods' => ['correction_receipt', 'Document_КорректировкаПоступления', 'Запасы', 'Document_ПриходнаяНакладная', 'Запасы'],
            'purchase services' => ['correction_receipt_services', 'Document_КорректировкаПоступления', 'Расходы', 'Document_ПриходнаяНакладная', 'Расходы'],
            'sale goods' => ['correction_sale', 'Document_КорректировкаРеализации', 'Запасы', 'Document_РасходнаяНакладная', 'Запасы'],
            'sale services' => ['correction_sale_services', 'Document_КорректировкаРеализации', 'Запасы', 'Document_АктВыполненныхРабот', 'РаботыИУслуги'],
        ];
    }

    private function integration(): Integration
    {
        $company = Company::factory()->create();
        $this->actingAs($company, 'company');

        return Integration::factory()->for($company)->create();
    }

    private function fakeBase(string $kind, string $target, string $part, string $basis, string $basisPart, int $beforeAmount = 1200): void
    {
        FakeAccountingBase::fake([
            'type' => $kind,
            'base_document' => ['number' => '77', 'date' => '2026-11-09'],
            'total' => 240,
            'vat_total' => 40,
            'items' => [[
                'name' => 'Болт М8', 'quantity' => 8, 'price' => 120, 'amount' => 960, 'vat_rate' => '20%',
                'before' => ['quantity' => 10, 'price' => 120, 'amount' => $beforeAmount],
            ]],
        ] + FakeAccountingBase::DOCUMENT, [
            'Catalog_Контрагенты' => [['Ref_Key' => 'supplier-1', 'Description' => 'Ромашка']],
            'Catalog_Организации' => [['Ref_Key' => 'org-1', 'Description' => 'Наш']],
            'Catalog_Номенклатура' => [['Ref_Key' => 'item-1', 'Description' => 'Болт М8']],
            'Catalog_СтавкиНДС' => [['Ref_Key' => 'vat-20', 'Ставка' => 20, 'НеОблагается' => false]],
            $basis => [[
                'Ref_Key' => 'basis-1', 'Number' => '77', 'Date' => '2026-11-09T00:00:00', 'Posted' => true,
                $basisPart => [[
                    'LineNumber' => '3', 'Номенклатура_Key' => 'item-1', 'Количество' => 10,
                    'Цена' => 120, 'Всего' => 1200, 'СуммаНДС' => 200, 'СтавкаНДС_Key' => 'vat-20',
                ]],
            ]],
        ], $this->metadata($target, $part, $basis, $basisPart));
    }

    private function metadata(string $target, string $part, string $basis, string $basisPart): string
    {
        $metadata = str_replace('ПоступлениеТоваровУслуг', 'ПриходнаяНакладная', FakeAccountingBase::METADATA);
        $base = ['Ref_Key', 'Number', 'Date', 'Posted', 'DeletionMark', 'Организация_Key', 'Контрагент_Key', 'ВидОперации'];
        $link = $target === 'Document_КорректировкаРеализации' ? 'ИсправляемыйДокументРеализации' : 'ИсправляемыйДокументПоступления';
        $entities = [
            'Catalog_СтавкиНДС' => ['Ref_Key' => 'Edm.Guid'],
            $basis => array_fill_keys($base, 'Edm.String') + [$basisPart => 'Collection(StandardODATA.Basis_RowType)'],
            $target => array_fill_keys([...$base, 'СуммаДокумента', 'СуммаВключаетНДС', 'НалогообложениеНДС', 'ДокументОснование', $link], 'Edm.String')
                + [$part => 'Collection(StandardODATA.Correction_RowType)'],
        ];
        $types = '';
        $sets = '';
        foreach ($entities as $entity => $fields) {
            $properties = '';
            foreach ($fields as $name => $type) {
                $properties .= "<Property Name=\"{$name}\" Type=\"{$type}\"/>";
            }
            $types .= "<EntityType Name=\"{$entity}\">{$properties}</EntityType>";
            $sets .= "<EntitySet Name=\"{$entity}\" EntityType=\"StandardODATA.{$entity}\"/>";
        }

        return str_replace(
            ['<EntityContainer Name="Container">', '</EntityContainer>'],
            [$types.'<EntityContainer Name="Container">', $sets.'</EntityContainer>'],
            $metadata,
        );
    }
}
