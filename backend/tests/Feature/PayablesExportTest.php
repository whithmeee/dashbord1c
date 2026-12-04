<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Support\FakeSupplierSettlements as Fake;
use Tests\Support\ReadsPayables;
use Tests\TestCase;

class PayablesExportTest extends TestCase
{
    use ReadsPayables;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->preparePayables();
    }

    public function test_the_workbook_holds_the_whole_selection_beyond_the_first_table_page(): void
    {
        $this->fakeSuppliers(60);

        $list = $this->payables()->assertOk();
        $rows = $this->sheet($this->payables([], '/api/payables/export'));

        $this->assertCount(50, $list->json('items'));
        $this->assertSame(60, $list->json('total'));
        $this->assertCount(60 + 2, $rows);
        $this->assertSame($list->json('summary.due'), number_format((float) end($rows)[3], 2, '.', ''));
    }

    public function test_the_workbook_follows_the_search_and_sort_of_the_table(): void
    {
        $this->fakeSuppliers(12);

        $query = ['search' => 'поставщик 1', 'sort' => 'name', 'direction' => 'asc'];
        $list = $this->payables($query)->assertOk();
        $rows = $this->sheet($this->payables($query, '/api/payables/export'));

        $names = array_column($list->json('items'), 'name');
        $this->assertSame(['Поставщик 1', 'Поставщик 10', 'Поставщик 11', 'Поставщик 12'], $names);
        $this->assertSame($names, array_slice(array_column($rows, 0), 1, 4));
        $this->assertSame($list->json('selection.due'), number_format((float) end($rows)[3], 2, '.', ''));
        $this->assertNotSame($list->json('summary.due'), $list->json('selection.due'));
    }

    public function test_the_table_sorts_by_the_chosen_amount(): void
    {
        $this->fakeSuppliers(5);

        $this->payables(['sort' => 'due', 'direction' => 'asc'])->assertJsonPath('items.0.name', 'Поставщик 1');
        $this->payables(['sort' => 'due', 'direction' => 'desc'])->assertJsonPath('items.0.name', 'Поставщик 5');
        $this->payables(['sort' => 'bogus'])->assertUnprocessable();
    }

    private function sheet($response): array
    {
        $response->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $path = tempnam(sys_get_temp_dir(), 'payables');
        file_put_contents($path, $response->getContent());

        try {
            return IOFactory::load($path)->getActiveSheet()->toArray(null, false, false);
        } finally {
            unlink($path);
        }
    }

    private function fakeSuppliers(int $count): void
    {
        $balances = [];
        $names = [];
        foreach (range(1, $count) as $number) {
            $supplier = sprintf('aaaaaaaa-aaaa-aaaa-aaaa-%012d', $number);
            $balances[] = Fake::balance('Долг', $number * 10, Fake::CONTRACT, Fake::ORGANIZATION, $supplier);
            $names[$supplier] = 'Поставщик '.$number;
        }

        Fake::fake(['balances' => $balances, 'documents' => [], 'suppliers' => $names]);
    }
}
