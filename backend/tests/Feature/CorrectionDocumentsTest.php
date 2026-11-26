<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Support\UploadsTaxDocuments;
use Tests\TestCase;

#[TestDox('Correction documents (UKD)')]
class CorrectionDocumentsTest extends TestCase
{
    use RefreshDatabase;
    use UploadsTaxDocuments;

    private const RECEIPT = ['Ref_Key' => 'receipt-1', 'Number' => '00000077', 'НомерВходящегоДокумента' => '418', 'ДатаВходящегоДокумента' => '2026-11-10T00:00:00', 'Date' => '2026-11-11T00:00:00', 'СуммаДокумента' => 1000];

    public function test_a_correction_is_linked_to_the_original_document_of_the_same_parties(): void
    {
        $response = $this->upload($this->correction(), [self::RECEIPT])->assertAccepted();

        $response
            ->assertJsonPath('data.base_document.match', 'found')
            ->assertJsonPath('data.base_document.ref_key', 'receipt-1')
            ->assertJsonPath('ready', true)
            ->assertJsonPath('kind.correction', true);
        $this->postJson("/api/documents/{$response->json('id')}/write")->assertOk();

        Http::assertSent(function (Request $request): bool {
            $body = $request->data();

            return $request->method() === 'POST'
                && str_contains(urldecode($request->url()), 'Document_КорректировкаПоступления')
                && $body['ДокументПоступления'] === 'receipt-1'
                && $body['ДокументПоступления_Type'] === 'StandardODATA.Document_ПоступлениеТоваровУслуг'
                && $body['Товары'][0]['Номенклатура'] === 'item-1'
                && $body['Товары'][0]['Номенклатура_Type'] === 'StandardODATA.Catalog_Номенклатура'
                && $body['Товары'][0]['КоличествоДоКорректировки'] === 10
                && $body['Товары'][0]['Количество'] === 8
                && $body['Товары'][0]['СуммаДоКорректировки'] === 1000
                && $body['Товары'][0]['Сумма'] === 800;
        });
    }

    public function test_a_correction_whose_original_is_not_in_the_base_cannot_be_written(): void
    {
        $response = $this->upload($this->correction(), [])->assertAccepted();

        $response->assertJsonPath('data.base_document.match', 'missing')->assertJsonPath('ready', false);
        $this->assertContains('base_document', $this->errorFields($response));
        $this->postJson("/api/documents/{$response->json('id')}/write")->assertUnprocessable();
    }

    public function test_an_original_with_another_number_is_not_taken(): void
    {
        $other = ['НомерВходящегоДокумента' => '999'] + self::RECEIPT;

        $this->upload($this->correction(), [$other])->assertAccepted()->assertJsonPath('data.base_document.match', 'missing');
    }

    public function test_several_originals_with_the_same_number_are_offered_and_the_chosen_one_is_written(): void
    {
        $second = ['Ref_Key' => 'receipt-2', 'Number' => '00000078'] + self::RECEIPT;
        $created = $this->upload($this->correction(), [self::RECEIPT, $second])->assertAccepted();

        $created
            ->assertJsonPath('data.base_document.match', 'ambiguous')
            ->assertJsonPath('data.base_document.candidates.1.key', 'receipt-2')
            ->assertJsonPath('ready', false);

        $data = $created->json('data');
        $data['base_document']['chosen_key'] = 'receipt-2';
        $this->patchJson("/api/documents/{$created->json('id')}", ['data' => $data])
            ->assertOk()
            ->assertJsonPath('data.base_document.ref_key', 'receipt-2')
            ->assertJsonPath('ready', true);
    }

    public function test_the_sum_of_a_correction_is_not_compared_with_its_items(): void
    {
        $response = $this->upload($this->correction(['total' => 0]), [self::RECEIPT])->assertAccepted();

        $response->assertJsonPath('ready', true);
        $this->assertNotContains('total', $this->errorFields($response));
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function correction(array $changes = []): array
    {
        return $this->document('correction_receipt', $changes + [
            'base_document' => ['number' => '418', 'date' => '2026-11-10'],
            'items' => [['name' => 'Болт М8', 'quantity' => 8, 'price' => 100, 'amount' => 800, 'before' => ['quantity' => 10, 'price' => 100, 'amount' => 1000]]],
            'total' => 800,
        ]);
    }
}
