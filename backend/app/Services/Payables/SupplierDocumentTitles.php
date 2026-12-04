<?php

namespace App\Services\Payables;

final class SupplierDocumentTitles
{
    private const TITLES = [
        'Document_ПриходнаяНакладная' => 'Приходная накладная',
        'Document_ПоступлениеТоваровУслуг' => 'Поступление товаров и услуг',
        'Document_АктВыполненныхРабот' => 'Акт выполненных работ',
        'Document_КорректировкаПоступления' => 'Корректировка поступления',
        'Document_СчетНаОплатуПоставщика' => 'Счёт поставщика',
        'Document_СчетНаОплатуВходящий' => 'Счёт поставщика',
    ];

    public static function for(string $entity): string
    {
        return self::TITLES[$entity] ?? 'Документ 1С';
    }

    public static function label(string $entity, string $number, string $date): string
    {
        $formatted = $date === '' ? '' : implode('.', array_reverse(explode('-', $date)));

        return self::for($entity).($number === '' ? '' : ' № '.$number).($formatted === '' ? '' : ' от '.$formatted);
    }
}
