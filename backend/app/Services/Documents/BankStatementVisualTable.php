<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentException;

final class BankStatementVisualTable
{
    public function __construct(private readonly BankStatementTable $table) {}

    public function rows(array $pages): array
    {
        $header = $anchors = $rows = [];
        $semantics = $accounts = [];
        foreach ($pages as $page) {
            $started = false;
            foreach ($this->lines($page) as $words) {
                $segments = $this->segments($words);
                $labels = array_column($segments, 'text');
                $mapping = $this->table->visualHeader($labels);
                if ($mapping !== []) {
                    if ($header === []) {
                        $header = $labels;
                        $semantics = $mapping;
                    } elseif (count($header) !== count($labels) || $mapping !== $semantics) {
                        throw new DocumentException('Колонки на страницах выписки различаются. Загрузите страницы отдельными файлами или используйте Excel.');
                    }
                    $anchors = $segments;
                    $started = true;

                    continue;
                }

                $label = implode(' ', array_column($words, 'text'));
                if (! $started && preg_match('/^(?:выписка по )?(?:расч[её]тный\s+сч[её]т|сч[её]т[ау]?|account)\s*[№:#]?\s*(\d{20})(?!\d)/iu', $label, $account)) {
                    $accounts[] = $account[1];

                    continue;
                }
                if ($header === []) {
                    if (preg_match('/^(?:\d{2}[.\/]\d{2}[.\/]\d{4}|\d{4}-\d{2}-\d{2})\s+.+\d+[,.]\d{2}(?:\s|$)/', $label)) {
                        throw new DocumentException('Операции найдены раньше заголовков. Загрузите файл со всеми страницами по порядку.');
                    }

                    continue;
                }
                if ($this->table->summaryRow([$label]) || preg_match('/^(?:стр(?:аница)?\.?\s+\d|отч[её]т сформирован|выписка по сч[её]ту|банковская выписка)/iu', $label)) {
                    continue;
                }

                $started = true;
                $cells = $this->columns($words, $anchors);
                if (trim(implode('', $cells)) === '') {
                    continue;
                }

                if ($rows !== [] && $this->isContinuation($cells, $semantics)) {
                    $last = array_key_last($rows);
                    foreach ($cells as $column => $text) {
                        $rows[$last][$column] = trim($rows[$last][$column].' '.$text);
                    }

                    continue;
                }
                $rows[] = $cells;
            }
        }

        if ($header === [] || $rows === []) {
            throw new DocumentException('В PDF или скане не найдена таблица операций с датой и суммами. Загрузите более чёткий скан или выписку в Excel.');
        }
        if (count($rows) > BankStatementValues::MAX_OPERATIONS) {
            throw new DocumentException('Выписка содержит больше 250 строк. Разделите файл на несколько частей.');
        }

        $accounts = array_values(array_unique($accounts));
        if (count($accounts) > 1) {
            throw new DocumentException('В PDF или скане указано несколько расчётных счетов. Загрузите выписку по одному счёту.');
        }

        return ['rows' => [$header, ...$rows], 'account' => $accounts[0] ?? null];
    }

    private function lines(array $words): array
    {
        $words = array_values(array_filter($words, fn (array $word): bool => $word['text'] !== '' && $word['height'] > 0));
        usort($words, fn (array $a, array $b): int => $this->middle($a) <=> $this->middle($b));
        $lines = [];
        $middle = $height = null;
        foreach ($words as $word) {
            $position = $this->middle($word);
            if ($middle === null || abs($position - $middle) > max(1.3, min($height, $word['height']) * 0.62)) {
                $lines[] = [];
                $middle = $position;
                $height = $word['height'];
            }
            $lines[array_key_last($lines)][] = $word;
        }
        foreach ($lines as &$line) {
            usort($line, fn (array $a, array $b): int => $a['x'] <=> $b['x']);
        }
        unset($line);

        return $lines;
    }

    private function middle(array $word): float
    {
        return $word['y'] + $word['height'] / 2;
    }

    private function segments(array $words): array
    {
        $segments = [];
        foreach ($words as $word) {
            $last = array_key_last($segments);
            if ($last === null || $word['x'] - $segments[$last]['right'] > 12) {
                $segments[] = $word;
            } else {
                $segments[$last]['right'] = $word['right'];
                $segments[$last]['text'] .= ' '.$word['text'];
            }
        }

        return $segments;
    }

    private function columns(array $words, array $anchors): array
    {
        $boundaries = [];
        foreach (array_slice($anchors, 1, null, true) as $index => $anchor) {
            $boundaries[] = ($anchors[$index - 1]['right'] + $anchor['x']) / 2;
        }
        $values = array_fill(0, count($anchors), '');
        foreach ($words as $word) {
            $center = ($word['x'] + $word['right']) / 2;
            $column = count(array_filter($boundaries, fn (float $boundary): bool => $center >= $boundary));
            $values[$column] = ltrim($values[$column].' '.$word['text']);
        }

        return $values;
    }

    private function isContinuation(array $cells, array $mapping): bool
    {
        foreach ($cells as $column => $value) {
            if ($value !== '' && ! in_array($column, array_intersect_key($mapping, ['purpose' => true, 'party_name' => true]), true)) {
                return false;
            }
        }

        return true;
    }
}
