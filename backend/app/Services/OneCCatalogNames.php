<?php

namespace App\Services;

use App\Exceptions\OneCException;

class OneCCatalogNames
{
    private const GUID = '/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i';

    /**
     * Adds the names the cached catalog does not know by asking the base for each missing record directly.
     *
     * @param  array<string, string>  $names
     * @param  list<string>  $keys
     * @return array<string, string>
     */
    public function complete(OneCClient $client, string $catalog, array $names, array $keys): array
    {
        foreach (array_unique($keys) as $key) {
            if (isset($names[$key]) || preg_match(self::GUID, $key) !== 1) {
                continue;
            }

            try {
                $row = $client->fetchOne($catalog, ['$filter' => "Ref_Key eq guid'{$key}'", '$select' => 'Ref_Key,Description']);
            } catch (OneCException) {
                continue;
            }

            if ($row !== null) {
                $names[$key] = (string) ($row['Description'] ?? '');
            }
        }

        return $names;
    }
}
