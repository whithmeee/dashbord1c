<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentException;
use App\Models\Integration;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

final class BankStatementVisualImport
{
    public function __construct(
        private readonly BankStatementVisualReader $reader,
        private readonly BankStatementVisualTable $visual,
        private readonly BankStatementTable $table,
    ) {}

    public static function supports(mixed $file): bool
    {
        return $file instanceof UploadedFile
            && in_array(strtolower($file->getClientOriginalExtension()), ['pdf', 'jpg', 'jpeg', 'png'], true);
    }

    public function parse(Integration $integration, string $actor, ?UploadedFile $file, array $input): array
    {
        $id = $input['recognition'] ?? (string) Str::uuid();
        $key = $integration->onecCacheKey('bank-recognition:'.$actor.':'.$id);
        if ($file !== null) {
            $data = $this->visual->rows($this->reader->read($file)) + ['filename' => $file->getClientOriginalName()];
            Cache::put($key, Crypt::encrypt($data), now()->addHour());
        } else {
            $payload = Cache::get($key);
            if ($payload === null) {
                throw new DocumentException('Результат распознавания устарел. Загрузите исходную выписку повторно.');
            }
            $data = Crypt::decrypt($payload);
        }

        $layout = $this->table->layout($data['rows'], $input['header'] ?? null);
        $account = $data['account'] ?? BankStatementValues::filenameAccount($data['filename']);
        if (! isset($input['mapping'])) {
            return $layout + ['recognition' => $id, 'account_hint' => $account];
        }

        if ($account !== null) {
            $input['account'] = BankStatementValues::account($account, $input['account'] ?? null);
        }

        return $this->table->parse($data['rows'], $layout, $input, $data['filename']) + ['visual' => true];
    }
}
