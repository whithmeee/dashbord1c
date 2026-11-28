<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentException;
use App\Exceptions\OneCException;
use App\Models\DocumentDraft;
use App\Services\Documents\Kinds\DocumentKinds;
use App\Services\Documents\Xml\XmlDocumentReader;
use App\Services\OneCClient;
use App\Services\OneCSchemaIndex;
use Illuminate\Support\Facades\DB;

class DocumentDraftService
{
    public function __construct(
        private readonly DocumentExtractor $extractor,
        private readonly DocumentClassifier $classifier,
        private readonly DocumentNormalizer $normalizer,
        private readonly DocumentResolver $resolver,
        private readonly ContractReference $contractReference,
        private readonly BasisDocumentFinder $basis,
        private readonly DraftValidator $validator,
        private readonly OneCSchemaIndex $schemaIndex,
        private readonly ConfigurationProfiles $profiles,
        private readonly NomenclatureCreator $nomenclature,
        private readonly CounterpartyCreator $counterparties,
        private readonly ContractCreator $contracts,
        private readonly VatAmountCorrector $vat,
        private readonly ItemUnits $units,
        private readonly DocumentWarehouses $warehouses,
        private readonly DocumentCashOrders $cashOrders,
    ) {}

    public function detectProfile(DocumentDraft $draft): string
    {
        return $this->profiles->detect($this->schemaIndex->load(new OneCClient($draft->integration)))->key();
    }

    public function prepare(DocumentDraft $draft, array $raw): array
    {
        $client = new OneCClient($draft->integration);
        $data = $this->classified($client, $raw, $draft);

        return $this->resolve($draft, $client, $data);
    }

    public function update(DocumentDraft $draft, array $data): DocumentDraft
    {
        $this->assertEditable($draft);

        $data['contract'] = (array) ($data['contract'] ?? []) + array_intersect_key(
            $draft->data['contract'] ?? [],
            ['number' => true, 'date' => true],
        );

        return $this->fill($draft, new OneCClient($draft->integration), $this->normalizer->normalize(ReconciliationDraft::update($data, $draft->data ?? [])));
    }

    public function retry(DocumentDraft $draft): DocumentDraft
    {
        $this->assertEditable($draft);

        $client = new OneCClient($draft->integration);

        return $this->fill($draft, $client, $this->classified($client, $this->extractor->extract($draft->source_text, $draft->file_name), $draft));
    }

    public function nomenclatureOptions(DocumentDraft $draft): array
    {
        $this->assertEditable($draft);

        return $this->nomenclature->options(new OneCClient($draft->integration), $draft->data);
    }

    public function createCounterparty(DocumentDraft $draft): DocumentDraft
    {
        $this->assertEditable($draft);
        $client = new OneCClient($draft->integration);
        $this->counterparties->create($client, $draft->data['counterparty']);

        return $this->fill($draft, $client, $draft->data);
    }

    public function createContract(DocumentDraft $draft): DocumentDraft
    {
        $this->assertEditable($draft);
        $client = new OneCClient($draft->integration);
        $data = $draft->data;
        $this->cashOrders->assertCurrentConnection($client, $data);
        $data['contract'] = $this->contractReference->read($draft->source_text, $data['contract'] ?? [], $draft->file_name);
        $this->contracts->create($client, $data, DocumentKinds::find($data['type'], $draft->profile));

        return $this->fill($draft, $client, $data);
    }

    public function createNomenclature(DocumentDraft $draft, array $specs): DocumentDraft
    {
        $this->assertEditable($draft);
        $client = new OneCClient($draft->integration);
        $this->nomenclature->create($client, $draft->data, $specs);

        return $this->fill($draft, $client, $draft->data);
    }

    public function write(DocumentDraft $draft): DocumentDraft
    {
        return DB::transaction(function () use ($draft): DocumentDraft {
            $locked = DocumentDraft::query()->lockForUpdate()->findOrFail($draft->id);
            $this->assertEditable($locked);

            if ($locked->hasErrors()) {
                throw new DocumentException('В документе есть ошибки: исправьте их и повторите проверку.');
            }

            $client = new OneCClient($locked->integration);
            $data = $locked->data;
            $this->cashOrders->assertCurrentConnection($client, $data);
            $schema = $this->schemaIndex->load($client);
            $profile = $this->profiles->byKey($locked->profile);
            $entity = $this->profiles->entity($profile, $data['type'], $schema);

            if ($entity === null) {
                throw new DocumentException('Этот тип документа не поддерживается в конфигурации базы.');
            }

            $created = $client->create($entity, $this->profiles->payload($profile, $client, $data, $schema[$entity], [
                'buyer' => $data['buyer']['ref_key'],
                'counterparty' => $data['counterparty']['ref_key'],
                'contract' => $data['contract']['ref_key'] ?? null,
                'basis' => $data['base_document']['ref_key'] ?? null,
            ]));

            $locked->update([
                'status' => DocumentDraft::STATUS_WRITTEN,
                'onec_ref_key' => $created['Ref_Key'] ?? null,
                'onec_number' => isset($created['Number']) ? (string) $created['Number'] : null,
                'written_at' => now(),
            ]);

            return $locked;
        });
    }

    private function fill(DocumentDraft $draft, OneCClient $client, array $data): DocumentDraft
    {
        $draft->update($this->resolve($draft, $client, $data));

        return $draft;
    }

    private function resolve(DocumentDraft $draft, OneCClient $client, array $data): array
    {
        $data = $this->cashOrders->clearStaleSelections($client, $draft->data ?? [], $data);
        $kind = DocumentKinds::find($data['type'], $draft->profile);
        $data['contract'] = $this->contractReference->read($draft->source_text, $data['contract'] ?? [], $draft->file_name);
        $resolved = $this->resolver->resolve($client, $this->vat->correct($data, $kind));
        $schema = $this->documentSchema($client);
        $profile = $this->profiles->byKey($draft->profile);
        $entity = $this->profiles->entity($profile, $resolved['type'], $schema);
        $resolved = $this->basis->apply($client, $resolved, $kind, $profile, $schema);
        $resolved = $this->units->apply($client, $resolved, $entity, $kind);
        $resolved = $this->cashOrders->apply($client, $this->warehouses->apply($client, $resolved, $entity), $entity);
        $issues = $this->validator->validate($resolved, $kind);
        if ($entity === null && ($draft->profile === 'unf' || $kind->isMixed() || $kind->key === 'reconciliation' || CashOrder::tryFrom($resolved['type']) !== null)) {
            $issues[] = ['level' => 'error', 'field' => 'type', 'message' => 'Этот тип документа недоступен для записи в подключённую конфигурацию 1С.'];
        }

        return ['data' => $resolved, 'issues' => $issues];
    }

    private function classified(OneCClient $client, array $raw, DocumentDraft $draft): array
    {
        $raw = $this->classifier->classify($client, $raw, $draft->source_text, XmlDocumentReader::isXml($draft->file_name));

        return $this->normalizer->normalize($raw) + ['direction_uncertain' => (bool) ($raw['direction_uncertain'] ?? false)];
    }

    private function documentSchema(OneCClient $client): array
    {
        try {
            return $this->schemaIndex->load($client);
        } catch (OneCException) {
            return [];
        }
    }

    private function assertEditable(DocumentDraft $draft): void
    {
        if (! $draft->isProcessed()) {
            throw new DocumentException('Документ ещё не готов к редактированию и записи.');
        }

        if ($draft->isWritten()) {
            throw new DocumentException('Документ уже записан в 1С.');
        }
    }
}
