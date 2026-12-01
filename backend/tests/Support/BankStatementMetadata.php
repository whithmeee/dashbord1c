<?php

namespace Tests\Support;

final class BankStatementMetadata
{
    public static function build(string $profile, array $map): string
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
        foreach (['incoming', 'outgoing'] as $direction) {
            $name = $map[$direction];
            $types[$name] = array_fill_keys([
                'Ref_Key', 'Date', 'Posted', 'DeletionMark', 'Организация_Key', 'ВидОперации', 'СуммаДокумента', 'НазначениеПлатежа',
                'НомерВходящегоДокумента', 'ДатаВходящегоДокумента', $map['account'], $map['party'], $map['currency'],
            ], 'Edm.String') + ['РасшифровкаПлатежа' => "Collection(StandardODATA.{$name}_РасшифровкаПлатежа)"];
            $types[$name.'_РасшифровкаПлатежа'] = array_fill_keys([
                'LineNumber', 'СуммаПлатежа', $map['contract'], $map['settlement'],
            ], 'Edm.String');
        }

        return DocumentMetadata::append($base, $types + [
            'Catalog_БанковскиеСчета' => ['Ref_Key' => 'Edm.Guid', 'Owner' => 'Edm.String', 'НомерСчета' => 'Edm.String', 'ВалютаДенежныхСредств_Key' => 'Edm.Guid'],
            'Catalog_ДоговорыКонтрагентов' => ['Ref_Key' => 'Edm.Guid', 'Организация_Key' => 'Edm.Guid', 'Owner_Key' => 'Edm.Guid'],
        ]);
    }
}
