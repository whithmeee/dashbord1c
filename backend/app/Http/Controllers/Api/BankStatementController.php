<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\DocumentException;
use App\Exceptions\OneCException;
use App\Http\Controllers\Controller;
use App\Models\Integration;
use App\Services\Documents\BankStatementImport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BankStatementController extends Controller
{
    public function __construct(private readonly BankStatementImport $bank) {}

    public function preview(Request $request): JsonResponse
    {
        $input = $request->validate([
            'integration_id' => ['required', 'integer'],
            'file' => ['required', 'file', 'extensions:csv', 'max:2048'],
            'account' => ['nullable', 'regex:/^\d{20}$/D'],
        ]);
        $integration = $this->integration($request, $input['integration_id']);
        $file = $request->file('file');

        return $this->respond(fn (): array => $this->bank->preview(
            $integration, $this->actor($request), $file->get(), $file->getClientOriginalName(), $input['account'] ?? null,
        ));
    }

    public function write(Request $request, string $preview): JsonResponse
    {
        $input = $request->validate([
            'integration_id' => ['required', 'integer'],
            'row' => ['required', 'integer', 'between:1,250'],
            'party' => ['required', 'uuid'],
            'contract' => ['nullable', 'uuid'],
        ]);
        $integration = $this->integration($request, $input['integration_id']);

        return $this->respond(fn (): array => $this->bank->write($integration, $this->actor($request), $preview, $input));
    }

    private function integration(Request $request, int $id): Integration
    {
        return $request->user()->ownerCompany()->integrations()->where('is_active', true)->findOrFail($id);
    }

    private function actor(Request $request): string
    {
        $account = $request->user();

        return $account->getMorphClass().':'.$account->id;
    }

    private function respond(callable $action): JsonResponse
    {
        try {
            return response()->json($action());
        } catch (DocumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        } catch (OneCException) {
            return response()->json(['message' => OneCException::CONNECTION_MESSAGE], 502);
        }
    }
}
