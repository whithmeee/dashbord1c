<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Support\UploadsTaxDocuments;
use Tests\TestCase;

#[TestDox('Invoices')]
class TaxDocumentsTest extends TestCase
{
    use RefreshDatabase;
    use UploadsTaxDocuments;

    public function test_a_received_invoice_is_written_with_the_incoming_number_and_the_vat_amount(): void
    {
        $id = $this->upload($this->document('factura_in', ['vat_total' => 200, 'total' => 1200]))->assertAccepted()->assertJsonPath('ready', true)->json('id');

        $this->postJson("/api/documents/{$id}/write")->assertOk();

        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && str_contains(urldecode($request->url()), 'Document_СчетФактураПолученный')
            && $request->data()['НомерВходящегоДокумента'] === '418'
            && $request->data()['СуммаДокумента'] === 1200
            && $request->data()['СуммаНДСДокумента'] === 200
            && ! isset($request->data()['Товары']));
    }

    public function test_an_issued_invoice_needs_no_items_and_keeps_the_number_in_the_comment(): void
    {
        $response = $this->upload($this->document('factura_out', ['items' => [], 'vat_total' => 200, 'total' => 1200]))->assertAccepted();

        $response->assertJsonPath('ready', true)->assertJsonPath('kind.has_items', false)->assertJsonPath('kind.vat_total', true);
        $this->postJson("/api/documents/{$response->json('id')}/write")->assertOk();

        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && str_contains(urldecode($request->url()), 'Document_СчетФактураВыданный')
            && ! isset($request->data()['НомерВходящегоДокумента'])
            && str_contains($request->data()['Комментарий'], '№ 418'));
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function titles(): array
    {
        return [
            'invoice' => ['Счёт-фактура № 5 от 12.11.2026', 'goods', 'factura_in'],
            'correction of goods' => ['Универсальный корректировочный документ № 5', 'goods', 'correction_receipt'],
            'correction of services' => ['Универсальный корректировочный документ № 5', 'services', 'correction_receipt_services'],
            'corrective invoice' => ['Корректировочный счёт-фактура № 5', 'goods', 'correction_receipt'],
        ];
    }

    #[DataProvider('titles')]
    public function test_the_title_of_the_document_chooses_the_kind(string $title, string $itemsKind, string $kind): void
    {
        $reply = ['form' => 'upd', 'items_kind' => $itemsKind, 'number' => '5', 'date' => '2026-11-12', 'seller' => ['name' => 'А', 'inn' => '7701234567'], 'buyer' => ['name' => 'Б', 'inn' => '7799999999'], 'items' => [], 'total' => 100];

        $this->upload($reply, [], $title)->assertJsonPath('data.type', $kind);
    }
}
