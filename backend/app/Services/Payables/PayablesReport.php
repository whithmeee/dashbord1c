<?php

namespace App\Services\Payables;

use App\Services\SettlementTotals;

final class PayablesReport
{
    public const SORTS = ['name', 'debt', 'advance', 'due', 'overdue', 'today', 'future', 'unconfirmed'];

    private const UNNAMED = 'Поставщик без названия в публикации 1С';

    private const NOTICES = [
        'documents_unavailable' => '1С не отдала остатки в разрезе документов. Состав остатка и сроки оплаты подтвердить нельзя.',
        'terms_unsupported' => 'В публикации этой базы 1С нет подтверждённых сроков оплаты поставщикам. Весь остаток показан без срока.',
        'terms_partial' => 'Часть документов 1С не прочиталась. Сроки по ним не подтверждены и вошли в остаток без срока.',
        'names_partial' => 'Названия части поставщиков 1С не отдала.',
    ];

    private ?array $positions = null;

    public function __construct(private readonly array $snapshot, private readonly ?string $organization = null) {}

    public function rows(): array
    {
        $rows = $this->snapshot['rows'];

        return $this->organization === null ? $rows : array_filter($rows, fn (array $row): bool => $row['organization'] === $this->organization);
    }

    public function positions(): array
    {
        if ($this->positions !== null) {
            return $this->positions;
        }

        $rows = $this->rows();
        $terms = PayablesTerms::split($rows, $this->snapshot['documents'], $this->snapshot['headers'], $this->snapshot['as_of']);
        $positions = [];
        foreach (SettlementTotals::byCounterparty($rows) as $key => $totals) {
            if ($totals['debt'] > 0) {
                $name = trim($this->snapshot['names'][$key] ?? '');
                $positions[$key] = ['key' => $key, 'name' => $name === '' ? self::UNNAMED : $name] + $totals + $terms[$key];
            }
        }

        return $this->positions = $positions;
    }

    public function summary(?array $positions = null): array
    {
        $positions ??= $this->positions();
        $sum = fn (string $field): int => array_sum(array_column($positions, $field));

        return [
            'suppliers' => count($positions),
            'debt' => $sum('debt'),
            'advance' => $sum('advance'),
            'due' => $sum('due'),
            'overdue' => $sum('overdue'),
            'today' => $sum('today'),
            'future' => $sum('future'),
            'unconfirmed' => $sum('unconfirmed'),
        ];
    }

    public function table(string $search = '', string $sort = 'due', string $direction = 'desc'): array
    {
        $needle = mb_strtolower(trim($search));
        $positions = array_filter($this->positions(), fn (array $row): bool => $needle === '' || str_contains(mb_strtolower($row['name']), $needle));
        $factor = $direction === 'asc' ? 1 : -1;
        usort($positions, fn (array $left, array $right): int => $factor * ($sort === 'name'
            ? strcmp(mb_strtolower($left['name']), mb_strtolower($right['name']))
            : $left[$sort] <=> $right[$sort]) ?: strcmp(mb_strtolower($left['name']), mb_strtolower($right['name'])));

        return $positions;
    }

    public function organizations(): array
    {
        $active = array_unique(array_column(array_filter($this->snapshot['rows'], fn (array $row): bool => $row['debt'] > 0), 'organization'));
        $options = [];
        foreach ($this->snapshot['organizations'] as $id => $name) {
            if (in_array($id, $active, true)) {
                $options[] = ['id' => $id, 'name' => $name === '' ? 'Организация без названия' : $name];
            }
        }

        return $options;
    }

    public function notices(): array
    {
        return array_values(array_filter(array_map(fn (string $code): ?array => isset(self::NOTICES[$code]) ? ['code' => $code, 'message' => self::NOTICES[$code]] : null, $this->snapshot['issues'])));
    }

    public function termsAvailable(): bool
    {
        return array_intersect(['documents_unavailable', 'terms_unsupported'], $this->snapshot['issues']) === [] && $this->snapshot['documents'] !== [];
    }

    public function asOf(): string
    {
        return $this->snapshot['as_of'];
    }

    public function snapshot(): array
    {
        return $this->snapshot;
    }
}
