<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentException;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Http\UploadedFile;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;

final class BankStatementVisualReader
{
    private const MAX_PAGES = 10;

    public function read(UploadedFile $file): array
    {
        $path = $file->getPathname();
        $format = strtolower($file->getClientOriginalExtension());
        if ($format === 'pdf' && $file->getMimeType() === 'application/pdf') {
            return $this->pdf($path);
        }
        if (in_array($format, ['png', 'jpg', 'jpeg'], true) && in_array($file->getMimeType(), ['image/jpeg', 'image/png'], true)) {
            return [$this->image($path)];
        }

        throw new DocumentException('Не удалось открыть выписку. Загрузите PDF, JPG или PNG.');
    }

    private function pdf(string $path): array
    {
        $details = $this->command(['pdfinfo', $path], 10);
        if (! preg_match('/^Pages:\s+(\d+)\s*$/m', $details, $match) || (int) $match[1] < 1) {
            throw new DocumentException('Не удалось определить число страниц PDF.');
        }
        $count = (int) $match[1];
        if ($count > self::MAX_PAGES) {
            throw new DocumentException('Загрузите выписку PDF не более чем на 10 страницах.');
        }

        $xml = $this->command(['pdftotext', '-bbox-layout', '-enc', 'UTF-8', $path, '-'], 15);
        $document = new DOMDocument;
        if (! $document->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT)) {
            throw new DocumentException('Не удалось прочитать текстовый слой PDF.');
        }

        $xpath = new DOMXPath($document);
        $pages = [];
        foreach ($xpath->query('//*[local-name()="page"]') as $index => $page) {
            $words = $this->pdfWords($xpath, $page);
            $withDates = preg_match('/\d{2}[.\/]\d{2}[.\/]\d{4}|\d{4}-\d{2}-\d{2}/', implode(' ', array_column($words, 'text'))) === 1;
            $hasImage = count($words) < 16 || ! $withDates;
            $pages[] = $hasImage ? $this->rasterize($path, $index + 1) : $words;
        }

        if (count($pages) !== $count) {
            throw new DocumentException('Не все страницы PDF удалось прочитать.');
        }

        return $pages;
    }

    private function pdfWords(DOMXPath $xpath, DOMElement $page): array
    {
        $words = [];
        $width = (float) $page->getAttribute('width');
        $height = (float) $page->getAttribute('height');
        if ($width <= 0 || $height <= 0) {
            return [];
        }

        foreach ($xpath->query('.//*[local-name()="word"]', $page) as $word) {
            $words[] = [
                'text' => trim($word->textContent),
                'x' => 1000 * (float) $word->getAttribute('xMin') / $width,
                'right' => 1000 * (float) $word->getAttribute('xMax') / $width,
                'y' => 1000 * (float) $word->getAttribute('yMin') / $height,
                'height' => 1000 * ((float) $word->getAttribute('yMax') - (float) $word->getAttribute('yMin')) / $height,
            ];
        }

        return $words;
    }

    private function rasterize(string $path, int $page): array
    {
        $output = tempnam(sys_get_temp_dir(), 'bank-scan-');
        if ($output === false) {
            throw new DocumentException('Не удалось подготовить страницу PDF к распознаванию.');
        }

        try {
            $this->command(['pdftoppm', '-f', (string) $page, '-l', (string) $page, '-singlefile', '-scale-to', '2600', '-png', $path, $output], 12);

            return $this->image($output.'.png');
        } finally {
            if (is_file($output.'.png')) {
                unlink($output.'.png');
            }
            unlink($output);
        }
    }

    private function image(string $path): array
    {
        $size = @getimagesize($path);
        if ($size === false || $size[0] * $size[1] > 20000000) {
            throw new DocumentException('Изображение повреждено или превышает 20 мегапикселей.');
        }

        $tsv = $this->command(['tesseract', $path, 'stdout', '-l', 'rus', '--psm', '6', '--dpi', '200', 'tsv'], 15);
        $words = [];
        foreach (explode("\n", $tsv) as $line) {
            $cells = explode("\t", $line, 12);
            if (count($cells) !== 12 || $cells[0] !== '5' || trim($cells[11]) === '') {
                continue;
            }

            $words[] = [
                'text' => trim($cells[11]),
                'x' => 1000 * (int) $cells[6] / $size[0],
                'right' => 1000 * ((int) $cells[6] + (int) $cells[8]) / $size[0],
                'y' => 1000 * (int) $cells[7] / $size[1],
                'height' => 1000 * (int) $cells[9] / $size[1],
            ];
        }

        if ($words === []) {
            throw new DocumentException('На странице выписки не удалось распознать текст.');
        }

        return $words;
    }

    private function command(array $arguments, int $timeout): string
    {
        try {
            $result = Process::timeout($timeout)->env(['OMP_THREAD_LIMIT' => '1', 'LC_ALL' => 'C'])->run($arguments);
        } catch (ProcessTimedOutException $error) {
            throw new DocumentException('Распознавание выписки заняло слишком много времени. Загрузите меньше страниц или файл Excel.', 0, $error);
        }

        if ($result->failed()) {
            throw new DocumentException('Не удалось прочитать PDF или скан. Проверьте файл и качество изображения.');
        }

        return $result->output();
    }
}
