<?php

namespace Tests\Unit;

use App\Services\Documents\Xml\CommerceMlDocument;
use App\Services\Documents\Xml\FnsDocument;
use App\Services\Documents\Xml\XmlDocumentExtractor;
use App\Services\Documents\Xml\XmlDocumentReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class XmlDocumentExtractorTest extends TestCase
{
    public function test_recognizes_mixed_upd_and_preserves_explicit_total_and_row_types(): void
    {
        $xml = <<<'XML'
<Файл xmlns="urn:fns">
 <Документ Функция="СЧФДОП">
  <СвСчФакт НомерДок="13" ДатаДок="01.10.2026"/>
  <ТаблСчФакт>
   <СведТов НаимТов="Болт" КолТов="2" СтТовУчНал="120"><ДопСведТов ПрТовРаб="1"/></СведТов>
   <СведТов НаимТов="Доставка" СтТовУчНал="60"><ДопСведТов ПрТовРаб="3"/></СведТов>
   <ВсегоОпл СтТовУчНалВсего="180"><СумНалВсего><СумНал>30</СумНал></СумНалВсего></ВсегоОпл>
  </ТаблСчФакт>
 </Документ>
</Файл>
XML;
        $document = $this->extractor()->extract($xml, fn () => self::fail('Expected direct parser'));
        self::assertSame('upd', $document['form']);
        self::assertSame('mixed', $document['items_kind']);
        self::assertSame('2026-10-01', $document['date']);
        self::assertSame(180.0, $document['total']);
        self::assertSame(30.0, $document['vat_total']);
        self::assertSame(['goods', 'services'], array_column($document['items'], 'line_type'));
        self::assertSame([60.0, 60.0], array_column($document['items'], 'price'));
        self::assertSame(1, $document['items'][1]['quantity']);
    }

    public function test_ukd_preserves_its_original_document_and_changes(): void
    {
        $xml = <<<'XML'
<Файл><Документ Функция="КСЧФДИС">
 <СвКСчФ НомерКСчФ="15" ДатаКСчФ="02.10.2026"><СчФ НомерСчФ="13" ДатаСчФ="01.10.2026"/></СвКСчФ>
 <ТаблКСчФ>
  <СведТов НаимТов="Болт" КолТовДо="3" КолТовПосле="2" НалСтПосле="20%">
   <СтТовУчНал СтоимДо="180" СтоимПосле="120"/><ДопСведТов ПрТовРаб="1"/>
  </СведТов>
  <ВсегоУм СтТовУчНалВсего="60"><СумНал><СумНал>10</СумНал></СумНал></ВсегоУм>
 </ТаблКСчФ>
</Документ></Файл>
XML;
        $document = $this->extractor()->extract($xml, fn () => self::fail('Expected direct parser'));
        self::assertSame('ukd', $document['form']);
        self::assertSame(['number' => '13', 'date' => '2026-10-01'], $document['base_document']);
        self::assertSame(-60.0, $document['total']);
        self::assertSame(180.0, $document['items'][0]['before']['amount']);
        self::assertSame(120.0, $document['items'][0]['amount']);
    }

    #[DataProvider('labels')]
    public function test_other_declared_business_forms_use_existing_extraction(string $label, string $form): void
    {
        $result = $this->extractor()->extract(
            "<Документ ВидДокумента=\"{$label}\"><Номер>12</Номер><Подписант>private-signature</Подписант></Документ>",
            function (string $text) use ($form): array {
                self::assertStringContainsString("Вид документа: {$form}", $text);
                self::assertStringContainsString('<Номер>12</Номер>', $text);
                self::assertStringNotContainsString('private-signature', $text);

                return ['number' => '12', 'form' => 'upd', 'type' => 'receipt'];
            },
        );
        self::assertSame(['number' => '12', 'form' => $form], $result);
    }

    public static function labels(): array
    {
        return [
            ['Счет-фактура', 'factura'],
            ['Товарная накладная', 'torg12'],
            ['Акт выполненных работ', 'act'],
            ['Возврат товаров от покупателя', 'return'],
            ['Приходный кассовый ордер', 'pko'],
            ['Расходный кассовый ордер', 'rko'],
        ];
    }

    public function test_old_service_act_uses_the_issuer_title_prefix(): void
    {
        $result = $this->extractor()->extract(
            '<Файл ИдФайл="DP_REZRUISP_A_B"><Документ><ТаблАкт/></Документ></Файл>',
            fn (): array => ['number' => '12'],
        );

        self::assertSame('act', $result['form']);
    }

    private function extractor(): XmlDocumentExtractor
    {
        return new XmlDocumentExtractor(new XmlDocumentReader, new FnsDocument, new CommerceMlDocument);
    }
}
