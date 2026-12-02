<?php

namespace Tests\Support;

use App\Models\Company;
use App\Models\Integration;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

trait UploadsAccountingDocumentKinds
{
    private const OWN_INN = '7799555448';

    private const OTHER_INN = '7799434926';

    private bool $faked = false;

    private array $currentReply = [];

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::factory()->create();
        Integration::factory()->for($company)->create(['odata_url' => 'https://base.test/odata']);
        $this->actingAs($company, 'company');
    }

    private function metadata(): string
    {
        $header = '<Property Name="Ref_Key" Type="Edm.Guid"/><Property Name="Date" Type="Edm.DateTime"/><Property Name="Posted" Type="Edm.Boolean"/>'
            .'<Property Name="Организация_Key" Type="Edm.Guid"/><Property Name="Контрагент_Key" Type="Edm.Guid"/>'
            .'<Property Name="СуммаДокумента" Type="Edm.Decimal"/><Property Name="Комментарий" Type="Edm.String"/>';
        $types = '<EntityType Name="Document_РеализацияТоваровУслуг">'.$header.'<Property Name="НомерВходящегоДокумента" Type="Edm.String"/><Property Name="Склад_Key" Type="Edm.Guid"/></EntityType>'
            .'<EntityType Name="Document_ВозвратТоваровПоставщику">'.$header.'<Property Name="Склад_Key" Type="Edm.Guid"/></EntityType>'
            .'<EntityType Name="Document_ВозвратТоваровОтПокупателя">'.$header.'<Property Name="Склад_Key" Type="Edm.Guid"/></EntityType>'
            .'<EntityType Name="Document_СчетНаОплатуПокупателю">'.$header.'</EntityType>';
        $sets = '<EntitySet Name="Document_РеализацияТоваровУслуг" EntityType="StandardODATA.Document_РеализацияТоваровУслуг"/>'
            .'<EntitySet Name="Document_ВозвратТоваровПоставщику" EntityType="StandardODATA.Document_ВозвратТоваровПоставщику"/>'
            .'<EntitySet Name="Document_ВозвратТоваровОтПокупателя" EntityType="StandardODATA.Document_ВозвратТоваровОтПокупателя"/>'
            .'<EntitySet Name="Document_СчетНаОплатуПокупателю" EntityType="StandardODATA.Document_СчетНаОплатуПокупателю"/></EntityContainer>';

        return str_replace(['</EntityContainer>', '<EntityContainer'], [$sets, $types.'<EntityContainer'], FakeAccountingBase::METADATA);
    }

    private function fakeBase(array $reply, string $ownInn = self::OWN_INN): void
    {
        $this->currentReply = $reply;

        if ($this->faked) {
            return;
        }

        $this->faked = true;
        Http::fake(function (Request $request) use ($ownInn) {
            $url = urldecode($request->url());

            return match (true) {
                str_contains($url, 'deepseek') => Http::response(['choices' => [['message' => ['content' => json_encode($this->currentReply, JSON_UNESCAPED_UNICODE)]]]]),
                str_contains($url, '$metadata') => Http::response($this->metadata()),
                $request->method() === 'POST' => Http::response(['Ref_Key' => FakeAccountingBase::WRITTEN_REF, 'Number' => '000123'], 201),
                str_contains($url, 'Catalog_Контрагенты?') => Http::response(['value' => str_contains($url, self::OTHER_INN) ? [['Ref_Key' => 'supplier-1', 'Description' => 'Другой']] : []]),
                str_contains($url, 'Catalog_Номенклатура?') => Http::response(['value' => [['Ref_Key' => 'item-1', 'Description' => 'Болт М8']]]),
                str_contains($url, 'Catalog_Организации?') => Http::response(['value' => str_contains($url, $ownInn) ? [['Ref_Key' => 'org-1', 'Description' => 'Наш']] : []]),
                default => Http::response(['value' => []]),
            };
        });
    }

    private function reply(string $form, string $itemsKind, string $sellerInn, string $buyerInn): array
    {
        return [
            'form' => $form,
            'items_kind' => $itemsKind,
            'number' => '2',
            'date' => '2026-11-05',
            'seller' => ['name' => 'Продавец', 'inn' => $sellerInn, 'kpp' => ''],
            'buyer' => ['name' => 'Покупатель', 'inn' => $buyerInn, 'kpp' => ''],
            'items' => [['name' => 'Болт М8', 'quantity' => 10, 'price' => 100, 'amount' => 1000, 'unit' => 'шт']],
            'total' => 1000,
        ];
    }

    private function upload(string $text): TestResponse
    {
        return $this->post('/api/documents', [
            'integration_id' => Integration::query()->value('id'),
            'file' => UploadedFile::fake()->createWithContent('doc.txt', $text),
        ], ['Accept' => 'application/json'])->assertAccepted();
    }
}
