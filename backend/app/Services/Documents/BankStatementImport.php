<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentException;
use App\Exceptions\OneCException;
use App\Exceptions\OneCRejectedException;
use App\Models\Integration;
use App\Services\OneCClient;
use App\Services\OneCSchemaIndex;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class BankStatementImport
{
    private const TABLE = 'bank_statement_writes';

    public function __construct(
        private readonly BankStatementOneC $onec,
        private readonly ConfigurationProfiles $profiles,
        private readonly OneCSchemaIndex $index,
    ) {}

    public function preview(Integration $integration, string $actor, array $statement): array
    {
        $client = new OneCClient($integration);
        $schema = $this->index->load($client);
        $profile = $this->profiles->detect($schema)->key();
        $account = $this->onec->account($client, $statement['account'], $schema);

        $existing = [];
        foreach (collect($statement['rows'])->groupBy('direction')->map->all() as $direction => $rows) {
            $settings = BankPaymentProfile::settings($profile, $direction, $schema);
            if ($settings === null) {
                continue;
            }

            $dates = array_column($rows, 'date');
            $existing[$direction] = $this->onec->existing($client, $settings, $account['key'], min($dates), max($dates));
        }

        $candidates = array_filter($statement['rows'], fn (array $row): bool => ! $row['blocked'] && $row['inn'] !== $account['organization_inn']);
        $parties = $this->onec->parties($client, array_column($candidates, 'inn'));
        $ledger = DB::table(self::TABLE)->where('integration_id', $integration->id)
            ->whereIn('fingerprint', array_column($statement['rows'], 'fingerprint'))->pluck('status', 'fingerprint')->all();
        $seen = [];
        foreach ($statement['rows'] as $index => &$row) {
            $row['id'] = $index + 1;
            $row['parties'] = $parties[$row['inn']] ?? [];
            $state = $ledger[$row['fingerprint']] ?? null;
            $row['status'] = match (true) {
                $state === 'written', isset($seen[$row['fingerprint']]),
                BankStatementOneC::possibleDuplicate($existing[$row['direction']] ?? [], $row) => 'duplicate',
                in_array($state, ['pending', 'uncertain'], true) => 'uncertain',
                $row['blocked'], $row['inn'] === $account['organization_inn'] => 'manual',
                ! array_key_exists($row['direction'], $existing) => 'unsupported',
                $row['parties'] === [] => 'no_party',
                default => 'ready',
            };
            $seen[$row['fingerprint']] = true;
        }
        unset($row);

        $id = (string) Str::uuid();
        Cache::put($this->cacheKey($integration, $actor, $id), Crypt::encrypt([
            'statement' => $statement, 'account' => $account, 'profile' => $profile,
        ]), now()->addHour());

        return Arr::except($statement, ['rows']) + [
            'id' => $id,
            'organization' => $account['organization_name'],
            'rows' => array_map(fn (array $row): array => Arr::except($row, ['fingerprint', 'blocked', 'counterparty_account']), $statement['rows']),
        ];
    }

    public function write(Integration $integration, string $actor, string $id, array $input): array
    {
        $encrypted = Cache::get($this->cacheKey($integration, $actor, $id));
        if ($encrypted === null) {
            throw new DocumentException('Предпросмотр недоступен. Загрузите выписку повторно.');
        }

        ['statement' => $statement, 'account' => $account, 'profile' => $profile] = Crypt::decrypt($encrypted);
        if (($statement['visual'] ?? false) && empty($input['reviewed_visual'])) {
            throw new DocumentException('Сверьте распознанные операции с исходной выпиской и подтвердите проверку.');
        }

        $row = $statement['rows'][$input['row'] - 1] ?? null;
        if ($row === null || ! $statement['balanced'] || $row['status'] !== 'ready'
            || ! in_array($input['party'], array_column($row['parties'], 'key'), true)) {
            throw new DocumentException('Операция недоступна для записи. Проверьте выписку и выбранного контрагента.');
        }

        $key = ['integration_id' => $integration->id, 'fingerprint' => $row['fingerprint']];
        $state = DB::table(self::TABLE)->where($key)->value('status');
        if ($state === 'written') {
            return ['status' => 'duplicate'];
        }

        $client = new OneCClient($integration);
        $settings = BankPaymentProfile::settings($profile, $row['direction'], $this->index->load($client));
        if ($settings === null) {
            throw new DocumentException('Этот банковский документ не опубликован в 1С.');
        }

        $existing = $this->onec->existing($client, $settings, $account['key'], $row['date'], $row['date']);
        if (BankStatementOneC::possibleDuplicate($existing, $row)) {
            return ['status' => 'duplicate'];
        }
        if ($state !== null) {
            return ['status' => 'uncertain'];
        }

        $contract = $this->onec->contract($client, $account, $row, $input['party'], $input['contract'] ?? null);
        if (empty($contract['ref_key'])) {
            if (! empty($contract['candidates'])) {
                return ['status' => 'contract', 'contracts' => $contract['candidates']];
            }

            throw new DocumentException('В 1С не найден договор для этого контрагента и организации.');
        }

        $payload = BankPaymentProfile::payload($settings, $account, $row, $input['party'], $contract['ref_key']);
        if (DB::table(self::TABLE)->insertOrIgnore($key + ['status' => 'pending']) !== 1) {
            return ['status' => DB::table(self::TABLE)->where($key)->value('status') === 'written' ? 'duplicate' : 'uncertain'];
        }

        try {
            $result = $client->create($settings['entity'], $payload);
            if (! Str::isUuid($result['Ref_Key'] ?? '')) {
                DB::table(self::TABLE)->where($key)->update(['status' => 'uncertain']);

                return ['status' => 'uncertain'];
            }
        } catch (OneCException $error) {
            if ($error instanceof OneCRejectedException && in_array($error->getCode(), [400, 422], true)) {
                DB::table(self::TABLE)->where($key)->delete();

                throw new DocumentException('1С отклонила запись. Проверьте договор и настройки банковской операции.');
            }
            DB::table(self::TABLE)->where($key)->update(['status' => 'uncertain']);

            return ['status' => 'uncertain'];
        }

        DB::table(self::TABLE)->where($key)->update(['status' => 'written']);

        return ['status' => 'written', 'number' => $result['Number'] ?? null];
    }

    private function cacheKey(Integration $integration, string $actor, string $id): string
    {
        return $integration->onecCacheKey('bank-preview:'.$actor.':'.$id);
    }
}
