<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentException;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

class SpreadsheetTextReader
{
    private const MAX_CHARACTERS = 40000;

    private const MAX_ROWS = 3000;

    /**
     * @throws DocumentException
     */
    public function read(string $path): string
    {
        try {
            $reader = IOFactory::createReaderForFile($path, [IOFactory::READER_XLS, IOFactory::READER_XLSX]);
            $reader->setReadEmptyCells(false);
            $workbook = $reader->load($path);
        } catch (Throwable $error) {
            throw new DocumentException('Не удалось открыть таблицу Excel. Проверьте, что файл не повреждён и не защищён паролем.', 0, $error);
        }

        $lines = [];
        $length = 0;

        foreach ($workbook->getAllSheets() as $sheet) {
            foreach ($this->rows($sheet) as $line) {
                $lines[] = $line;
                $length += mb_strlen($line);

                if ($length >= self::MAX_CHARACTERS) {
                    break 2;
                }
            }
        }

        $workbook->disconnectWorksheets();

        return implode("\n", $lines);
    }

    /**
     * @return iterable<int, string>
     */
    private function rows(Worksheet $sheet): iterable
    {
        $count = 0;

        foreach ($sheet->getRowIterator() as $row) {
            $cells = $row->getCellIterator();
            $cells->setIterateOnlyExistingCells(true);
            $values = [];

            foreach ($cells as $cell) {
                $value = $this->value($cell);

                if ($value !== '') {
                    $values[] = $value;
                }
            }

            if ($values === []) {
                continue;
            }

            if (++$count > self::MAX_ROWS) {
                return;
            }

            yield implode(' | ', $values);
        }
    }

    private function value(Cell $cell): string
    {
        try {
            $value = $cell->getFormattedValue();
        } catch (Throwable) {
            $value = (string) $cell->getOldCalculatedValue();
        }

        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }
}
