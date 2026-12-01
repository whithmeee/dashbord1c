<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\OneCException;
use App\Exceptions\OneCRejectedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\MonthCloseRequest;
use App\Services\Receivables\ReceivablesRules;
use App\Services\Receivables\ReceivablesService;
use App\Services\Receivables\ReceivablesSpreadsheet;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class ReceivablesController extends Controller
{
    public function __construct(private readonly ReceivablesService $service) {}

    public function summary(MonthCloseRequest $request): JsonResponse
    {
        return $this->respond($request, fn ($integration): array => $this->service->summary(
            $integration,
            $request->string('month')->toString(),
            $request->boolean('refresh'),
        ));
    }

    public function details(MonthCloseRequest $request, string $check): JsonResponse
    {
        abort_unless(isset(ReceivablesRules::CHECKS[$check]), 404);

        return $this->respond($request, fn ($integration): array => $this->service->details(
            $integration,
            $request->string('month')->toString(),
            $check,
        ));
    }

    public function debt(MonthCloseRequest $request): JsonResponse
    {
        $input = $this->debtInput($request);

        return $this->respond($request, fn ($integration): array => $this->service->debt(
            $integration, $request->string('month')->toString(), $input['snapshot_id'], $input['page'] ?? 1,
        ));
    }

    public function debtDocuments(MonthCloseRequest $request, string $counterparty): JsonResponse
    {
        $input = $this->debtInput($request);

        return $this->respond($request, fn ($integration): array => $this->service->debtDocuments(
            $integration, $request->string('month')->toString(), $input['snapshot_id'], $counterparty, $input['page'] ?? 1,
        ));
    }

    private function debtInput(MonthCloseRequest $request): array
    {
        return $request->validate([
            'snapshot_id' => ['required', 'uuid'],
            'page' => ['sometimes', 'integer', 'between:1,10000'],
        ]);
    }

    public function export(MonthCloseRequest $request): Response
    {
        $month = $request->string('month')->toString();

        return $this->respond(
            $request,
            fn ($integration): string => $this->service->export($integration, $month),
            fn (string $workbook): Response => $this->download($workbook, "receivables-aging-{$month}.xlsx"),
        );
    }

    public function exportCheck(MonthCloseRequest $request, string $check): Response
    {
        abort_unless(isset(ReceivablesRules::CHECKS[$check]), 404);
        $month = $request->string('month')->toString();

        return $this->respond(
            $request,
            fn ($integration): string => $this->service->exportCheck($integration, $month, $check),
            fn (string $workbook): Response => $this->download($workbook, "receivables-{$check}-{$month}.xlsx"),
        );
    }

    private function download(string $workbook, string $filename): Response
    {
        return response($workbook, 200, [
            'Content-Type' => ReceivablesSpreadsheet::CONTENT_TYPE,
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    private function respond(MonthCloseRequest $request, callable $action, ?callable $present = null): Response
    {
        $integration = $request->user()->ownerCompany()->integrations()->findOrFail($request->integer('integration_id'));

        if (! $integration->is_active) {
            return response()->json(['message' => 'Выбранная база 1С отключена.', 'code' => 'integration_inactive'], 409);
        }

        try {
            $result = $action($integration);

            return $present === null ? response()->json($result) : $present($result);
        } catch (OneCRejectedException $exception) {
            return response()->json(['message' => $exception->publicMessage(), 'code' => 'onec_rejected'], 422);
        } catch (OneCException $exception) {
            return response()->json(['message' => $exception->publicMessage(), 'code' => 'onec_unavailable'], 502);
        }
    }
}
