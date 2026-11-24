<?php

namespace App\Services\Documents;

use App\Services\Documents\Kinds\DocumentKind;
use App\Services\Documents\Kinds\DocumentKinds;
use App\Services\OneCClient;

class DocumentClassifier
{
    private const HEAD_LENGTH = 400;

    private const FORM_PATTERNS = [
        'return' => '/возврат/iu',
        'upd' => '/универсальн\S*\s+передаточн\S*\s+документ|\bУПД\b/iu',
        'torg12' => '/товарн\S*\s+накладн\S*|торг-?\s?12/iu',
        'invoice' => '/сч[её]т\s+(на\s+оплату|№|\d)/iu',
        'act' => '/\bакт\b/iu',
    ];

    public function __construct(private readonly DocumentResolver $resolver) {}

    /**
     * Decide the kind of the document and orient its parties towards the organization of the base.
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    public function classify(OneCClient $client, array $raw, string $text): array
    {
        if (isset($raw['counterparty']) && DocumentKinds::has((string) ($raw['type'] ?? ''))) {
            return $raw;
        }

        $seller = (array) ($raw['seller'] ?? []);
        $buyer = (array) ($raw['buyer'] ?? []);
        $sellerOwn = $this->resolver->isOwnOrganization($client, $seller);
        $buyerOwn = $this->resolver->isOwnOrganization($client, $buyer);
        $direction = $sellerOwn && ! $buyerOwn ? DocumentKind::SALE : DocumentKind::PURCHASE;
        $kind = $this->kind($this->form($text, (string) ($raw['form'] ?? '')), (string) ($raw['items_kind'] ?? ''), $direction);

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

        return match (true) {
            $form === 'return' => $sale ? 'return_to_supplier' : 'return_from_customer',
            $form === 'invoice' => $sale ? 'invoice_out' : 'invoice',
            $form === 'act' || $itemsKind === 'services' => $sale ? 'sale_services' : 'receipt_services',
            default => $sale ? 'sale' : 'receipt',
        };
    }
}
