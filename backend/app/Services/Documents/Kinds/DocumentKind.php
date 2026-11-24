<?php

namespace App\Services\Documents\Kinds;

final class DocumentKind
{
    public const PURCHASE = 'purchase';

    public const SALE = 'sale';

    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $shortLabel,
        public readonly string $direction,
        public readonly ?string $itemsPart,
        public readonly string $counterpartyLabel,
        public readonly string $organizationLabel,
        public readonly bool $usesUnits,
        public readonly bool $usesWarehouse,
        public readonly bool $incomingNumber,
        public readonly ?string $basisKind = null,
        public readonly bool $vatTotal = false,
    ) {}

    public function hasItems(): bool
    {
        return $this->itemsPart !== null;
    }

    public function isSale(): bool
    {
        return $this->direction === self::SALE;
    }

    public function isCorrection(): bool
    {
        return $this->basisKind !== null;
    }

    public function comparesTotal(): bool
    {
        return $this->hasItems() && ! $this->isCorrection();
    }

    /**
     * @return array{key: string, label: string, short_label: string, direction: string, items_part: ?string, counterparty_label: string, organization_label: string, uses_units: bool, uses_warehouse: bool, has_items: bool, correction: bool, vat_total: bool}
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'short_label' => $this->shortLabel,
            'direction' => $this->direction,
            'items_part' => $this->itemsPart,
            'counterparty_label' => $this->counterpartyLabel,
            'organization_label' => $this->organizationLabel,
            'uses_units' => $this->usesUnits,
            'uses_warehouse' => $this->usesWarehouse,
            'has_items' => $this->hasItems(),
            'correction' => $this->isCorrection(),
            'vat_total' => $this->vatTotal,
        ];
    }
}
