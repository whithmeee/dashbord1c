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

class ReconciliationUploadTest extends TestCase
{
    use RefreshDatabase;

    private const XML = <<<'XML'
<?xml version="1.0"?>
<Файл ИдФайл="ON_AKTSVEROTP_TEST">
 <Документ НомерАкт="A-17" ДатаИнфОтпр="31.07.2026" ДатаНачПер="01.07.2026" ДатаОкПер="31.07.2026">
  <СвДокКрАкт КодОКВ="643">
   <СвОтпр КраткНазв="Отправитель"><ИдСв><СвЮЛУч ИННЮЛ="7701234567" НаимОрг="Отправитель"/></ИдСв></СвОтпр>
   <СвПол КраткНазв="Получатель"/>
  </СвДокКрАкт>
  <ТаблАкт СальдоНачДеб="100" ОборотДеб="30" ОборотКр="10" СальдоКонДеб="120">
   <ДогСв ОписТипДог="Договор поставки">
    <ДокСв ДатаДок="01.07.2026" НомДок="18" НаимДок="Накладная">
     <СвОпер ДатаОпер="02.07.2026" НаимОпер="Продажа" СумДебет="30"/>
    </ДокСв>
    <ДокСв ДатаДок="03.07.2026" НомДок="36" НаимДок="Платёж">
     <СвОпер ДатаОпер="03.07.2026" НаимОпер="Оплата" СумКредит="10"/>
    </ДокСв>
   </ДогСв>
  </ТаблАкт>
 </Документ>
</Файл>
XML;

    #[DataProvider('configurations')]
    public function test_uploads_and_writes_only_the_actual_source_side(string $profile, string $side, string $table, string $debit): void
    {
        $target = $this->fakeBase($profile, $side);
        $id = $this->upload(self::XML)->assertAccepted()
            ->assertJsonPath('profile', $profile)
            ->assertJsonPath('data.type', 'reconciliation')
            ->assertJsonPath('data.reconciliation.side', $side)
            ->assertJsonPath('data.reconciliation.closing_debit', 120)
            ->assertJsonPath('data.reconciliation.rows.0.document_number', '18')
            ->assertJsonPath('ready', true)->json('id');
        $url = "/api/documents/{$id}";
        $data = $this->getJson($url)->json('data');
        $data['reconciliation']['opening_debit'] = 999;
        $this->patchJson($url, ['data' => $data])->assertOk()->assertJsonPath('data.reconciliation.opening_debit', 100);
        $this->postJson($url.'/write')->assertOk()->assertJsonPath('status', 'written');
        [$create] = Http::recorded(fn (Request $request): bool => $request->method() === 'POST'
            && str_contains(rawurldecode($request->url()), $target.'?'))->sole();
        $payload = $create->data();
        self::assertFalse($payload['Posted']);
        self::assertSame($side === 'recipient', $payload['ЭтоДокументКонтрагента']);
        self::assertSame('currency-643', $payload['ВалютаДокумента_Key']);
        self::assertSame(30, $payload[$table][0][$debit]);
        self::assertStringContainsString('Дт 120, Кт 0', $payload['Комментарий']);
        self::assertCount(2, $payload[$table]);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'deepseek'));
    }

    public function test_inconsistent_balance_blocks_writing(): void
    {
        $this->fakeBase('accounting', 'recipient');
        $id = $this->upload(str_replace('СальдоКонДеб="120"', 'СальдоКонДеб="121"', self::XML))->assertAccepted()
            ->assertJsonPath('ready', false)->json('id');
        $this->postJson("/api/documents/{$id}/write")->assertUnprocessable();
        Http::assertNotSent(fn (Request $request): bool => $request->method() === 'POST');
    }

    public function test_ambiguous_organization_requires_an_explicit_side(): void
    {
        $this->fakeBase('accounting', 'ambiguous');
        $draft = $this->upload(self::XML)->assertAccepted()
            ->assertJsonPath('data.reconciliation.side', null)
            ->assertJsonPath('ready', false);
        $data = $draft->json('data');
        $data['reconciliation_side'] = 'sender';
        $this->patchJson('/api/documents/'.$draft->json('id'), ['data' => $data])->assertOk()
            ->assertJsonPath('data.reconciliation.side', 'sender')
            ->assertJsonPath('data.buyer.name', 'Отправитель')
            ->assertJsonPath('ready', true);
    }

    public static function configurations(): array
    {
        return [
            ['accounting', 'sender', 'ПоДаннымОрганизации', 'Дебет'],
            ['accounting', 'recipient', 'ПоДаннымКонтрагента', 'Дебет'],
            ['unf', 'sender', 'ДанныеОрганизации', 'СуммаДолгКонтрагента'],
            ['unf', 'recipient', 'ДанныеКонтрагента', 'СуммаДолгОрганизации'],
        ];
    }

    private function upload(string $source): TestResponse
    {
        $company = Company::factory()->create();
        $base = Integration::factory()->for($company)->create();
        $this->actingAs($company, 'company');

        return $this->post('/api/documents', [
            'integration_id' => $base->id,
            'file' => UploadedFile::fake()->createWithContent('reconciliation.xml', $source),
        ], ['Accept' => 'application/json']);
    }

    private function fakeBase(string $profile, string $side): string
    {
        $unf = $profile === 'unf';
        $target = $unf ? 'Document_СверкаВзаиморасчетов' : 'Document_АктСверкиВзаиморасчетов';
        $tables = $unf ? ['ДанныеОрганизации', 'ДанныеКонтрагента'] : ['ПоДаннымОрганизации', 'ПоДаннымКонтрагента'];
        $dates = $unf ? ['НачалоПериода', 'КонецПериода'] : ['ДатаНачала', 'ДатаОкончания'];
        $balances = $unf ? ['СальдоНачалоПериода'] : ['ОстатокНаНачало', 'ОстатокНаНачалоПоДаннымКонтрагента'];
        $metadata = $unf ? str_replace('ПоступлениеТоваровУслуг', 'ПриходнаяНакладная', FakeAccountingBase::METADATA) : FakeAccountingBase::METADATA;
        $entities = [
            $target => array_fill_keys(['Date', 'Posted', 'Организация_Key', 'Контрагент_Key', 'ВалютаДокумента_Key',
                'ЭтоДокументКонтрагента', 'Комментарий', ...$dates, ...$balances], 'Edm.String')
                + array_fill_keys($tables, 'Collection(StandardODATA.RowType)'),
            'Catalog_Валюты' => ['Ref_Key' => 'Edm.Guid'],
        ];
        if ($unf) {
            $entities['Catalog_СтавкиНДС'] = ['Ref_Key' => 'Edm.Guid'];
            $entities['Document_ПриходнаяНакладная'] = array_fill_keys(['Date', 'Posted', 'Организация_Key', 'Контрагент_Key',
                'СуммаДокумента', 'СуммаВключаетНДС', 'НалогообложениеНДС', 'ВидОперации'], 'Edm.String')
                + ['Запасы' => 'Collection(StandardODATA.RowType)'];
        }
        $xml = DocumentMetadata::append($metadata, $entities);
        Http::fake(function (Request $request) use ($xml, $side) {
            $url = rawurldecode($request->url());
            if (str_contains($url, '$metadata')) {
                return Http::response($xml);
            }
            if ($request->method() === 'POST') {
                return Http::response(['Ref_Key' => '474940d0-eee7-47dd-a437-f01964766d2f', 'Number' => '00001'], 201);
            }
            $own = $side === 'sender' ? '7701234567' : 'Получатель';
            $rows = match (true) {
                str_contains($url, 'Catalog_Организации?') && ($side === 'ambiguous' || str_contains($url, $own)) => [['Ref_Key' => 'org']],
                str_contains($url, 'Catalog_Контрагенты?') => [['Ref_Key' => 'counterparty']],
                str_contains($url, 'Catalog_Валюты?') => [['Ref_Key' => 'currency-643']],
                default => [],
            };

            return Http::response(['value' => $rows]);
        });

        return $target;
    }
}
