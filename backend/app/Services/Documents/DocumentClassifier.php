<?php

namespace App\Services\Documents;

use App\Services\Documents\Kinds\DocumentKind;
use App\Services\Documents\Kinds\DocumentKinds;
use App\Services\OneCClient;

class DocumentClassifier
{
    private const HEAD_LENGTH = 400;

    private const FORM_PATTERNS = [
        StockTransfer::TYPE => '/перемещени[ея]\s+(?:товар\S*|запас\S*|материал\S*|между\s+складами)|перемещени[ея]\s+внутри|внутренн\S*\s+перемещени|перемещение(?:товаров|запасов)|торг[ -]?13/iu',
        'pko' => '/приходн\S*\s+кассов\S*\s+ордер|\bКО\s*[-–—]\s*1\b|\bПКО\b/iu',
        'rko' => '/расходн\S*\s+кассов\S*\s+ордер|\bКО\s*[-–—]\s*2\b|\bРКО\b/iu',
        'ukd' => '/универсальн\S*\s+корректировочн\S*|корректировочн\S*\s+сч[её]т|\bУКД\b/iu',
        'return' => '/возврат/iu',
        'upd' => '/универсальн\S*\s+передаточн\S*\s+документ|\bУПД\b/iu',
        'torg12' => '/товарн\S*\s+накладн\S*|торг-?\s?12/iu',
        'factura' => '/сч[её]т[\s-]*фактур/iu',
        'invoice' => '/сч[её]т\s+(на\s+оплату|№|\d)/iu',
        'act' => '/\bакт\b/iu',
    ];

    public function __construct(private readonly PartyMatcher $parties) {}

    public function classify(OneCClient $client, array $raw, string $text, bool $xml = false): array
    {
        if ($xml && ($raw['type'] ?? null) === 'reconciliation' && isset($raw['reconciliation'])) {
            return ReconciliationDraft::classify($client, $this->parties, $raw);
        }
        unset($raw['reconciliation']);

        if (isset($raw['counterparty']) && DocumentKinds::has((string) ($raw['type'] ?? ''))) {
            return $raw;
        }

        $seller = (array) ($raw['seller'] ?? []);
        $buyer = (array) ($raw['buyer'] ?? []);
        $hint = (string) ($raw['form'] ?? '');
        $form = $hint === StockTransfer::TYPE ? $hint : $this->form($xml ? '' : $text, $hint);
        if ($form === StockTransfer::TYPE) {
            return [
                ...$raw,
                'type' => StockTransfer::TYPE,
                'buyer' => $raw['organization'] ?? $seller,
                'counterparty' => [],
            ];
        }
        if (in_array($form, ['pko', 'rko'], true)) {
            return [
                ...$raw,
                'type' => $form === 'pko' ? CashOrder::Receipt->value : CashOrder::Expense->value,
                'counterparty' => $form === 'pko' ? $buyer : $seller,
                'buyer' => $form === 'pko' ? $seller : $buyer,
                'direction_uncertain' => false,
            ];
        }

        $sellerOwn = $this->parties->isOwnOrganization($client, $seller);
        $buyerOwn = $this->parties->isOwnOrganization($client, $buyer);
        $direction = $sellerOwn && ! $buyerOwn ? DocumentKind::SALE : DocumentKind::PURCHASE;
        $rowTypes = array_column((array) ($raw['items'] ?? []), 'line_type');
        $mixed = in_array('goods', $rowTypes, true) && in_array('services', $rowTypes, true);
        $kind = $this->kind($form, $mixed ? 'mixed' : (string) ($raw['items_kind'] ?? ''), $direction);

        return [
            ...$raw,
            'type' => $kind,
            'counterparty' => $direction === DocumentKind::SALE ? $buyer : $seller,
            'buyer' => $direction === DocumentKind::SALE ? $seller : $buyer,
            'direction_uncertain' => $sellerOwn === $buyerOwn,
        ];
    }

    private function form(string $text, string $hint): string
    {
        $head = mb_substr($text, 0, self::HEAD_LENGTH);

        foreach (self::FORM_PATTERNS as $form => $pattern) {
            if (preg_match($pattern, $head) === 1) {
                return $form;
            }
        }

        return array_key_exists($hint, self::FORM_PATTERNS) ? $hint : 'upd';
    }

    private function kind(string $form, string $itemsKind, string $direction): string
    {
        $sale = $direction === DocumentKind::SALE;

        $services = $form === 'act' || $itemsKind === 'services';

        return match (true) {
            $itemsKind === 'mixed' && $form === 'ukd' => $sale ? 'correction_sale_mixed' : 'correction_receipt_mixed',
            $itemsKind === 'mixed' && in_array($form, ['upd', 'torg12'], true) => $sale ? 'sale_mixed' : 'receipt_mixed',
            $form === 'ukd' => 'correction_'.($sale ? 'sale' : 'receipt').($services ? '_services' : ''),
            $form === 'factura' => $sale ? 'factura_out' : 'factura_in',
            $form === 'return' => $sale ? 'return_to_supplier' : 'return_from_customer',
            $form === 'invoice' => $sale ? 'invoice_out' : 'invoice',
            $services => $sale ? 'sale_services' : 'receipt_services',
            default => $sale ? 'sale' : 'receipt',
        };
    }
}
