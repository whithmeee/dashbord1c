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
        return str_starts_with($this->key, 'correction_');
    }

    public function requiresBasis(): bool
    {
        return $this->basisKind !== null;
    }

    public function withBasis(string $kind): self
    {
        return new self(
            $this->key,
            $this->label,
            $this->shortLabel,
            $this->direction,
            $this->itemsPart,
            $this->counterpartyLabel,
            $this->organizationLabel,
            $this->usesUnits,
            $this->usesWarehouse,
            $this->incomingNumber,
            $kind,
            $this->vatTotal,
        );
    }

    public function comparesTotal(): bool
    {
        return $this->hasItems() && ! $this->isCorrection();
    }

    public function asItemizedInvoice(): self
    {
        return new self(
            $this->key,
            $this->label,
            $this->shortLabel,
            $this->direction,
            'Запасы',
            $this->counterpartyLabel,
            $this->organizationLabel,
            true,
            false,
            $this->incomingNumber,
            vatTotal: true,
        );
    }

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
            'requires_basis' => $this->requiresBasis(),
            'vat_total' => $this->vatTotal,
        ];
    }
}
