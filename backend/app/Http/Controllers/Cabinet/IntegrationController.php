<?php

namespace App\Http\Controllers\Cabinet;

use App\Enums\CabinetSection;
use App\Http\Controllers\Controller;
use App\Http\Resources\IntegrationResource;
use App\Models\Employee;
use App\Models\Integration;
use App\Services\OneCHealthService;
use App\Services\RichStone\RichStonePreset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class IntegrationController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return IntegrationResource::collection($request->user()->ownerCompany()->integrations()->orderBy('id')->get());
    }

    public function options(Request $request, RichStonePreset $preset): JsonResponse
    {
        $account = $request->user();
        $sections = [
            CabinetSection::Integrations, CabinetSection::Finance, CabinetSection::Chat,
            CabinetSection::DataQuality, CabinetSection::Documents, CabinetSection::MonthClose,
            CabinetSection::Receivables,
        ];

        if ($account instanceof Employee) {
            abort_unless(collect($sections)->contains(fn (CabinetSection $section): bool => $account->hasSection($section->value)), 404);
        }

        $canViewFinance = ! ($account instanceof Employee) || $account->hasSection(CabinetSection::Finance->value);
        $options = $account->ownerCompany()->integrations()->orderBy('id')
            ->get(['id', 'company_id', 'name', 'config_name', 'is_active'])
            ->map(fn (Integration $integration): array => [
                'id' => $integration->id,
                'name' => $integration->name,
                'config_name' => $integration->config_name,
                'is_active' => $integration->is_active,
                'status' => $integration->is_active ? 'active' : 'inactive',
            ] + ($canViewFinance && $preset->matches($integration) ? ['analytics_preset' => 'rich-stone'] : []));

        return response()->json($options);
    }

    public function check(Request $request, Integration $integration, OneCHealthService $health): JsonResponse
    {
        abort_unless($integration->company_id === $request->user()->ownerCompany()->id, 404);

        $status = match (true) {
            ! $integration->is_active => 'inactive',
            $health->isReachable($integration) => 'online',
            default => 'offline',
        };

        return response()->json(['id' => $integration->id, 'status' => $status, 'checked_at' => now()]);
    }
}
