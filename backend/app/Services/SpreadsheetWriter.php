<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Throwable;

abstract class SpreadsheetWriter
{
    public const CONTENT_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    private const DATE_FORMAT = 'DD.MM.YYYY';

    private const MONEY_FORMAT = '#,##0.00';

    /**
     * @param  list<array{0: string, 1: int}>  $columns
     */
    protected function header(Worksheet $sheet, array $columns): void
    {
        foreach ($columns as $index => [$title, $width]) {
            $column = $this->column($index);
            $this->text($sheet, $column.'1', $title);
            $sheet->getColumnDimension($column)->setWidth($width);
        }

        $last = $this->column(count($columns) - 1);
        $sheet->getStyle("A1:{$last}1")->getFont()->setBold(true);
        $sheet->freezePane('A2');
    }

    protected function text(Worksheet $sheet, string $cell, mixed $value): void
    {
        $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
    }

    protected function money(Worksheet $sheet, string $cell, mixed $value): void
    {
        if (! is_numeric($value)) {
            return;
        }

        $sheet->setCellValueExplicit($cell, (float) $value, DataType::TYPE_NUMERIC);
        $sheet->getStyle($cell)->getNumberFormat()->setFormatCode(self::MONEY_FORMAT);
    }

    protected function date(Worksheet $sheet, string $cell, mixed $value): void
    {
        try {
            $moment = $value === null || $value === '' ? null : CarbonImmutable::parse((string) $value);
        } catch (Throwable) {
            $moment = null;
        }

        if ($moment === null) {
            return;
        }

        $sheet->setCellValueExplicit($cell, Date::PHPToExcel($moment), DataType::TYPE_NUMERIC);
        $sheet->getStyle($cell)->getNumberFormat()->setFormatCode(self::DATE_FORMAT);
        $sheet->getStyle($cell)->getAlignment()->setHorizontal('left');
    }

    protected function link(Worksheet $sheet, string $cell, mixed $url): void
    {
        if (! is_string($url) || $url === '') {
            return;
        }

        $this->text($sheet, $cell, $url);
        $sheet->getCell($cell)->getHyperlink()->setUrl($url);
    }

    protected function column(int $index): string
    {
        return chr(ord('A') + $index);
    }

    protected function bytes(Spreadsheet $spreadsheet): string
    {
        $path = tempnam(sys_get_temp_dir(), 'report');

        try {
            (new Xlsx($spreadsheet))->save($path);

            return (string) file_get_contents($path);
        } finally {
            @unlink($path);
            $spreadsheet->disconnectWorksheets();
        }
    }
}
