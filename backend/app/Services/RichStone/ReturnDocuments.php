<?php

namespace App\Services\RichStone;

use App\Exceptions\OneCException;
use App\Services\OneCClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

class ReturnDocuments
{
    private const LIMIT = 500;

    public function read(OneCClient $client, string $entity, string $operation, string $organization, CarbonImmutable $month): array
    {
        $start = $month->format('Y-m-d\T00:00:00');
        $end = $month->addMonth()->format('Y-m-d\T00:00:00');
        $filter = "Организация_Key eq guid'{$organization}' and ВидОперации eq '{$operation}'"
            ." and Posted eq true and DeletionMark eq false and Date ge datetime'{$start}' and Date lt datetime'{$end}'";

        try {
            $rows = $client->fetchBounded($entity, [
                '$select' => 'Ref_Key,Number,Date,Организация_Key,ВидОперации,Posted,DeletionMark',
                '$filter' => $filter,
                '$orderby' => 'Date asc,Ref_Key asc',
            ], self::LIMIT, 5);

            return $rows === null
                ? ['status' => 'partial', 'reason' => 'Выборка превышает лимит в 500 документов или содержит следующую страницу.']
                : $this->summarize($rows, $organization, $operation, $start, $end);
        } catch (OneCException) {
            return ['status' => 'error', 'reason' => 'Не удалось прочитать документы из 1С. Проверьте подключение и публикацию источника.'];
        }
    }

    private function summarize(array $rows, string $organization, string $operation, string $start, string $end): array
    {
        $documents = [];

        foreach ($rows as $row) {
            $key = is_array($row) ? $row['Ref_Key'] ?? null : null;
            $date = is_string($key) ? $row['Date'] ?? null : null;
            $rowOrganization = is_string($key) ? $row['Организация_Key'] ?? null : null;
            if (! is_string($key) || ! Str::isUuid($key) || ! is_string($date)
                || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}$/D', $date)
                || $date < $start || $date >= $end
                || ! is_string($rowOrganization) || strtolower($rowOrganization) !== $organization
                || ($row['ВидОперации'] ?? null) !== $operation
                || ($row['Posted'] ?? null) !== true || ($row['DeletionMark'] ?? null) !== false
                || ! is_string($row['Number'] ?? null)) {
                return ['status' => 'error', 'reason' => 'Ответ 1С не соответствует выбранной организации, периоду или условиям отбора.'];
            }

            $key = strtolower($key);
            $document = ['id' => $key, 'number' => $row['Number'], 'date' => $date];
            if (isset($documents[$key]) && $documents[$key] !== $document) {
                return ['status' => 'error', 'reason' => '1С вернула противоречивые сведения об одном документе.'];
            }
            $documents[$key] = $document;
        }

        return [
            'status' => $documents === [] ? 'empty' : 'available',
            'value' => count($documents),
            'unit' => 'док.',
            'rows' => array_values($documents),
        ];
    }
}
