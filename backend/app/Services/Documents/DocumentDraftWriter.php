<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentException;
use App\Exceptions\OneCException;
use App\Models\DocumentDraft;
use App\Services\OneCClient;
use App\Services\OneCSchemaIndex;
use Illuminate\Support\Facades\DB;

class DocumentDraftWriter
{
    public function __construct(
        private readonly OneCSchemaIndex $schemaIndex,
        private readonly ConfigurationProfiles $profiles,
        private readonly DocumentCashOrders $cashOrders,
        private readonly StockTransfer $stockTransfer,
    ) {}

    public function write(DocumentDraft $draft): DocumentDraft
    {
        $result = DB::transaction(function () use ($draft): DocumentDraft|DocumentException|OneCException {
            $locked = DocumentDraft::query()->lockForUpdate()->findOrFail($draft->id);
            $locked->assertEditable();

            if ($locked->hasErrors()) {
                throw new DocumentException('В документе есть ошибки: исправьте их и повторите проверку.');
            }

            try {
                $created = $this->createInOneC($locked);
            } catch (DocumentException|OneCException $exception) {
                $locked->update(['write_failed_at' => now()]);

                return $exception;
            }

            $locked->update([
                'status' => DocumentDraft::STATUS_WRITTEN,
                'onec_ref_key' => $created['Ref_Key'] ?? null,
                'onec_number' => isset($created['Number']) ? (string) $created['Number'] : null,
                'written_at' => now(),
                'write_failed_at' => null,
            ]);

            return $locked;
        });

        if ($result instanceof DocumentDraft) {
            return $result;
        }

        throw $result;
    }

    private function createInOneC(DocumentDraft $draft): array
    {
        $client = new OneCClient($draft->integration);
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
