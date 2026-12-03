<?php

namespace App\Services;

class DataQualityRules
{
    private const COUNTERPARTY = 'Catalog_Контрагенты';

    public function inspect(array $rows, array $contractOwners, array $capabilities, ?array $activity = null): array
    {
        $active = $this->activeCounterparties($rows);
        $issues = [];

        foreach ($active as $row) {
            array_push($issues, ...$this->counterpartyIssues($row, $contractOwners, $capabilities, $activity));
        }

        array_push($issues, ...$this->duplicateInnIssues($rows, $capabilities['tax_details']));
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

    public function invalidInnIssues(array $rows, array $capabilities): array
    {
        $capabilities['contracts'] = false;
        $issues = [];
        foreach ($this->activeCounterparties($rows) as $row) {
            foreach ($this->counterpartyIssues($row, [], $capabilities, null) as $issue) {
                if ($issue->rule === 'invalid_inn') {
                    $issues[] = $issue;
                }
            }
        }

        return $issues;
    }

    public function duplicateInnGroups(array $rows): array
    {
        $groups = [];
        foreach ($this->activeCounterparties($rows) as $row) {
            $inn = trim((string) ($row['ИНН'] ?? ''));
            $id = (string) ($row['Ref_Key'] ?? '');
            if ($inn === '' || $id === '') {
                continue;
            }

            $kpp = trim((string) ($row['КПП'] ?? ''));
            $key = json_encode([$inn, $kpp], JSON_THROW_ON_ERROR);
            $groups[$key] ??= ['inn' => $inn, 'kpp' => $kpp, 'cards' => []];
            $groups[$key]['cards'][strtolower($id)] = $row;
        }

        return array_values(array_filter($groups, fn (array $group): bool => count($group['cards']) > 1));
    }

    private function activeCounterparties(array $rows): array
    {
        return array_values(array_filter(
            $rows,
            fn (array $row): bool => ! ($row['DeletionMark'] ?? false) && ! ($row['IsFolder'] ?? false),
        ));
    }

    private function counterpartyIssues(array $row, array $contractOwners, array $capabilities, ?array $activity): array
    {
        $id = (string) ($row['Ref_Key'] ?? '');
        $title = trim((string) ($row['Description'] ?? '')) ?: 'Контрагент без наименования';
        $legalType = CounterpartyLegalTypes::classify((string) ($row[CounterpartyLegalTypes::FIELD] ?? ''));
        $fields = $this->taxFields($row);
        $issues = [];

        array_push($issues, ...TaxDetailIssues::find($row, $title, $legalType, $capabilities, $fields));

        if ($capabilities['contracts'] && ! isset($contractOwners[$id]) && ($activity === null || isset($activity[$id]))
            && (($activity[$id] ?? false) || ! CounterpartyNames::isTaxOrSocialInsuranceAuthority($title))) {
            $issues[] = $this->issue('missing_contract', 'warning', 'contracts', $id, $title, $activity === null ? 'Нет активного договора с контрагентом.' : 'Нет активного договора, хотя за последний год с контрагентом были документы.', $legalType);
        }

        return $issues;
    }

    private function duplicateInnIssues(array $rows, bool $supported): array
    {
        if (! $supported) {
            return [];
        }

        $issues = [];
        foreach ($this->duplicateInnGroups($rows) as $group) {
            $rowsWithSameInn = $group['cards'];
            foreach ($rowsWithSameInn as $row) {
                $id = (string) $row['Ref_Key'];
                $title = trim((string) $row['Description']) ?: 'Контрагент без наименования';
                $legalType = CounterpartyLegalTypes::classify((string) ($row[CounterpartyLegalTypes::FIELD] ?? ''));
                $issues[] = $this->issue('duplicate_inn', 'critical', 'duplicates', $id, $title, 'ИНН и КПП совпадают ещё у '.(count($rowsWithSameInn) - 1).' контрагента.', $legalType);
            }
        }

        return $issues;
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
