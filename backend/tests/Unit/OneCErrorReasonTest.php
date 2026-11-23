<?php

namespace Tests\Unit;

use App\Services\OneCErrorReason;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\Response;
use PHPUnit\Framework\TestCase;

class OneCErrorReasonTest extends TestCase
{
    private function reason(int $status, string $body): string
    {
        return (new OneCErrorReason)->from(new Response(new PsrResponse($status, [], $body)));
    }

    public function test_reads_the_message_of_the_odata_error_body(): void
    {
        $body = json_encode(['odata.error' => ['code' => 'Ref', 'message' => ['lang' => 'ru', 'value' => 'Значение перечисления не найдено']]], JSON_UNESCAPED_UNICODE);

        $this->assertSame('Значение перечисления не найдено', $this->reason(400, (string) $body));
    }

    public function test_reads_a_plain_error_message(): void
    {
        $this->assertSame('Нет прав', $this->reason(400, (string) json_encode(['error' => ['message' => 'Нет прав']], JSON_UNESCAPED_UNICODE)));
    }

    public function test_falls_back_to_the_text_of_a_non_json_body(): void
    {
        $this->assertSame('Ошибка записи', $this->reason(400, '<html><body><p>Ошибка   записи</p></body></html>'));
    }

    public function test_falls_back_to_the_status_when_the_body_is_empty(): void
    {
        $this->assertSame('400', $this->reason(400, ''));
    }

    public function test_cuts_a_very_long_message(): void
    {
        $this->assertSame(500, mb_strlen($this->reason(400, str_repeat('я', 900))));
    }
}
