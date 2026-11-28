<?php

namespace App\Services;

final class SimilarNameIssues
{
    private const SHOWN_OTHERS = 2;

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<DataQualityIssue>
     */
    public static function find(array $rows): array
    {
        $issues = [];

        foreach (self::groups($rows) as $members) {
            foreach ($members as $row) {
                $others = array_values(array_filter($members, fn (array $other): bool => self::inn($other) !== self::inn($row)));

                if ($others !== []) {
                    $issues[] = self::issue($row, $others);
                }
            }
        }

        return $issues;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<list<array<string, mixed>>>
     */
    private static function groups(array $rows): array
    {
        $groups = [];

        foreach ($rows as $row) {
            $name = (string) ($row['Description'] ?? '');
            $legalType = CounterpartyLegalTypes::classify((string) ($row[CounterpartyLegalTypes::FIELD] ?? ''));
            $key = CounterpartyNames::normalize($name);

            if ($key !== '' && ! CounterpartyNames::isPrivatePerson($name, $legalType)) {
                $groups[$key][] = $row;
            }
        }

        return array_values(array_filter($groups, fn (array $members): bool => count(array_unique(array_map(self::inn(...), $members))) > 1));
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<array<string, mixed>>  $others
     */
    private static function issue(array $row, array $others): DataQualityIssue
    {
        $id = (string) $row['Ref_Key'];
        $shown = array_map(fn (array $other): string => '«'.trim((string) $other['Description']).'» ('.self::innLabel($other).')', array_slice($others, 0, self::SHOWN_OTHERS));
        $rest = count($others) - self::SHOWN_OTHERS;
        $message = 'Название похоже на '.implode(', ', $shown).($rest > 0 ? " и ещё {$rest}" : '').', а ИНН другой. Проверьте, не один ли это контрагент.';

        return new DataQualityIssue(
            "similar_name:{$id}",
            'similar_name',
            'info',
            'duplicates',
            'Catalog_Контрагенты',
            $id,
            trim((string) $row['Description']) ?: 'Контрагент без наименования',
            $message,
            CounterpartyLegalTypes::classify((string) ($row[CounterpartyLegalTypes::FIELD] ?? '')),
        );
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function inn(array $row): string
    {
        return trim((string) ($row['ИНН'] ?? ''));
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function innLabel(array $row): string
    {
        $inn = trim((string) ($row['ИНН'] ?? ''));

        return $inn === '' ? 'ИНН не указан' : "ИНН {$inn}";
    }
}
