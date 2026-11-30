<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->updateSections(static fn (array $sections): array => in_array('receivables', $sections, true)
            ? array_values(array_unique([...$sections, 'automation']))
            : $sections);
    }

    public function down(): void
    {
        $this->updateSections(static fn (array $sections): array => array_values(array_diff($sections, ['automation'])));
    }

    private function updateSections(Closure $update): void
    {
        DB::table('employees')->select('id', 'sections')->eachById(function (object $employee) use ($update): void {
            $sections = json_decode($employee->sections, true) ?? [];
            $updated = $update($sections);
            if ($updated !== $sections) {
                DB::table('employees')->where('id', $employee->id)->update(['sections' => json_encode($updated)]);
            }
        });
    }
};
