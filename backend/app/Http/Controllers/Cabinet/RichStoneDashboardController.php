<?php

namespace App\Http\Controllers\Cabinet;

use App\Services\RichStone\RichStoneDashboard;
use App\Services\RichStone\RichStonePreset;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RichStoneDashboardController
{
    public function __invoke(Request $request, RichStonePreset $preset, RichStoneDashboard $dashboard): JsonResponse
    {
        $request->validate(['integration_id' => ['required', 'integer', 'min:1']]);
        $integration = $request->user()->ownerCompany()->integrations()->findOrFail($request->integer('integration_id'));
        abort_unless($preset->matches($integration), 404);
        abort_unless($integration->is_active, 409, 'Выбранная база 1С отключена.');

        $organizations = $preset->organizations();
        $filters = $request->validate([
            'organization' => ['required_with:month', 'string', Rule::in(array_keys($organizations))],
            'month' => ['required_with:organization', 'date_format:Y-m'],
            'refresh' => ['sometimes', 'boolean'],
        ]);

        if (! isset($filters['organization'])) {
            return response()->json(['organizations' => $organizations ?: (object) []]);
        }

        $month = CarbonImmutable::createFromFormat('!Y-m', $filters['month'], 'UTC');

        return response()->json($dashboard->snapshot(
            $integration,
            $filters['organization'],
            $month,
            $request->boolean('refresh'),
        ));
    }
}
