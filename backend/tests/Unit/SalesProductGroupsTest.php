<?php

namespace Tests\Unit;

use App\Models\Integration;
use App\Services\OneCClient;
use App\Services\SalesProductGroups;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SalesProductGroupsTest extends TestCase
{
    public function test_catalog_lookups_fit_within_the_web_publication_query_limit(): void
    {
        $group = 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb';
        Http::fake(function (Request $request) use ($group) {
            $query = parse_url($request->url(), PHP_URL_QUERY);
            if (strlen($query) > 2048) {
                return Http::response('', 404);
            }
            if (str_contains(urldecode($query), '$select=Ref_Key,Parent_Key')) {
                preg_match_all("/guid'([^']+)'/", urldecode($query), $matches);

                return Http::response(['value' => array_map(fn (string $key): array => ['Ref_Key' => $key, 'Parent_Key' => $group], $matches[1])]);
            }

            return Http::response(['value' => [['Ref_Key' => $group, 'Description' => 'Инструменты']]]);
        });
        $items = array_map(fn (int $index): array => [
            'Номенклатура_Key' => sprintf('aaaaaaaa-aaaa-aaaa-aaaa-%012d', $index), 'Всего' => 10,
        ], range(1, 45));
        $client = new OneCClient(new Integration(['odata_url' => 'https://base.test/odata', 'login' => 'fixture', 'password' => 'fixture']));

        $groups = new SalesProductGroups;
        $report = $groups->compareTotals($client, $groups->productTotals([['Запасы' => $items]]), []);

        $this->assertSame('Инструменты', $report['up'][0]['name'] ?? null);
        $this->assertSame('450.00', $report['up'][0]['change_amount']);
    }
}
