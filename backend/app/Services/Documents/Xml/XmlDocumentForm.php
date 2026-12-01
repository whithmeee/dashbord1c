<?php

namespace App\Services\Documents\Xml;

final class XmlDocumentForm
{
    public static function fromLabel(string $label): ?string
    {
        $label = mb_strtolower(trim($label));

        return match (true) {
            preg_match('/акт.{0,8}свер|актсверки|reconciliation/u', $label) === 1 => null,
            preg_match('/приходн.*кассов|поступлениевкассу|пко|ко[- ]?1\b|cash_receipt/u', $label) === 1 => 'pko',
            preg_match('/расходн.*кассов|расходизкассы|рко|ко[- ]?2\b|cash_expense/u', $label) === 1 => 'rko',
            preg_match('/корректиров|\bукд\b|^correction_/u', $label) === 1 => 'ukd',
            preg_match('/перемещени[ея]\s*(?:товар|запас|материал|между\s+складами)|внутренн\S*\s+перемещени|торг[ -]?13|^stock_transfer$/u', $label) === 1 => 'stock_transfer',
            preg_match('/возврат|^return_/u', $label) === 1 => 'return',
            preg_match('/универсальн.*передаточ|\bупд\b|^upd$/u', $label) === 1 => 'upd',
            preg_match('/сч[её]т[\s-]*фактур|^factura/u', $label) === 1 => 'factura',
            preg_match('/сч[её]т\s*на\s*оплату|^invoice/u', $label) === 1 => 'invoice',
            preg_match('/акт.*(работ|услуг)|поступление услуг|реализация услуг|^(act|receipt_services|sale_services)$/u', $label) === 1 => 'act',
            preg_match('/накладн|торг[- ]?12|товаровуслуг|^torg12$|^(receipt|sale)(_mixed)?$/u', $label) === 1 => 'torg12',
            default => null,
        };
    }
}
