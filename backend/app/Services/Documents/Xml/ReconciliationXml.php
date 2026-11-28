<?php

namespace App\Services\Documents\Xml;

use App\Exceptions\DocumentException;
use DOMElement;
use DOMXPath;

final class ReconciliationXml
{
    public function extract(DOMElement $document): array
    {
        $details = XmlFields::child($document, 'СвДокКрАкт');
        $table = XmlFields::child($document, 'ТаблАкт');
        if ($details === null || $table === null) {
            throw new DocumentException('Загрузите титул отправителя акта сверки с периодом и таблицей расчётов.');
        }

        $xpath = new DOMXPath($document->ownerDocument);
        $rows = [];
        foreach ($xpath->query('.//*[local-name()="СвОпер"]', $table) as $row) {
            $rows[] = $this->operation($row);
        }

        return [
            'type' => 'reconciliation',
            'number' => XmlFields::value($document, 'НомерАкт'),
            'date' => XmlFields::date(XmlFields::value($document, 'ДатаИнфОтпр')),
            'reconciliation' => [
                'sender' => $this->party(XmlFields::child($details, 'СвОтпр')),
                'recipient' => $this->party(XmlFields::child($details, 'СвПол')),
                'from' => XmlFields::date(XmlFields::value($document, 'ДатаНачПер')),
                'to' => XmlFields::date(XmlFields::value($document, 'ДатаОкПер')),
                'currency' => XmlFields::value($details, 'КодОКВ'),
                'opening_debit' => $this->amount($table, 'СальдоНачДеб'),
                'opening_credit' => $this->amount($table, 'СальдоНачКр'),
                'turnover_debit' => $this->amount($table, 'ОборотДеб'),
                'turnover_credit' => $this->amount($table, 'ОборотКр'),
                'closing_debit' => $this->amount($table, 'СальдоКонДеб'),
                'closing_credit' => $this->amount($table, 'СальдоКонКр'),
                'rows' => $rows,
            ],
        ];
    }

    private function party(?DOMElement $party): array
    {
        $identity = XmlFields::children(XmlFields::child($party, 'ИдСв'))[0] ?? $party;
        $fio = XmlFields::child($identity, 'ФИО');
        $name = XmlFields::value($identity, 'НаимОрг', 'Наим');
        if ($name === '' && $fio !== null) {
            $name = implode(' ', array_filter(array_map(fn (string $part): string => XmlFields::value($fio, $part), ['Фамилия', 'Имя', 'Отчество'])));
        }

        return [
            'name' => $name ?: XmlFields::value($party, 'КраткНазв'),
            'inn' => XmlFields::value($identity, 'ИННЮЛ', 'ИННФЛ', 'ИНН'),
            'kpp' => XmlFields::value($identity, 'КПП'),
        ];
    }

    private function operation(DOMElement $row): array
    {
        $document = $row->parentNode instanceof DOMElement && $row->parentNode->localName === 'ДокСв' ? $row->parentNode : null;
        $group = $document?->parentNode;

        return [
            'date' => XmlFields::date(XmlFields::value($row, 'ДатаОпер')) ?: XmlFields::date(XmlFields::value($document, 'ДатаДок')),
            'document_date' => XmlFields::date(XmlFields::value($document, 'ДатаДок')),
            'document_number' => XmlFields::value($document, 'НомДок'),
            'document_name' => XmlFields::value($document, 'НаимДок'),
            'description' => XmlFields::value($row, 'НаимОпер'),
            'contract' => $group instanceof DOMElement ? XmlFields::value($group, 'ОписТипДог', 'НомДог') : '',
            'debit' => $this->amount($row, 'СумДебет'),
            'credit' => $this->amount($row, 'СумКредит'),
        ];
    }

    private function amount(DOMElement $node, string $field): float
    {
        $text = XmlFields::value($node, $field);

        return $text === '' ? 0.0 : (XmlFields::number($text) ?? throw new DocumentException('В акте сверки есть некорректная денежная сумма.'));
    }
}
