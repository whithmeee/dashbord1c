<?php

namespace App\Services;

use UnexpectedValueException;

readonly class DataQualityIssue
{
    public function __construct(
        public string $id,
        public string $rule,
        public string $severity,
        public string $category,
        public string $entity,
        public string $objectId,
        public string $title,
        public string $message,
        public ?string $legalType,
        public array $fields = [],
    ) {}

    public static function fromArray(array $value): self
    {
        if (! array_key_exists('legal_type', $value)) {
            throw new UnexpectedValueException('Missing counterparty legal type.');
        }

        return new self(
            (string) $value['id'],
            (string) $value['rule'],
            (string) $value['severity'],
            (string) $value['category'],
            (string) $value['entity'],
            (string) $value['object_id'],
            (string) $value['title'],
            (string) $value['message'],
            $value['legal_type'],
            match (true) {
                is_array($value['fields'] ?? null) => $value['fields'],
                is_object($value['fields'] ?? null) => get_object_vars($value['fields']),
                default => [],
            },
        );
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'rule' => $this->rule,
            'severity' => $this->severity,
            'category' => $this->category,
            'entity' => $this->entity,
            'object_id' => $this->objectId,
            'title' => $this->title,
            'message' => $this->message,
            'legal_type' => $this->legalType,
            'fields' => (object) $this->fields,
        ];
    }
}
