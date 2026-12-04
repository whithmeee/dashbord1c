<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\RespondsFromOneC;
use App\Http\Controllers\Controller;
use App\Http\Requests\PayablesRequest;
use App\Services\Payables\PayablesService;
use App\Services\Payables\PayablesSpreadsheet;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class PayablesController extends Controller
{
    use RespondsFromOneC;

    public function __construct(private readonly PayablesService $service) {}

    public function index(PayablesRequest $request): Response
    {
        return $this->respond($request, fn ($integration): array => $this->service->list($integration, $request->validated()));
    }

    public function supplier(PayablesRequest $request, string $supplier): Response
    {
        return $this->respond($request, function ($integration) use ($request, $supplier): array {
            $detail = $this->service->supplier($integration, $request->validated(), $supplier);
            abort_if($detail === null, 404);

            return $detail;
        });
    }

    public function export(PayablesRequest $request): Response
    {
        $date = $request->validated('date');

        return $this->respond(
            $request,
            fn ($integration): string => $this->service->export($integration, $request->validated()),
            fn (string $workbook): JsonResponse|Response => response($workbook, 200, [
                'Content-Type' => PayablesSpreadsheet::CONTENT_TYPE,
                'Content-Disposition' => 'attachment; filename="payables-'.$date.'.xlsx"',
            ]),
        );
    }
}
