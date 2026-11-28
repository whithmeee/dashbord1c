<?php

namespace App\Services\Documents\Xml;

use DOMElement;

final class CommerceMlDocument
{
    public function extract(DOMElement $document, string $form): ?array
    {
        if ($form === 'ukd' || $form === 'factura' || in_array($form, ['pko', 'rko'], true)) {
            return null;
        }

        $parties = XmlFields::children(XmlFields::child($document, 'Контрагенты'), 'Контрагент');
        $seller = $this->party($parties, ['продавец', 'поставщик', 'исполнитель']);
        $buyer = $this->party($parties, ['покупатель', 'заказчик']);
        if ($seller === null || $buyer === null) {
            return null;
        }

        $items = [];
        foreach (XmlFields::children($document, 'Товары', 'Позиции', 'Услуги') as $list) {
            foreach (XmlFields::children($list, 'Товар', 'Позиция', 'Услуга') as $row) {
                $items[] = $this->row($row, $form === 'act' || $list->localName === 'Услуги');
            }
        }
        $tax = $this->vat($document);
        $vat = XmlFields::number(XmlFields::value($tax, 'Сумма'));
        $total = XmlFields::number(XmlFields::value($document, 'Сумма'));
        $contract = XmlFields::child($document, 'Договор');

        return [
            'form' => $form,
            'items_kind' => XmlFields::itemsKind($items),
            'number' => XmlFields::value($document, 'Номер'),
            'date' => XmlFields::date(XmlFields::value($document, 'Дата')),
            'seller' => $seller,
            'buyer' => $buyer,
            'contract' => ['number' => XmlFields::value($contract, 'Номер'), 'date' => XmlFields::date(XmlFields::value($contract, 'Дата'))],
            'items' => $items,
            'total' => $this->withVat($total, $vat, $tax),
            'vat_total' => $vat ?? 0,
        ];
    }

    private function party(array $parties, array $roles): ?array
    {
        foreach ($parties as $party) {
            if (in_array(mb_strtolower(XmlFields::value($party, 'Роль')), $roles, true)) {
                return [
                    'name' => XmlFields::value($party, 'ОфициальноеНаименование', 'ПолноеНаименование', 'Наименование'),
                    'inn' => XmlFields::value($party, 'ИНН'),
                    'kpp' => XmlFields::value($party, 'КПП'),
                ];
            }
        }

        return null;
    }

    private function row(DOMElement $row, bool $service): array
    {
        $tax = $this->vat($row);
        $sum = $this->withVat(XmlFields::number(XmlFields::value($row, 'Сумма')), XmlFields::number(XmlFields::value($tax, 'Сумма')), $tax);
        $quantity = XmlFields::number(XmlFields::value($row, 'Количество'));
        $unit = XmlFields::child($row, 'БазоваяЕдиница');

        return [
            'name' => XmlFields::value($row, 'Наименование'),
            'quantity' => $quantity,
            'price' => $quantity && $sum !== null ? $sum / $quantity : XmlFields::number(XmlFields::value($row, 'ЦенаЗаЕдиницу', 'Цена')),
            'amount' => $sum,
            'unit' => XmlFields::value($unit, 'НаименованиеКраткое', 'НаименованиеПолное') ?: XmlFields::value($row, 'Единица'),
            'vat_rate' => XmlFields::value($tax, 'Ставка'),
            'line_type' => $service || $row->localName === 'Услуга' || XmlFields::value($row, 'ТипНоменклатуры') === 'Услуга' ? 'services' : 'goods',
        ];
    }

    private function withVat(?float $value, ?float $vat, ?DOMElement $tax): ?float
    {
        $included = mb_strtolower(XmlFields::value($tax, 'УчтеноВСумме'));

        return $value !== null && in_array($included, ['false', '0', 'нет'], true) ? $value + ($vat ?? 0) : $value;
    }

    private function vat(DOMElement $element): ?DOMElement
    {
        $taxes = XmlFields::children(XmlFields::child($element, 'Налоги'), 'Налог');
        foreach ($taxes as $tax) {
            if (preg_match('/ндс|добавленн/iu', XmlFields::value($tax, 'Наименование')) === 1) {
                return $tax;
            }
        }

        return count($taxes) === 1 && XmlFields::value($taxes[0], 'Наименование') === '' ? $taxes[0] : null;
    }
}
