<?php

namespace App\Services\Documents;

use App\Services\Documents\Kinds\DocumentKind;
use App\Services\Documents\Kinds\DocumentKinds;

class DraftValidator
{
    private const TOLERANCE = 0.01;

    public function validate(array $data, ?DocumentKind $kind = null): array
    {
        $issues = [];

        $kind ??= DocumentKinds::find($data['type']);
        if ($data['number'] === '' && $kind->key !== StockTransfer::TYPE) {
            $issues[] = $this->error('number', 'Не найден номер документа. Впишите его вручную в поле «Номер».');
        }
        if ($data['date'] === '') {
            $issues[] = $this->error('date', 'Не найдена дата документа. Укажите её в поле «Дата».');
        }

        if ($kind->key === StockTransfer::TYPE) {
            return [...$issues, ...StockTransfer::issues($data), ...$this->items($data, $kind)];
        }

        array_push(
            $issues,
            ...$this->party($data['counterparty'], 'counterparty', $kind->counterpartyLabel),
            ...$this->party($data['buyer'], 'buyer', $kind->organizationLabel),
        );
        if ($kind->key === 'reconciliation') {
            return [...$issues, ...ReconciliationDraft::issues($data['reconciliation'] ?? null)];
        }
        array_push($issues, ...$this->items($data, $kind), ...$this->basis($data, $kind));

        if (($data['direction_uncertain'] ?? false) === true) {
            $issues[] = ['level' => 'warning', 'field' => 'type', 'message' => 'Не удалось понять, вы покупатель или продавец в этом документе: проверьте вид документа и при необходимости смените его.'];
        }

        if (isset($data['vat_adjusted'])) {
            $issues[] = ['level' => 'warning', 'field' => 'total', 'message' => "Суммы позиций в документе были без НДС: пересчитаны с НДС {$data['vat_adjusted']}. Проверьте."];
        }

        $cash = CashOrder::tryFrom($kind->key);
        if ($cash !== null) {
            array_push($issues, ...$this->cash($data, $cash));
        }

        if ($cash === null && ($data['contract']['match'] ?? 'missing') === 'missing') {
            $issues[] = ['level' => 'warning', 'field' => 'contract', 'message' => "Договор контрагента не найден. В справочнике 1С («Контрагенты → Договоры») нет договора между {$this->partyName($data['counterparty'])} и вашей организацией {$this->partyName($data['buyer'])}. Документ запишется без договора: нажмите «Создать договор» или перед проведением выберите договор в самом документе в 1С."];
        }
        if (($data['contract']['match'] ?? '') === CatalogLookup::AMBIGUOUS) {
            $issues[] = $this->error('contract', 'Договор требует подтверждения. Выберите нужную карточку в списке «Договор» под полями сторон. Выбор договора с другой карточки обновит контрагента в черновике.');
        }
        if (($data['contract']['match'] ?? '') === 'mismatch') {
            $issues[] = ['level' => 'warning', 'field' => 'contract', 'message' => 'Договор с реквизитами из документа не найден для выбранной организации. Проверьте договор в 1С и сохраните черновик повторно.'];
        }
        if (($data['contract']['match'] ?? '') === 'unavailable') {
            $issues[] = ['level' => 'warning', 'field' => 'contract', 'message' => '1С отклонила запрос договоров. Проверьте публикацию и права на справочник, затем сохраните черновик повторно.'];
        }
        if (($data['warehouse_invalid'] ?? false) === true) {
            $issues[] = $this->error('warehouse', 'Выбранный склад больше недоступен в 1С. Выберите склад заново.');
        }

        return $issues;
    }

    private function cash(array $data, CashOrder $order): array
    {
        $cash = $data['cash'] ?? [];
        if (empty($cash['available'])) {
            return [];
        }

        $issues = [];
        if (($cash['operation'] ?? '') !== $order->operation() || empty($cash['operation_available'])) {
            $issues[] = $this->error('cash.operation', 'Для ПКО поддерживается оплата от покупателя, для РКО — оплата поставщику. Проверьте вид операции.');
        }
        if (empty($cash['cash_key'])) {
            $issues[] = $this->error('cash.cash_key', 'Выберите действующую рублёвую кассу в редакторе.');
        }
        if (empty($cash['currency_key'])) {
            $issues[] = $this->error('cash.currency', 'В опубликованном справочнике 1С не удалось однозначно найти рубль (код 643).');
        } elseif (($data['contract']['currency_key'] ?? $cash['currency_key']) !== $cash['currency_key']) {
            $issues[] = $this->error('contract', 'Для рублёвого кассового ордера выберите договор с расчётами в рублях.');
        }
        if (empty($data['contract']['ref_key']) && ($data['contract']['match'] ?? '') !== CatalogLookup::AMBIGUOUS) {
            $issues[] = $this->error('contract', 'Для оплаты в кассовом ордере выберите или создайте договор контрагента.');
        }
        if ($data['vat_total'] < 0 || ($data['vat_total'] > 0 && $data['vat_total'] >= $data['total'])) {
            $issues[] = $this->error('vat_total', 'Сумма НДС должна быть неотрицательной и меньше суммы ордера.');
        }

        return $issues;
    }

    private function partyName(array $party): string
    {
        $name = trim((string) ($party['catalog_name'] ?? '')) ?: trim((string) ($party['name'] ?? ''));

        return $name === '' ? 'стороной документа' : "«{$name}»";
    }

    private function basis(array $data, DocumentKind $kind): array
    {
        if (! $kind->requiresBasis()) {
            return [];
        }

        $base = $data['base_document'] ?? [];
        $number = trim((string) ($base['number'] ?? ''));
        $date = $this->shortDate((string) ($base['date'] ?? ''));
        $description = implode(' ', array_filter([$number !== '' ? "№ {$number}" : null, $date !== '' ? "от {$date}" : null]));

        return match ($base['match'] ?? 'missing') {
            'missing' => [$this->error('base_document', $description === ''
                ? 'Укажите номер и дату документа-основания в блоке «Исходный документ».'
                : "Исходный документ ({$description}) не найден в 1С. Загрузите или создайте его в 1С, затем нажмите «Сохранить и проверить».")],
            CatalogLookup::AMBIGUOUS => [$this->error('base_document', 'Исходному документу подходит несколько записей в 1С. Выберите нужную в блоке «Исходный документ».')],
            default => [],
        };
    }

    private function shortDate(string $date): string
    {
        $parts = explode('-', $date);

        return count($parts) === 3 ? "{$parts[2]}.{$parts[1]}.{$parts[0]}" : '';
    }

    private function party(array $party, string $field, string $label): array
    {
        return match ($party['match']) {
            'missing' => [$this->error($field, "{$label} «{$party['name']}» не найден в 1С. Нажмите «Создать контрагента» или добавьте его в справочник в 1С, затем нажмите «Сохранить и проверить».")],
            PartyMatcher::AMBIGUOUS => [$this->error($field, "{$label} «{$party['name']}»: в 1С найдено несколько подходящих записей (дубли). Выберите нужную в списке под полями стороны.")],
            'matched' => [['level' => 'warning', 'field' => $field, 'message' => "{$label} подобран по неполному совпадению, проверьте."]],
            default => [],
        };
    }

    private function items(array $data, DocumentKind $kind): array
    {
        if (! $kind->hasItems()) {
            return $this->total($data, $kind);
        }
        if ($data['items'] === []) {
            return [$this->error('items', 'В документе не найдено ни одной позиции. Нажмите «Распознать снова» или проверьте, что файл читаемый.')];
        }

        $issues = $kind->isMixed() ? MixedDocumentLines::issues($data['items']) : [];
        foreach ($data['items'] as $index => $item) {
            $number = $index + 1;
            if (($item['warehouse_invalid'] ?? false) === true) {
                $issues[] = $this->error("items.{$index}.warehouse", "Склад позиции {$number} больше недоступен в 1С. Выберите склад заново.");
            }
            if ($item['match'] === 'missing') {
                $issues[] = $this->error("items.{$index}", "Позиция {$number} «{$item['name']}» не найдена в номенклатуре 1С. Нажмите «Создать номенклатуру» или добавьте её в справочник в 1С и повторите проверку.");
            } elseif ($item['match'] === CatalogLookup::AMBIGUOUS) {
                $issues[] = $this->error("items.{$index}", "Позиция {$number} «{$item['name']}»: в номенклатуре 1С найдено несколько подходящих карточек. Выберите нужную в таблице позиций.");
            } elseif ($item['match'] === 'matched') {
                $issues[] = ['level' => 'warning', 'field' => "items.{$index}", 'message' => "Позиция {$number} подобрана по неполному совпадению, проверьте."];
            }

            if ($item['ref_key'] !== null && $this->unitDiffers($item)) {
                $issues[] = ['level' => 'warning', 'field' => "items.{$index}.unit", 'message' => "Позиция {$number}: в УПД единица «{$item['unit']}», в 1С «{$item['unit_name']}». Выберите нужную единицу в таблице или исправьте карточку номенклатуры в 1С."];
            }
        }

        return [...$issues, ...$this->total($data, $kind)];
    }

    private function unitDiffers(array $item): bool
    {
        $document = (string) ($item['unit'] ?? '');
        $base = (string) ($item['unit_name'] ?? '');

        return $document !== '' && $base !== '' && ! NomenclatureDefaults::sameUnit($document, $base);
    }

    private function total(array $data, DocumentKind $kind): array
    {
        if ($kind->key === StockTransfer::TYPE) {
            return [];
        }

        if ($data['total'] <= 0 && ! $kind->isCorrection()) {
            return [$this->error('total', 'Не найдена сумма документа. Впишите её вручную в поле «Сумма».')];
        }
        if (! $kind->comparesTotal() || $data['items'] === []) {
            return [];
        }

        $sum = array_sum(array_column($data['items'], 'amount'));

        return abs($sum - $data['total']) > self::TOLERANCE
            ? [$this->error('total', 'Сумма позиций ('.round($sum, 2).') не равна сумме документа ('.round($data['total'], 2).'). Если цены указаны без НДС, выберите позиции и нажмите «Прибавить НДС»; если позиции верны, а сумма документа распознана неточно, нажмите «Сумма документа = сумме позиций»; либо поправьте цены и количества вручную.')]
            : [];
    }

    private function error(string $field, string $message): array
    {
        return ['level' => 'error', 'field' => $field, 'message' => $message];
    }
}
