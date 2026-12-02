<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentException;
use App\Models\DocumentDraft;
use App\Models\DocumentWriteAttempt;
use App\Services\OneCClient;
use App\Services\OneCSchemaIndex;

class DocumentDraftWriter
{
    public function __construct(
        private readonly OneCSchemaIndex $schemaIndex,
        private readonly ConfigurationProfiles $profiles,
        private readonly DocumentCashOrders $cashOrders,
        private readonly StockTransfer $stockTransfer,
        private readonly DocumentWriteAttempts $attempts,
    ) {}

    public function write(DocumentDraft $draft): DocumentDraft
    {
        return $this->attempts->run($draft, DocumentWriteAttempt::DOCUMENT, fn (DocumentDraft $locked, OneCClient $client): array =>
            $locked->attributesForWrittenDocument($this->createInOneC($locked, $client)));
    }

    private function createInOneC(DocumentDraft $draft, OneCClient $client): array
    {
        $data = $draft->data;
        $this->cashOrders->assertCurrentConnection($client, $data);
        $schema = $this->schemaIndex->load($client);
        $profile = $this->profiles->byKey($draft->profile);
        $entity = $this->profiles->entity($profile, $data['type'], $schema);
        if ($entity === null) {
            throw new DocumentException('Этот тип документа не поддерживается в конфигурации базы.');
        }

        if ($data['type'] === StockTransfer::TYPE) {
            $data = $this->stockTransfer->apply($client, $profile->key(), $schema, $data, $entity);
            return $client->create($entity, StockTransfer::payload($profile->key(), $data, $schema));
        }

        return $client->create($entity, $this->profiles->payload($profile, $client, $data, $schema[$entity], [
            'buyer' => $data['buyer']['ref_key'],
            'counterparty' => $data['counterparty']['ref_key'],
            'contract' => $data['contract']['ref_key'] ?? null,
            'basis' => $data['base_document']['ref_key'] ?? null,
        ]));
    }
}
