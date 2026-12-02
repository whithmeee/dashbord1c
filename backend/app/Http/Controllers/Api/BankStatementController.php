<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\DocumentException;
use App\Exceptions\OneCException;
use App\Http\Controllers\Controller;
use App\Models\Integration;
use App\Services\Documents\BankStatementFile;
use App\Services\Documents\BankStatementImport;
use App\Services\Documents\BankStatementTable;
use App\Services\Documents\BankStatementVisualImport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BankStatementController extends Controller
{
    public function __construct(
        private readonly BankStatementImport $bank,
        private readonly BankStatementFile $files,
        private readonly BankStatementVisualImport $visual,
    ) {}

    public function preview(Request $request): JsonResponse
    {
        $file = $request->file('file');
        $visual = BankStatementVisualImport::supports($file);
        $input = $request->validate([
            'integration_id' => ['required', 'integer'],
            'file' => ['required_without:recognition', 'prohibits:recognition', 'file', 'extensions:csv,txt,xls,xlsx,pdf,jpg,jpeg,png', 'max:'.($visual ? config('services.ocr.max_kilobytes') : 2048)],
            'recognition' => ['nullable', 'uuid'],
            'account' => ['nullable', 'regex:/^\d{20}$/D'],
            'header' => ['nullable', 'integer', 'between:1,20'],
            'mapping' => ['sometimes', 'required', 'array:'.implode(',', BankStatementTable::COLUMNS)],
            'mapping.*' => ['required', 'integer', 'between:0,63'],
            'mode' => ['required_with:mapping', 'in:split,direction,signed'],
            'opening' => ['required_with:mapping', 'string', 'max:32'],
            'closing' => ['required_with:mapping', 'string', 'max:32'],
        ]);
        $integration = $this->integration($request, $input['integration_id']);

        return $this->respond(function () use ($request, $integration, $file, $input, $visual): array {
            $actor = $this->actor($request);
            $statement = $visual || isset($input['recognition'])
                ? $this->visual->parse($integration, $actor, $file, $input)
                : $this->files->parse($file, $input);

            return ($statement['kind'] ?? '') === 'mapping'
                ? $statement
                : $this->bank->preview($integration, $actor, $statement);
        });
    }

    public function write(Request $request, string $preview): JsonResponse
    {
        $input = $request->validate([
            'integration_id' => ['required', 'integer'],
            'row' => ['required', 'integer', 'between:1,250'],
            'party' => ['required', 'uuid'],
            'contract' => ['nullable', 'uuid'],
            'reviewed_visual' => ['sometimes', 'boolean'],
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
