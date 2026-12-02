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
        private readonly StockTransfer $stockTransfer,
        private readonly DocumentDraftWriter $writer,
        private readonly DocumentWriteAttempts $attempts,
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
        $draft->assertEditable();

        $data['contract'] = (array) ($data['contract'] ?? []) + array_intersect_key(
            $draft->data['contract'] ?? [],
            ['number' => true, 'date' => true],
        );

        return $this->fill($draft, new OneCClient($draft->integration), $this->normalizer->normalize(ReconciliationDraft::update($data, $draft->data ?? [])));
    }

    public function retry(DocumentDraft $draft): DocumentDraft
    {
        $draft->assertEditable();

        $client = new OneCClient($draft->integration);

        return $this->fill($draft, $client, $this->classified($client, $this->extractor->extract($draft->source_text, $draft->file_name), $draft));
    }

    public function nomenclatureOptions(DocumentDraft $draft): array
    {
        $draft->assertEditable();

        return $this->nomenclature->options(new OneCClient($draft->integration), $draft->data);
    }

    public function createCounterparty(DocumentDraft $draft): DocumentDraft
    {
        return $this->attempts->run($draft, 'counterparty', function (DocumentDraft $locked, OneCClient $client): array {
            if ($locked->data['type'] === StockTransfer::TYPE) {
                throw new DocumentException('Для перемещения контрагент не нужен.');
            }
            $this->counterparties->create($client, $locked->data['counterparty']);

            return $this->resolve($locked, $client, $locked->data);
        });
    }

    public function createContract(DocumentDraft $draft): DocumentDraft
    {
        return $this->attempts->run($draft, 'contract', function (DocumentDraft $locked, OneCClient $client): array {
            $data = $locked->data;
            if ($data['type'] === StockTransfer::TYPE) {
                throw new DocumentException('Для перемещения договор не нужен.');
            }
            $this->cashOrders->assertCurrentConnection($client, $data);
            $data['contract'] = $this->contractReference->read($locked->source_text, $data['contract'] ?? [], $locked->file_name);
            $this->contracts->create($client, $data, DocumentKinds::find($data['type'], $locked->profile));

            return $this->resolve($locked, $client, $data);
        });
    }

    public function createNomenclature(DocumentDraft $draft, array $specs): DocumentDraft
    {
        return $this->attempts->run($draft, 'nomenclature', function (DocumentDraft $locked, OneCClient $client) use ($specs): array {
            $this->nomenclature->create($client, $locked->data, $specs);

            return $this->resolve($locked, $client, $locked->data);
        });
    }

    public function write(DocumentDraft $draft): DocumentDraft
    {
        return $this->writer->write($draft);
    }

    private function fill(DocumentDraft $draft, OneCClient $client, array $data): DocumentDraft
    {
        $resolved = $this->resolve($draft, $client, $data);

        return DB::transaction(function () use ($draft, $resolved): DocumentDraft {
            $locked = DocumentDraft::query()->lockForUpdate()->findOrFail($draft->id);
            $locked->assertEditable();
            $locked->update($resolved);

            return $locked;
        });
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
        $resolved = $kind->key === StockTransfer::TYPE
            ? $this->stockTransfer->apply($client, $profile->key(), $schema, $resolved, $entity)
            : $this->cashOrders->apply($client, $this->warehouses->apply($client, $resolved, $entity), $entity);
        $issues = $this->validator->validate($resolved, $kind);
        if ($entity === null && ($draft->profile === 'unf' || $kind->isMixed() || in_array($kind->key, ['reconciliation', StockTransfer::TYPE], true) || CashOrder::tryFrom($resolved['type']) !== null)) {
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
}
