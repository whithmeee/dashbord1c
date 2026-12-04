<?php

namespace Tests\Feature;

use App\Models\Chat;
use App\Models\Company;
use App\Models\Integration;
use App\Models\Message;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class ChatSpreadsheetTest extends TestCase
{
    use RefreshDatabase;

    public function test_download_uses_saved_table_and_never_treats_report_text_as_a_formula(): void
    {
        $company = Company::factory()->create();
        $integration = Integration::factory()->for($company)->create();
        $chat = Chat::factory()->for($integration)->for($company, 'author')->create();
        $message = $chat->messages()->create([
            'integration_id' => $integration->id,
            'role' => Message::ROLE_ASSISTANT,
            'content' => 'Долги',
            'widget' => [
                'title' => 'Долги на 30.09.2026',
                'columns' => [
                    ['key' => 'name', 'label' => 'Контрагент', 'type' => 'text'],
                    ['key' => 'total', 'label' => 'Долг', 'type' => 'money'],
                    ['key' => 'Recorder', 'label' => 'Регистратор', 'type' => 'text'],
                ],
                'rows' => [['name' => '=1+2', 'total' => '985.12', 'Recorder' => 'hidden'], ['name' => 'Точная сумма', 'total' => '9007199254740993.1200']],
                'totals' => ['total' => '985.12'],
                'rows_total' => 3,
            ],
        ]);
        $path = "/api/chats/{$chat->id}/messages/{$message->id}/export";
        Http::fake();
        $this->actingAs($company, 'company');
        $response = $this->get($path)->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $temporary = tempnam(sys_get_temp_dir(), 'chat-spreadsheet');
        file_put_contents($temporary, $response->getContent());
        try {
            $sheet = IOFactory::createReader('Xlsx')->load($temporary)->getActiveSheet();
            $this->assertSame('B', $sheet->getHighestColumn());
            $this->assertSame('=1+2', $sheet->getCell('A2')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('A2')->getDataType());
            $this->assertSame(985.12, $sheet->getCell('B2')->getValue());
            $this->assertSame('9007199254740993.1200', $sheet->getCell('B3')->getValue());
            $this->assertSame(985.12, $sheet->getCell('B4')->getValue());
            $this->assertSame('В отчёте 2 из 3 строк.', $sheet->getCell('A7')->getValue());
        } finally {
            unlink($temporary);
        }
        Http::assertNothingSent();

        $other = Chat::factory()->for($integration)->for($company, 'author')->create();
        $this->get("/api/chats/{$other->id}/messages/{$message->id}/export")->assertNotFound();
    }
}
