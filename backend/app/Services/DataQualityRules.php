<?php

namespace App\Services;

class DataQualityRules
{
    private const COUNTERPARTY = 'Catalog_Контрагенты';

    public function inspect(array $rows, array $contractOwners, array $capabilities): array
    {
        $active = array_values(array_filter(
            $rows,
            fn (array $row): bool => ! ($row['DeletionMark'] ?? false) && ! ($row['IsFolder'] ?? false),
        ));
        $issues = [];

        foreach ($active as $row) {
            array_push($issues, ...$this->counterpartyIssues($row, $contractOwners, $capabilities));
        }

        array_push($issues, ...$this->duplicateInnIssues($active, $capabilities['tax_details']));
        array_push($issues, ...($capabilities['tax_details'] ? SimilarNameIssues::find($active) : []));

        usort($issues, fn (DataQualityIssue $left, DataQualityIssue $right): int => [
            $this->severityOrder($left->severity),
            $left->title,
            $left->rule,
        ] <=> [
            $this->severityOrder($right->severity),
            $right->title,
            $right->rule,
        ]);

        return $issues;
    }

    private function counterpartyIssues(array $row, array $contractOwners, array $capabilities): array
    {
        $id = (string) ($row['Ref_Key'] ?? '');
        $title = trim((string) ($row['Description'] ?? '')) ?: 'Контрагент без наименования';
        $legalType = CounterpartyLegalTypes::classify((string) ($row[CounterpartyLegalTypes::FIELD] ?? ''));
        $fields = $this->taxFields($row);
        $issues = [];

        if ($capabilities['tax_details'] && trim((string) ($row['ИНН'] ?? '')) === '') {
            $optional = CounterpartyNames::isPrivatePerson($title, $legalType);
            $issues[] = $this->issue(
                'missing_inn',
                $optional ? 'info' : 'critical',
                'tax_details',
                $id,
                $title,
                $optional ? 'Не указан ИНН: для физического лица он не обязателен.' : 'Не указан ИНН.',
                $legalType,
                $fields,
            );
        } elseif ($capabilities['inn_validation'] && ($row['ИННВведенКорректно'] ?? true) === false) {
            $issues[] = $this->issue('invalid_inn', 'critical', 'tax_details', $id, $title, 'ИНН не прошёл проверку 1С.', $legalType, $fields);
        }

        if ($this->isLegalEntity($row, $capabilities) && trim((string) ($row['КПП'] ?? '')) === '') {
            $issues[] = $this->issue('missing_kpp', 'warning', 'tax_details', $id, $title, 'У юридического лица не указан КПП.', $legalType, $fields);
        } elseif ($capabilities['kpp_validation'] && trim((string) ($row['КПП'] ?? '')) !== '' && ($row['КППВведенКорректно'] ?? true) === false) {
            $issues[] = $this->issue('invalid_kpp', 'warning', 'tax_details', $id, $title, 'КПП не прошёл проверку 1С.', $legalType, $fields);
        }

        if ($capabilities['contracts'] && ! isset($contractOwners[$id])) {
            $issues[] = $this->issue('missing_contract', 'warning', 'contracts', $id, $title, 'Нет активного договора с контрагентом.', $legalType);
        }

        return $issues;
    }

    private function duplicateInnIssues(array $rows, bool $supported): array
    {
        if (! $supported) {
            return [];
        }

        $groups = [];
        foreach ($rows as $row) {
            $inn = trim((string) ($row['ИНН'] ?? ''));
            if ($inn !== '') {
                $groups[$inn.'|'.trim((string) ($row['КПП'] ?? ''))][] = $row;
            }
        }
        $issues = [];
        foreach ($groups as $rowsWithSameInn) {
            if (count($rowsWithSameInn) < 2) {
                continue;
            }
            foreach ($rowsWithSameInn as $row) {
                $id = (string) $row['Ref_Key'];
                $title = trim((string) $row['Description']) ?: 'Контрагент без наименования';
                $legalType = CounterpartyLegalTypes::classify((string) ($row[CounterpartyLegalTypes::FIELD] ?? ''));
                $issues[] = $this->issue('duplicate_inn', 'critical', 'duplicates', $id, $title, 'ИНН и КПП совпадают ещё у '.(count($rowsWithSameInn) - 1).' контрагента.', $legalType);
            }
        }

        return $issues;
    }

    private function isLegalEntity(array $row, array $capabilities): bool
    {
        return $capabilities['legal_type']
            && $capabilities['tax_details']
            && ($row['ЮридическоеФизическоеЛицо'] ?? '') === 'ЮридическоеЛицо';
    }

    private function issue(string $rule, string $severity, string $category, string $id, string $title, string $message, ?string $legalType, array $fields = []): DataQualityIssue
    {
        return new DataQualityIssue("{$rule}:{$id}", $rule, $severity, $category, self::COUNTERPARTY, $id, $title, $message, $legalType, $fields);
    }

    private function taxFields(array $row): array
    {
        return [
            'inn' => trim((string) ($row['ИНН'] ?? '')),
            'kpp' => trim((string) ($row['КПП'] ?? '')),
            'legal_type' => ($row['ЮридическоеФизическоеЛицо'] ?? '') === 'ЮридическоеЛицо' ? 'legal' : 'other',
        ];
    }

    private function severityOrder(string $severity): int
    {
        return match ($severity) {
            'critical' => 0,
            'warning' => 1,
            default => 2,
        };
    }
}
