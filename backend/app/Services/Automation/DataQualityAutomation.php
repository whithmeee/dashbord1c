<?php

namespace App\Services\Automation;

use App\Models\AutomationRule;
use App\Models\Integration;
use App\Services\DataQualityInspector;
use App\Services\DataQualityIssue;
use App\Services\OneCDocumentLink;

class DataQualityAutomation
{
    public function __construct(
        private readonly DataQualityInspector $inspector,
        private readonly OneCDocumentLink $links,
    ) {}

    public function scanInvalidInn(AutomationRule $rule): array
    {
        $integration = $rule->integration;
        $issues = $this->inspector->invalidInnIssues($integration);

        return [
            'complete' => true,
            'matches' => array_map(fn (DataQualityIssue $issue): array => [
                'counterparty_key' => $issue->objectId,
                'counterparty' => $issue->title,
                'details' => $issue->message,
                'amount' => 0,
                'age' => 0,
                'open_url' => $this->links->counterparty($integration, $issue->objectId),
            ], $issues),
        ];
    }

    public function scanDuplicates(AutomationRule $rule): array
    {
        $integration = $rule->integration;
        $groups = $this->inspector->duplicateInnGroups($integration);

        return [
            'complete' => true,
            'matches' => array_map(fn (array $group): array => $this->duplicateTask($integration, $group), $groups),
        ];
    }

    private function duplicateTask(Integration $integration, array $group): array
    {
        $inn = $group['inn'];
        $kpp = $group['kpp'];
        $links = [];
        foreach ($group['cards'] as $card) {
            $links[] = [
                'label' => trim((string) ($card['Description'] ?? '')) ?: 'Контрагент без наименования',
                'url' => $this->links->counterparty($integration, (string) $card['Ref_Key']),
            ];
        }

        return [
            'counterparty_key' => hash('sha256', $inn."\0".$kpp),
            'counterparty' => 'Дубли контрагентов · ИНН '.$inn,
            'details' => ($kpp === '' ? 'КПП не указан' : 'КПП '.$kpp).' · Карточек '.count($links),
            'related_links' => $links,
            'amount' => 0,
            'age' => 0,
            'open_url' => null,
        ];
    }
}
