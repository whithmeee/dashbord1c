<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\UploadsAccountingDocumentKinds;
use Tests\TestCase;

class DocumentKindsTest extends TestCase
{
    use RefreshDatabase;
    use UploadsAccountingDocumentKinds;

    public function test_a_purchase_upd_is_a_receipt_of_goods_from_the_supplier(): void
    {
        $this->fakeBase($this->reply('upd', 'goods', self::OTHER_INN, self::OWN_INN));

        $this->upload('Универсальный передаточный документ № 2')
            ->assertJsonPath('data.type', 'receipt')
            ->assertJsonPath('data.counterparty.inn', self::OTHER_INN)
            ->assertJsonPath('data.buyer.inn', self::OWN_INN)
            ->assertJsonPath('kind.direction', 'purchase')
            ->assertJsonPath('kind.counterparty_label', 'Поставщик')
            ->assertJsonMissing(['field' => 'type']);
    }

    public function test_an_upd_issued_by_the_organization_is_a_sale_to_the_buyer(): void
    {
        $this->fakeBase($this->reply('upd', 'goods', self::OWN_INN, self::OTHER_INN));

        $this->upload('Универсальный передаточный документ № 2')
            ->assertJsonPath('data.type', 'sale')
            ->assertJsonPath('data.counterparty.inn', self::OTHER_INN)
            ->assertJsonPath('data.buyer.inn', self::OWN_INN)
            ->assertJsonPath('kind.counterparty_label', 'Покупатель')
            ->assertJsonPath('kind.organization_label', 'Организация-продавец');
    }

    public function test_an_act_is_a_document_of_services_in_both_directions(): void
    {
        $this->fakeBase($this->reply('act', 'services', self::OTHER_INN, self::OWN_INN));
        $this->upload('Акт № 7 об оказании услуг')->assertJsonPath('data.type', 'receipt_services')->assertJsonPath('kind.items_part', 'Услуги');

        $this->fakeBase($this->reply('act', 'services', self::OWN_INN, self::OTHER_INN));
        $this->upload('Акт № 7 об оказании услуг')->assertJsonPath('data.type', 'sale_services');
    }

    public function test_an_invoice_for_payment_has_no_items_and_follows_the_direction(): void
    {
        $this->fakeBase($this->reply('invoice', 'goods', self::OTHER_INN, self::OWN_INN));
        $this->upload('Счёт на оплату № 5')->assertJsonPath('data.type', 'invoice')->assertJsonPath('kind.has_items', false);

        $this->fakeBase($this->reply('invoice', 'goods', self::OWN_INN, self::OTHER_INN));
        $this->upload('Счёт на оплату № 5')->assertJsonPath('data.type', 'invoice_out');
    }

    public function test_the_title_of_the_document_wins_over_the_guess_of_the_model(): void
    {
        $this->fakeBase($this->reply('invoice', 'goods', self::OTHER_INN, self::OWN_INN));

        $this->upload('Универсальный передаточный документ № 2')->assertJsonPath('data.type', 'receipt');
    }

    public function test_a_document_without_the_organization_asks_the_user_to_check_the_kind(): void
    {
        $this->fakeBase($this->reply('upd', 'goods', self::OTHER_INN, '7700000001'));

        $this->upload('Универсальный передаточный документ № 2')
            ->assertJsonPath('data.type', 'receipt')
            ->assertJsonFragment(['field' => 'type', 'level' => 'warning', 'message' => 'Не удалось понять, вы покупатель или продавец в этом документе: проверьте вид документа и при необходимости смените его.']);
    }

    public function test_the_user_can_change_the_kind_of_a_draft(): void
    {
        $this->fakeBase($this->reply('upd', 'goods', self::OTHER_INN, self::OWN_INN));
        $draft = $this->upload('Универсальный передаточный документ № 2')->json();
        $data = $draft['data'];
        $data['type'] = 'receipt_services';

        $this->patchJson("/api/documents/{$draft['id']}", ['data' => $data])
            ->assertOk()
            ->assertJsonPath('data.type', 'receipt_services')
            ->assertJsonPath('data.unit_mode', 'none')
            ->assertJsonPath('kind.label', 'Поступление услуг (акт)');
        $this->patchJson("/api/documents/{$draft['id']}", ['data' => ['type' => 'unknown']])->assertUnprocessable();
    }

    /**
     * @return array<string, mixed>
     */
    private function written(string $text, array $reply): array
    {
        $this->fakeBase($reply);
        $id = $this->upload($text)->assertJsonPath('ready', true)->json('id');
        $this->postJson("/api/documents/{$id}/write")->assertOk();
        $body = [];
        Http::assertSent(function (Request $request) use (&$body): bool {
            if ($request->method() === 'POST' && str_contains(urldecode($request->url()), 'Document_')) {
                $body = $request->data();
            }

            return true;
        });

        return $body;
    }

    public function test_a_sale_is_written_without_the_incoming_number_and_with_the_original_number_in_the_comment(): void
    {
        $body = $this->written('Универсальный передаточный документ № 2', $this->reply('upd', 'goods', self::OWN_INN, self::OTHER_INN));

        $this->assertSame('org-1', $body['Организация_Key']);
        $this->assertSame('supplier-1', $body['Контрагент_Key']);
        $this->assertArrayNotHasKey('НомерВходящегоДокумента', $body);
        $this->assertSame('Создан ассистентом из файла (№ 2 от 05.11.2026)', $body['Комментарий']);
        $this->assertSame('item-1', $body['Товары'][0]['Номенклатура_Key']);
    }

    public function test_services_are_written_into_the_services_table_with_their_description(): void
    {
        $body = $this->written('Акт № 7 об оказании услуг', $this->reply('act', 'services', self::OTHER_INN, self::OWN_INN));

        $this->assertArrayNotHasKey('Товары', $body);
        $this->assertSame('Болт М8', $body['Услуги'][0]['Содержание']);
        $this->assertSame('item-1', $body['Услуги'][0]['Номенклатура_Key']);
        $this->assertArrayNotHasKey('ЕдиницаИзмерения_Key', $body['Услуги'][0]);
        $this->assertSame('2', $body['НомерВходящегоДокумента']);
    }

    public function test_an_invoice_to_the_buyer_is_written_as_a_header_only(): void
    {
        $body = $this->written('Счёт на оплату № 5', $this->reply('invoice', 'goods', self::OWN_INN, self::OTHER_INN));

        $this->assertSame(1000, $body['СуммаДокумента']);
        $this->assertArrayNotHasKey('Товары', $body);
        $this->assertArrayNotHasKey('Услуги', $body);
    }

    public function test_a_return_note_issued_by_the_organization_is_a_return_to_the_supplier(): void
    {
        $this->fakeBase($this->reply('return', 'goods', self::OWN_INN, self::OTHER_INN));

        $this->upload('Накладная на возврат товара № 4')
            ->assertJsonPath('data.type', 'return_to_supplier')
            ->assertJsonPath('data.counterparty.inn', self::OTHER_INN)
            ->assertJsonPath('kind.counterparty_label', 'Поставщик')
            ->assertJsonPath('kind.has_items', true);
    }

    public function test_a_return_note_sent_to_the_organization_is_a_return_from_the_customer(): void
    {
        $this->fakeBase($this->reply('return', 'goods', self::OTHER_INN, self::OWN_INN));

        $this->upload('Накладная на возврат товара № 4')
            ->assertJsonPath('data.type', 'return_from_customer')
            ->assertJsonPath('data.counterparty.inn', self::OTHER_INN)
            ->assertJsonPath('kind.counterparty_label', 'Покупатель');
    }

    public function test_a_return_to_the_supplier_is_written_into_its_own_document_with_the_goods_table(): void
    {
        $body = $this->written('Накладная на возврат товара № 4', $this->reply('return', 'goods', self::OWN_INN, self::OTHER_INN));

        $this->assertSame('supplier-1', $body['Контрагент_Key']);
        $this->assertSame('item-1', $body['Товары'][0]['Номенклатура_Key']);
        $this->assertArrayNotHasKey('НомерВходящегоДокумента', $body);
        $this->assertSame('Создан ассистентом из файла (№ 2 от 05.11.2026)', $body['Комментарий']);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST' && str_contains(urldecode($request->url()), 'Document_ВозвратТоваровПоставщику'));
    }
}
