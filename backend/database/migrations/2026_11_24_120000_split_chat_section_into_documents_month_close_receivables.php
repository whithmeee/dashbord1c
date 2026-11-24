<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const SPLIT = ['documents', 'month_close', 'receivables'];

    public function up(): void
    {
        DB::table('employees')->select(['id', 'sections'])->orderBy('id')->each(function (object $employee) {
            $sections = json_decode($employee->sections, true) ?? [];

            if (! in_array('chat', $sections, true)) {
                return;
            }

            $this->store($employee->id, array_values(array_unique([...$sections, ...self::SPLIT])));
        });
    }

    public function down(): void
    {
        DB::table('employees')->select(['id', 'sections'])->orderBy('id')->each(function (object $employee) {
            $sections = json_decode($employee->sections, true) ?? [];

            $this->store($employee->id, array_values(array_diff($sections, self::SPLIT)));
        });
    }

    /**
     * @param  list<string>  $sections
     */
    private function store(int $id, array $sections): void
    {
        DB::table('employees')->where('id', $id)->update(['sections' => json_encode($sections)]);
    }
};
