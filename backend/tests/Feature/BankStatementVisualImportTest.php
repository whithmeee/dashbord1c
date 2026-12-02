<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Integration;
use App\Services\Documents\BankStatementVisualImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeAccountingBase;
use Tests\TestCase;

class BankStatementVisualImportTest extends TestCase
{
    use RefreshDatabase;

    private const OWN_ACCOUNT = '40702810000000000001';

    private const PARTY = 'c1407ca0-086b-497b-9f75-b15b05543000';

    private const COLUMNS = ['Дата', 'Номер', 'ИНН', 'Счёт контрагента', 'Дебет', 'Кредит', 'Назначение платежа'];

    public function test_text_pdf_maps_operations_from_cached_layout_without_repeat_recognition(): void
    {
        $base = $this->login();
        Http::fake();
        Process::fake([
            'pdfinfo *' => Process::result("Pages: 1\n"),
            'pdftotext *' => Process::result($this->pdfWords()),
        ]);

        $layout = $this->upload($base, FakeAccountingBase::textPdf('Bank statement'))->assertOk()
            ->assertJsonPath('kind', 'mapping')
            ->assertJsonPath('account_hint', self::OWN_ACCOUNT)
            ->assertJsonPath('suggestions.incoming', 5)
            ->assertJsonPath('suggestions.outgoing', 4);
        Http::assertNothingSent();

        $statement = app(BankStatementVisualImport::class)->parse($base, 'company:'.$base->company_id, null, [
            'recognition' => $layout->json('recognition'), 'mode' => 'split', 'header' => 1,
            'mapping' => $layout->json('suggestions'), 'opening' => '1000', 'closing' => '1750,25',
        ]);

        self::assertTrue($statement['visual']);
        self::assertTrue($statement['balanced']);
        self::assertSame(['incoming', 'outgoing'], array_column($statement['rows'], 'direction'));
        self::assertSame([125025, 50000], array_column($statement['rows'], 'amount_minor'));
        Process::assertRanTimes(fn ($process) => $process->command[0] === 'pdftotext', 1);

        $other = Integration::factory()->for($base->company)->create();
        $this->postJson('/api/bank-statements/preview', [
            'integration_id' => $other->id, 'recognition' => $layout->json('recognition'),
        ])->assertUnprocessable();
    }

    public function test_scan_uses_local_ocr_to_align_columns_and_no_network(): void
    {
        $base = $this->login();
        Http::fake();
        Process::fake(['tesseract *' => Process::result($this->scanWords())]);
        $png = UploadedFile::fake()->createWithContent('scan.png', $this->blankPng());

        $layout = $this->upload($base, $png)->assertOk()
            ->assertJsonPath('kind', 'mapping')
            ->assertJsonPath('account_hint', self::OWN_ACCOUNT)
            ->assertJsonPath('suggestions.inn', 2);
        self::assertNotNull($layout->json('recognition'));
        Http::assertNothingSent();
        Process::assertRanTimes(fn ($process) => $process->command[0] === 'tesseract', 1);
    }

    public function test_write_requires_confirmation_for_recognized_documents(): void
    {
        $base = $this->login();
        Http::fake();
        $preview = (string) Str::uuid();
        Cache::put($base->onecCacheKey('bank-preview:company:'.$base->company_id.':'.$preview), Crypt::encrypt([
            'statement' => ['visual' => true],
            'account' => [],
            'profile' => 'accounting',
        ]), now()->addHour());

        $this->postJson("/api/bank-statements/{$preview}/write", [
            'integration_id' => $base->id, 'row' => 1, 'party' => self::PARTY,
        ])->assertUnprocessable()->assertJsonPath('message', 'Сверьте распознанные операции с исходной выпиской и подтвердите проверку.');
        Http::assertNothingSent();
    }

    private function login(): Integration
    {
        $company = Company::factory()->create();
        $this->actingAs($company, 'company');

        return Integration::factory()->for($company)->create();
    }

    private function upload(Integration $base, UploadedFile $file): TestResponse
    {
        return $this->post('/api/bank-statements/preview', [
            'integration_id' => $base->id, 'file' => $file,
        ], ['Accept' => 'application/json']);
    }

    private function data(): array
    {
        return [
            ['Расчётный счёт '.self::OWN_ACCOUNT],
            self::COLUMNS,
            ['30.11.2026', '001', '7700000002', '40702810000000000002', '', '1250,25', 'Оплата по договору'],
            ['30.11.2026', '002', '7700000002', '40702810000000000002', '500,00', '', 'Оплата поставщику'],
        ];
    }

    private function words(): array
    {
        $words = [];
        foreach ($this->data() as $row => $values) {
            foreach ($values as $column => $text) {
                if ($text !== '') {
                    $words[] = [$text, 30 + 130 * $column, 30 + 23 * $row, min(110, 5 * mb_strlen($text))];
                }
            }
        }

        return $words;
    }

    private function pdfWords(): string
    {
        $words = '';
        foreach ($this->words() as [$text, $x, $y, $width]) {
            $right = $x + $width;
            $bottom = $y + 10;
            $words .= "<word xMin=\"{$x}\" yMin=\"{$y}\" xMax=\"{$right}\" yMax=\"{$bottom}\">{$text}</word>";
        }

        return '<html><body><doc><page width="1000" height="1000">'.$words.'</page></doc></body></html>';
    }

    private function blankPng(): string
    {
        $chunk = fn (string $name, string $data): string => pack('N', strlen($data)).$name.$data.pack('N', crc32($name.$data));

        return "\x89PNG\r\n\x1a\n"
            .$chunk('IHDR', pack('NNCCCCC', 1000, 1000, 8, 0, 0, 0, 0))
            .$chunk('IDAT', gzcompress(str_repeat("\0", 1001000)))
            .$chunk('IEND', '');
    }

    private function scanWords(): string
    {
        $lines = [];
        foreach ($this->words() as [$text, $x, $y, $width]) {
            $lines[] = implode("\t", [5, 1, 1, 1, 1, 1, $x, $y, $width, 10, 98, $text]);
        }

        return implode("\n", $lines);
    }
}
