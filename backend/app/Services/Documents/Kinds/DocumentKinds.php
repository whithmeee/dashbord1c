<?php

namespace App\Services\Documents\Kinds;

use App\Services\Documents\StockTransfer;
use App\Services\OneCConfiguration;

final class DocumentKinds
{
    public const DEFAULT = 'receipt';

    private static ?array $kinds = null;

    public static function find(string $key, ?string $profile = null): DocumentKind
    {
        $kinds = self::all($profile);

        return $kinds[$key] ?? $kinds[self::DEFAULT];
    }

    public static function has(string $key): bool
    {
        return isset(self::all()[$key]);
    }

    public static function keys(): array
    {
        return array_keys(self::all());
    }

    public static function all(?string $profile = null): array
    {
        $kinds = self::$kinds ??= self::build();
        if ($profile === OneCConfiguration::Unf->value) {
            $kinds['invoice'] = $kinds['invoice']->asItemizedInvoice();
            $kinds['invoice_out'] = $kinds['invoice_out']->asItemizedInvoice();
            $kinds['factura_in'] = $kinds['factura_in']->withBasis('receipt');
            $kinds['factura_out'] = $kinds['factura_out']->withBasis('sale');
        }

        return $kinds;
    }

    private static function build(): array
    {
        $kinds = [
            new DocumentKind(StockTransfer::TYPE, 'Перемещение товаров между складами', 'Перемещение', DocumentKind::PURCHASE, 'Товары', '', 'Организация', true, true, false),
            new DocumentKind('reconciliation', 'Акт сверки взаиморасчётов', 'Акт сверки', DocumentKind::PURCHASE, null, 'Контрагент', 'Организация', false, false, false),
            new DocumentKind('cash_receipt', 'Приходный кассовый ордер', 'ПКО', DocumentKind::SALE, null, 'Принято от', 'Организация', false, false, false, vatTotal: true),
            new DocumentKind('cash_expense', 'Расходный кассовый ордер', 'РКО', DocumentKind::PURCHASE, null, 'Получатель', 'Организация', false, false, false, vatTotal: true),
            new DocumentKind('receipt', 'Поступление (УПД, накладная)', 'УПД', DocumentKind::PURCHASE, 'Товары', 'Поставщик', 'Организация-покупатель', true, true, true),
            new DocumentKind('receipt_services', 'Поступление услуг (акт)', 'Акт', DocumentKind::PURCHASE, 'Услуги', 'Поставщик', 'Организация-покупатель', false, false, true),
            new DocumentKind('invoice', 'Счёт на оплату от поставщика', 'Счёт', DocumentKind::PURCHASE, null, 'Поставщик', 'Организация-покупатель', false, false, true),
            new DocumentKind('sale', 'Реализация (УПД, накладная)', 'Реализация', DocumentKind::SALE, 'Товары', 'Покупатель', 'Организация-продавец', true, true, false),
            new DocumentKind('sale_services', 'Реализация услуг (акт)', 'Акт', DocumentKind::SALE, 'Услуги', 'Покупатель', 'Организация-продавец', false, false, false),
            new DocumentKind('return_to_supplier', 'Возврат товаров поставщику', 'Возврат', DocumentKind::SALE, 'Товары', 'Поставщик', 'Организация-отправитель', true, true, false),
            new DocumentKind('return_from_customer', 'Возврат товаров от покупателя', 'Возврат', DocumentKind::PURCHASE, 'Товары', 'Покупатель', 'Организация-получатель', true, true, false),
            new DocumentKind('invoice_out', 'Счёт на оплату покупателю', 'Счёт', DocumentKind::SALE, null, 'Покупатель', 'Организация-продавец', false, false, false),
            new DocumentKind('factura_in', 'Счёт-фактура полученный', 'Счёт-фактура', DocumentKind::PURCHASE, null, 'Поставщик', 'Организация-покупатель', false, false, true, null, true),
            new DocumentKind('factura_out', 'Счёт-фактура выданный', 'Счёт-фактура', DocumentKind::SALE, null, 'Покупатель', 'Организация-продавец', false, false, false, null, true),
            new DocumentKind('correction_receipt', 'Корректировка поступления, товары (УКД)', 'УКД', DocumentKind::PURCHASE, 'Товары', 'Поставщик', 'Организация-покупатель', false, false, true, 'receipt'),
            new DocumentKind('correction_receipt_services', 'Корректировка поступления, услуги (УКД)', 'УКД', DocumentKind::PURCHASE, 'Услуги', 'Поставщик', 'Организация-покупатель', false, false, true, 'receipt_services'),
            new DocumentKind('correction_sale', 'Корректировка реализации, товары (УКД)', 'УКД', DocumentKind::SALE, 'Товары', 'Покупатель', 'Организация-продавец', false, false, false, 'sale'),
            new DocumentKind('correction_sale_services', 'Корректировка реализации, услуги (УКД)', 'УКД', DocumentKind::SALE, 'Услуги', 'Покупатель', 'Организация-продавец', false, false, false, 'sale_services'),
        ];

        $byKey = array_combine(array_map(fn (DocumentKind $kind): string => $kind->key, $kinds), $kinds);
        foreach ([
            'receipt' => 'Поступление товаров и услуг (УПД)',
            'sale' => 'Реализация товаров и услуг (УПД)',
            'correction_receipt' => 'Корректировка поступления, товары и услуги (УКД)',
            'correction_sale' => 'Корректировка реализации, товары и услуги (УКД)',
        ] as $key => $label) {
            $mixed = $byKey[$key]->withMixedItems($label);
            $byKey[$mixed->key] = $mixed;
        }

        return $byKey;
    }
}
