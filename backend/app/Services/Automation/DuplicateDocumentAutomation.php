<?php

namespace App\Services\Automation;

use App\Models\AutomationRule;
use App\Models\DocumentDraft;
use App\Services\Documents\DocumentDraftAccess;
use App\Services\Documents\Kinds\DocumentKinds;
use Illuminate\Database\Eloquent\Builder;

class DuplicateDocumentAutomation
{
    public function __construct(private readonly DocumentDraftAccess $access) {}

    public function scan(AutomationRule $rule, bool $preview): array
    {
        $visible = $preview ? $this->access->visibleTo($rule->integration->company)
            ->where('integration_id', $rule->integration_id)->pluck('id')->flip() : null;
        $groups = [];
        $drafts = DocumentDraft::query()->where('integration_id', $rule->integration_id)
            ->where(fn (Builder $query) => $query->whereNull('processing_status')
                ->orWhere('processing_status', DocumentDraft::PROCESSING_COMPLETED))
            ->select(['id', 'file_name', 'status', 'data'])->lazyById();

        foreach ($drafts as $draft) {
            $data = $draft->data ?? [];
            $key = $this->fingerprint($data);
            if ($key === null) {
                continue;
            }

            $groups[$key]['data'] ??= [
                'type' => $data['type'],
                'number' => $data['number'],
                'date' => $data['date'],
                'total' => $data['total'],
                'name' => $data['counterparty']['name'] ?? '',
            ];
            $groups[$key]['documents'][$draft->id] = [
                'label' => $draft->file_name.($draft->isWritten() ? ' · записан в 1С' : ' · черновик'),
                'url' => $visible === null || $visible->has($draft->id)
                    ? '/?section=documents&integration_id='.$rule->integration_id.'&document_id='.$draft->id
                    : null,
            ];
        }

        $matches = [];
        foreach ($groups as $key => $group) {
            if (count($group['documents']) < 2) {
                continue;
            }

            $data = $group['data'];
            $title = DocumentKinds::find($data['type'])->label.' № '.$data['number'];
            $matches[] = [
                'counterparty_key' => $key,
                'counterparty' => mb_substr($title, 0, 255),
                'details' => implode(' · ', array_filter([
                    $data['name'],
                    $data['date'],
                    'Сумма '.number_format((float) $data['total'], 2, ',', ' '),
                    'Совпавших загрузок: '.count($group['documents']),
                ])),
                'age' => 0,
                'amount' => 0,
                'open_url' => null,
                ...($preview ? [] : ['document_ids' => array_keys($group['documents'])]),
                'related_links' => array_values($group['documents']),
            ];
        }

        return ['complete' => true, 'matches' => $matches];
    }

    private function fingerprint(array $data): ?string
    {
        $type = (string) ($data['type'] ?? '');
        $number = mb_strtoupper(trim((string) ($data['number'] ?? '')));
        $date = (string) ($data['date'] ?? '');
        $total = $data['total'] ?? null;
        $counterparty = $this->partyKey($data['counterparty'] ?? []);

        if (! DocumentKinds::has($type) || $number === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)
            || ! is_numeric($total) || ! is_finite((float) $total) || $counterparty === '') {
            return null;
        }

        return hash('sha256', json_encode([
            $type, $number, $date, number_format((float) $total, 4, '.', ''),
            $counterparty, $this->partyKey($data['buyer'] ?? []),
        ], JSON_THROW_ON_ERROR));
    }

    private function partyKey(mixed $party): string
    {
        if (! is_array($party)) {
            return '';
        }

        $inn = (string) ($party['inn'] ?? '');
        if (preg_match('/^(?:\d{10}|\d{12})$/D', $inn) && trim($inn, '0') !== '') {
            return $inn.':'.($party['kpp'] ?? '');
        }

        $reference = (string) ($party['ref_key'] ?? '');
        if ($reference === '00000000-0000-0000-0000-000000000000') {
            return '';
        }

        return strtolower($reference);
    }
}
