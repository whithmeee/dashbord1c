<?php

namespace App\Services\Documents\Xml;

use App\Services\Documents\StockTransfer;
use DOMElement;

final class StockTransferXml
{
    public static function extract(DOMElement $document): ?array
    {
        $items = [];
        foreach (XmlFields::children($document, 'Товары', 'Запасы', 'Позиции') as $list) {
            foreach (XmlFields::children($list, 'Товар', 'Запас', 'Позиция', 'Строка') as $row) {
                $items[] = [
                    'name' => XmlFields::value($row, 'Наименование', 'Номенклатура'),
                    'quantity' => XmlFields::number(XmlFields::value($row, 'Количество')),
                    'unit' => XmlFields::value($row, 'Единица', 'ЕдиницаИзмерения'),
                    'line_type' => 'goods',
                ];
            }
        }
        if ($items === [] || in_array('', array_column($items, 'name'), true)) {
            return null;
        }

        $organization = XmlFields::child($document, 'Организация');
        $source = XmlFields::child($document, 'СкладОтправитель', 'СтруктурнаяЕдиница');
        $destination = XmlFields::child($document, 'СкладПолучатель', 'СтруктурнаяЕдиницаПолучатель');

        return [
            'form' => StockTransfer::TYPE,
            'number' => XmlFields::value($document, 'Номер', 'Number'),
            'date' => XmlFields::date(XmlFields::value($document, 'Дата', 'Date')),
            'organization' => [
                'name' => XmlFields::value($organization, 'Наименование', 'Description') ?: XmlFields::value($document, 'Организация'),
                'inn' => XmlFields::value($organization, 'ИНН'),
                'kpp' => XmlFields::value($organization, 'КПП'),
            ],
            'transfer' => [
                'source_name' => XmlFields::value($source, 'Наименование', 'Description') ?: XmlFields::value($document, 'СкладОтправитель', 'СтруктурнаяЕдиница'),
                'destination_name' => XmlFields::value($destination, 'Наименование', 'Description') ?: XmlFields::value($document, 'СкладПолучатель', 'СтруктурнаяЕдиницаПолучатель'),
            ],
            'items' => $items,
        ];
    }
}
