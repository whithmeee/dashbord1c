<?php

namespace App\Services\Documents\Kinds;

final class DocumentKinds
{
    public const DEFAULT = 'receipt';

    /**
     * @var array<string, DocumentKind>|null
     */
    private static ?array $kinds = null;

    public static function find(string $key): DocumentKind
    {
        return self::all()[$key] ?? self::all()[self::DEFAULT];
    }

    public static function has(string $key): bool
    {
        return isset(self::all()[$key]);
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    /**
     * @return array<string, DocumentKind>
     */
    public static function all(): array
    {
        return self::$kinds ??= self::build();
    }

    /**
     * @return array<string, DocumentKind>
     */
    private static function build(): array
    {
        $kinds = [
            new DocumentKind('receipt', 'Поступление (УПД, накладная)', 'УПД', DocumentKind::PURCHASE, 'Товары', 'Поставщик', 'Организация-покупатель', true, true, true),
            new DocumentKind('receipt_services', 'Поступление услуг (акт)', 'Акт', DocumentKind::PURCHASE, 'Услуги', 'Поставщик', 'Организация-покупатель', false, false, true),
            new DocumentKind('invoice', 'Счёт на оплату от поставщика', 'Счёт', DocumentKind::PURCHASE, null, 'Поставщик', 'Организация-покупатель', false, false, true),
            new DocumentKind('sale', 'Реализация (УПД, накладная)', 'Реализация', DocumentKind::SALE, 'Товары', 'Покупатель', 'Организация-продавец', true, true, false),
            new DocumentKind('sale_services', 'Реализация услуг (акт)', 'Акт', DocumentKind::SALE, 'Услуги', 'Покупатель', 'Организация-продавец', false, false, false),
            new DocumentKind('return_to_supplier', 'Возврат товаров поставщику', 'Возврат', DocumentKind::SALE, 'Товары', 'Поставщик', 'Организация-отправитель', true, true, false),
            new DocumentKind('return_from_customer', 'Возврат товаров от покупателя', 'Возврат', DocumentKind::PURCHASE, 'Товары', 'Покупатель', 'Организация-получатель', true, true, false),
            new DocumentKind('invoice_out', 'Счёт на оплату покупателю', 'Счёт', DocumentKind::SALE, null, 'Покупатель', 'Организация-продавец', false, false, false),
        ];

        return array_combine(array_map(fn (DocumentKind $kind): string => $kind->key, $kinds), $kinds);
    }
}
