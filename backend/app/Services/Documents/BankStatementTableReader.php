<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use Throwable;
use ZipArchive;

final class BankStatementTableReader
{
    private const MAX_LINES = 320;

    private const MAX_COLUMNS = 64;

    public function csv(string $source): array
    {
        $best = null;
        $bestScore = 0;
        foreach ([';', ',', "\t"] as $delimiter) {
            $lines = $this->csvLines($source, $delimiter, 25);
            $counts = array_count_values(array_filter(array_map('count', $lines), fn (int $width): bool => $width > 1 && $width <= self::MAX_COLUMNS));
            foreach ($counts as $width => $count) {
                $score = $count * 100 + $width;
                if ($score > $bestScore) {
                    $best = $delimiter;
                    $bestScore = $score;
                }
            }
        }

        if ($best === null) {
            throw new DocumentException('В CSV не найдены колонки с разделителем «;», запятой или табуляцией.');
        }

        $rows = $this->csvLines($source, $best, self::MAX_LINES + 1);
        if (count($rows) > self::MAX_LINES || max(array_map('count', $rows)) > self::MAX_COLUMNS) {
            throw new DocumentException('Таблица слишком велика. Загрузите один лист до 250 операций и 64 столбцов.');
        }

        return $rows;
    }

    private function csvLines(string $source, string $delimiter, int $limit): array
    {
        $handle = fopen('php://temp', 'w+b');
        fwrite($handle, $source);
        rewind($handle);
        $rows = [];
        try {
            while (count($rows) < $limit && ($row = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
                $rows[] = array_map(fn (?string $value): string => trim($value ?? ''), $row);
            }
        } finally {
            fclose($handle);
        }

        return $rows;
    }

    public function excel(string $path): array
    {
        $this->checkArchive($path);
        try {
            $reader = IOFactory::createReaderForFile($path, [IOFactory::READER_XLS, IOFactory::READER_XLSX]);
            $sheets = array_values(array_filter($reader->listWorksheetInfo($path), fn (array $sheet): bool => $sheet['totalRows'] > 1));
            if (count($sheets) !== 1 || $sheets[0]['totalRows'] > self::MAX_LINES || $sheets[0]['totalColumns'] > self::MAX_COLUMNS) {
                throw new DocumentException('Загрузите Excel с одной заполненной вкладкой, до 250 операций и 64 столбцов.');
            }

            $info = $sheets[0];
            $reader->setLoadSheetsOnly($info['worksheetName']);
            $reader->setReadEmptyCells(false);
            $book = $reader->load($path);
            try {
                $sheet = $book->getActiveSheet();
                $rows = [];
                for ($line = 1; $line <= $info['totalRows']; $line++) {
                    $values = [];
                    for ($column = 1; $column <= $info['totalColumns']; $column++) {
                        $cell = $sheet->getCell([$column, $line]);
                        $raw = $cell->getValue();
                        $values[] = match (true) {
                            $cell->getDataType() === DataType::TYPE_FORMULA => '[формула]',
                            is_numeric($raw) && Date::isDateTime($cell) => Date::excelToDateTimeObject((float) $raw)->format('Y-m-d'),
                            is_numeric($raw) && ! is_string($raw) && abs($raw) >= 1e15 => '[длинный номер нужно сохранить как текст]',
                            default => trim((string) $raw),
                        };
                    }
                    $rows[] = $values;
                }

                return $rows;
            } finally {
                $book->disconnectWorksheets();
            }
        } catch (DocumentException $error) {
            throw $error;
        } catch (Throwable $error) {
            throw new DocumentException('Не удалось открыть выписку Excel. Проверьте формат и отсутствие пароля.', 0, $error);
        }
    }

    private function checkArchive(string $path): void
    {
        if (file_get_contents($path, false, null, 0, 4) !== "PK\x03\x04") {
            return;
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new DocumentException('Не удалось открыть архив Excel.');
        }
        try {
            $bytes = 0;
            for ($file = 0; $file < $zip->numFiles; $file++) {
                $bytes += $zip->statIndex($file)['size'] ?? 0;
                if ($bytes > 16000000 || $file >= 200) {
                    throw new DocumentException('Внутренние данные Excel слишком велики. Сохраните выписку в CSV или новый XLSX.');
                }
            }
        } finally {
            $zip->close();
        }
    }
}
