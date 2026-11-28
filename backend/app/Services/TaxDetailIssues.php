<?php

namespace App\Services;

final class TaxDetailIssues
{
    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, bool>  $capabilities
     * @param  array<string, string>  $fields
     * @return list<DataQualityIssue>
     */
    public static function find(array $row, string $title, ?string $legalType, array $capabilities, array $fields): array
    {
        if (! $capabilities['tax_details']) {
            return [];
        }

        $make = fn (string $rule, string $severity, string $message): DataQualityIssue => new DataQualityIssue(
            "{$rule}:{$row['Ref_Key']}",
            $rule,
            $severity,
            'tax_details',
            'Catalog_Контрагенты',
            (string) $row['Ref_Key'],
            $title,
            $message,
            $legalType,
            $fields,
        );

        return array_values(array_filter([
            self::inn($row, $title, $legalType, $capabilities, $make),
            self::kpp($row, $legalType, $capabilities, $make),
        ]));
    }

    private static function inn(array $row, string $title, ?string $legalType, array $capabilities, callable $make): ?DataQualityIssue
    {
        $inn = trim((string) ($row['ИНН'] ?? ''));

        if ($inn === '') {
            $optional = CounterpartyNames::isPrivatePerson($title, $legalType);

            return $make(
                'missing_inn',
                $optional ? 'info' : 'critical',
                $optional ? 'Не указан ИНН: для физического лица он не обязателен.' : 'Не указан ИНН.',
            );
        }

        $confirmed = $capabilities['inn_validation'] ? ($row['ИННВведенКорректно'] ?? null) : null;

        return match (true) {
            $legalType === 'other' => null,
            ! TaxNumbers::validInn($inn) && $confirmed !== true => $make('invalid_inn', 'critical', 'ИНН указан неверно: не сходится контрольная сумма или длина.'),
            $confirmed === false => $make('unconfirmed_inn', 'info', 'ИНН выглядит правильно, но 1С не отметила его как проверенный. Откройте карточку в 1С и нажмите «Записать».'),
            default => null,
        };
    }

    private static function kpp(array $row, ?string $legalType, array $capabilities, callable $make): ?DataQualityIssue
    {
        $kpp = trim((string) ($row['КПП'] ?? ''));
        $legalEntity = $capabilities['legal_type'] && ($row['ЮридическоеФизическоеЛицо'] ?? '') === 'ЮридическоеЛицо';

        if ($kpp === '') {
            return $legalEntity ? $make('missing_kpp', 'warning', 'У юридического лица не указан КПП.') : null;
        }

        $confirmed = $capabilities['kpp_validation'] ? ($row['КППВведенКорректно'] ?? null) : null;

        return match (true) {
            $legalType === 'other' => null,
            ! TaxNumbers::validKpp($kpp) && $confirmed !== true => $make('invalid_kpp', 'warning', 'КПП указан неверно: должно быть 9 знаков, например 770701001.'),
            $confirmed === false => $make('unconfirmed_kpp', 'info', 'КПП выглядит правильно, но 1С не отметила его как проверенный. Откройте карточку в 1С и нажмите «Записать».'),
            default => null,
        };
    }
}
