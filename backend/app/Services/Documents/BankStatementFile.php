<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentException;
use Illuminate\Http\UploadedFile;

final class BankStatementFile
{
    public function __construct(
        private readonly BankStatementCsv $csv,
        private readonly BankClientExchange $exchange,
        private readonly BankStatementTableReader $reader,
        private readonly BankStatementTable $table,
    ) {}

    public function parse(UploadedFile $file, array $input): array
    {
        $format = strtolower($file->getClientOriginalExtension());
        $filename = $file->getClientOriginalName();
        $account = $input['account'] ?? null;
        if (in_array($format, ['xls', 'xlsx'], true)) {
            return $this->table($this->reader->excel($file->getPathname()), $input, $filename);
        }

        $text = BankStatementValues::text($file->get());
        if (preg_match('/^\s*'.BankClientExchange::SIGNATURE.'(?:\r\n|\n|\r)/', $text) === 1) {
            return $this->exchange->parse(ltrim($text), $account);
        }
        if ($format !== 'csv') {
            throw new DocumentException('Выберите текстовую выгрузку «1С:Клиент банка», CSV или Excel.');
        }
        if ($this->csv->looksLikeBankExport($text)) {
            return $this->csv->parse($text, $filename, $account);
        }

        return $this->table($this->reader->csv($text), $input, $filename);
    }

    private function table(array $rows, array $input, string $filename): array
    {
        $layout = $this->table->layout($rows, $input['header'] ?? null);

        return isset($input['mapping']) ? $this->table->parse($rows, $layout, $input, $filename) : $layout;
    }
}
