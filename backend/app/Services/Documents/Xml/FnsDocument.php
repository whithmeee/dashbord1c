<?php

namespace App\Services\Documents\Xml;

use DOMElement;

final class FnsDocument
{
    public function extract(DOMElement $document): ?array
    {
        $correction = XmlFields::child($document, 'СвКСчФ');
        $header = $correction ?? XmlFields::child($document, 'СвСчФакт');
        if ($header === null) {
            return null;
        }

        $form = $correction !== null ? 'ukd' : match (XmlFields::value($document, 'Функция')) {
            'СЧФ' => 'factura',
            'ДОП', 'СЧФДОП' => 'upd',
            default => null,
        };
        if ($form === null) {
            return null;
        }

        $table = XmlFields::child($document, 'ТаблСчФакт', 'ТаблКСчФ');
        $title = XmlFields::value($document, 'НаимДокОпр', 'ПоФактХЖ');
        $serviceDocument = XmlDocumentForm::fromLabel($title) === 'act';
        $items = $form === 'factura' ? [] : array_map(
            fn (DOMElement $line): array => $this->row($line, $correction !== null, $serviceDocument),
            XmlFields::children($table, 'СведТов'),
        );
        $base = $this->basis($header, $form);
        $totals = $this->totals($table, $correction !== null);

        return [
            'form' => $form,
            'items_kind' => XmlFields::itemsKind($items),
            'number' => XmlFields::value($header, 'НомерДок', 'НомерКСчФ'),
            'date' => XmlFields::date(XmlFields::value($header, 'ДатаДок', 'ДатаКСчФ')),
            'seller' => $this->party(XmlFields::child($header, 'СвПрод')),
            'buyer' => $this->party(XmlFields::child($header, 'СвПокуп')),
            'items' => $items,
            'base_document' => $base,
        ] + $totals;
    }

    private function party(?DOMElement $party): array
    {
        $identity = XmlFields::child($party, 'ИдСв') ?? $party;
        $person = XmlFields::children($identity)[0] ?? $identity;
        $name = XmlFields::value($person, 'НаимОрг', 'Наим');
        $fio = XmlFields::child($person, 'ФИО');
        if ($name === '' && $fio !== null) {
            $name = implode(' ', array_filter(array_map(fn (string $field): string => XmlFields::value($fio, $field), ['Фамилия', 'Имя', 'Отчество'])));
        }

        return ['name' => $name, 'inn' => XmlFields::value($person, 'ИННЮЛ', 'ИННФЛ', 'ИНН'), 'kpp' => XmlFields::value($person, 'КПП')];
    }

    private function basis(DOMElement $header, string $form): array
    {
        $links = match ($form) {
            'ukd' => XmlFields::children($header, 'СчФ'),
            'factura' => XmlFields::children($header, 'ДокПодтвОтгрНом'),
            default => [],
        };
        $link = count($links) === 1 ? $links[0] : null;

        return [
            'number' => XmlFields::value($link, 'НомерСчФ', 'РеквНомерДок'),
            'date' => XmlFields::date(XmlFields::value($link, 'ДатаСчФ', 'РеквДатаДок')),
        ];
    }

    private function row(DOMElement $line, bool $correction, bool $serviceDocument): array
    {
        $extra = XmlFields::child($line, 'ДопСведТов');
        $type = match (XmlFields::value($extra, 'ПрТовРаб')) {
            '1' => 'goods',
            '2', '3' => 'services',
            default => $serviceDocument ? 'services' : null,
        };
        $values = $correction ? $this->correctionAmounts($line, 'После') : $this->amounts($line);
        $before = $correction ? $this->correctionAmounts($line, 'До') : [];
        if ($type === 'services') {
            $values = $this->serviceQuantity($values);
            if ($correction) {
                $before = $this->serviceQuantity($before);
            }
        }

        return $values + [
            'name' => XmlFields::value($line, 'НаимТов') ?: XmlFields::value($extra, 'ХарактерТов'),
            'unit' => XmlFields::value($line, 'НаимЕдИзм') ?: XmlFields::value($extra, 'НаимЕдИзмПосле', 'НаимЕдИзмДо'),
            'vat_rate' => XmlFields::value($line, 'НалСтПосле', 'НалСт', 'НалСтДо'),
            'line_type' => $type,
        ] + ($correction ? ['before' => $before] : []);
    }

    private function amounts(DOMElement $line): array
    {
        $quantity = XmlFields::number(XmlFields::value($line, 'КолТов'));
        $gross = XmlFields::number(XmlFields::value($line, 'СтТовУчНал'));
        $net = XmlFields::number(XmlFields::value($line, 'СтТовБезНДС'));
        $vat = $this->vat(XmlFields::child($line, 'СумНал'));
        $gross ??= $net === null ? null : $net + $vat;

        return $this->position($quantity, $gross, XmlFields::number(XmlFields::value($line, 'ЦенаТов')));
    }

    private function correctionAmounts(DOMElement $line, string $phase): array
    {
        $quantity = XmlFields::number(XmlFields::value($line, 'КолТов'.$phase));
        $gross = XmlFields::number(XmlFields::value(XmlFields::child($line, 'СтТовУчНал'), 'Стоим'.$phase));
        $net = XmlFields::number(XmlFields::value(XmlFields::child($line, 'СтТовБезНДС'), 'Стоим'.$phase));
        $vat = $this->vat(XmlFields::child($line, 'СумНал'.$phase));
        $gross ??= $net === null ? null : $net + $vat;

        return $this->position($quantity, $gross, XmlFields::number(XmlFields::value($line, 'ЦенаТов'.$phase)));
    }

    private function position(?float $quantity, ?float $gross, ?float $price): array
    {
        return [
            'quantity' => $quantity,
            'amount' => $gross,
            'price' => $gross !== null && $quantity ? $gross / $quantity : $price,
        ];
    }

    private function serviceQuantity(array $values): array
    {
        if ($values['quantity'] === null && $values['amount'] !== null) {
            return ['quantity' => $values['amount'] === 0.0 ? 0 : 1, 'price' => $values['amount']] + $values;
        }

        return $values;
    }

    private function totals(?DOMElement $table, bool $correction): array
    {
        $increase = XmlFields::child($table, $correction ? 'ВсегоУвел' : 'ВсегоОпл');
        $decrease = $correction ? XmlFields::child($table, 'ВсегоУм') : null;

        return [
            'total' => (XmlFields::number(XmlFields::value($increase, 'СтТовУчНалВсего')) ?? 0)
                - (XmlFields::number(XmlFields::value($decrease, 'СтТовУчНалВсего')) ?? 0),
            'vat_total' => $this->vat(XmlFields::child($increase, 'СумНалВсего', 'СумНал'))
                - $this->vat(XmlFields::child($decrease, 'СумНалВсего', 'СумНал')),
        ];
    }

    private function vat(?DOMElement $node): float
    {
        return XmlFields::number(XmlFields::value($node, 'СумНал') ?: trim($node?->textContent ?? '')) ?? 0;
    }
}
