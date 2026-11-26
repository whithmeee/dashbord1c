<?php

namespace App\Services;

enum OneCConfiguration: string
{
    case Accounting = 'accounting';
    case Unf = 'unf';

    public const ACCOUNTING_RECEIPT = 'Document_ПоступлениеТоваровУслуг';

    public const ACCOUNTING_SALE = 'Document_РеализацияТоваровУслуг';

    public const UNF_RECEIPT = 'Document_ПриходнаяНакладная';

    public const UNF_SALE = 'Document_РасходнаяНакладная';

    public static function detect(array $schema): ?self
    {
        $accounting = isset($schema[self::ACCOUNTING_RECEIPT]) || isset($schema[self::ACCOUNTING_SALE]);
        $unf = isset($schema[self::UNF_RECEIPT]) || isset($schema[self::UNF_SALE]);

        return match (true) {
            $accounting && ! $unf => self::Accounting,
            $unf && ! $accounting => self::Unf,
            default => null,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Accounting => 'Бухгалтерия предприятия',
            self::Unf => 'Управление нашей фирмой',
        };
    }
}
