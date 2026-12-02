<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\DocumentException;
use App\Exceptions\OneCException;
use App\Exceptions\OneCRejectedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CreateNomenclatureRequest;
use App\Http\Requests\StoreDocumentDraftRequest;
use App\Http\Requests\UpdateDocumentDraftRequest;
use App\Http\Resources\DocumentDraftResource;
use App\Models\DocumentDraft;
use App\Models\Integration;
use App\Services\Documents\DocumentDraftAccess;
use App\Services\Documents\DocumentDraftService;
use App\Services\Documents\DocumentUploads;
use App\Services\Documents\DocumentWriteReview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class DocumentDraftController extends Controller
{
    public function __construct(
        private readonly DocumentDraftService $drafts,
        private readonly DocumentUploads $uploads,
        private readonly DocumentDraftAccess $access,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = $this->access->visibleTo($request->user())->with('writeAttempt')->latest('id');

        if ($request->filled('integration_id')) {
            $query->where('integration_id', $request->integer('integration_id'));
        }

        return DocumentDraftResource::collection($query->get());
    }

    public function store(StoreDocumentDraftRequest $request): DocumentDraftResource|JsonResponse
    {
        $integration = Integration::findOrFail($request->integer('integration_id'));

        return $this->respond(
            fn (): DocumentDraft => $this->uploads->receive($request->user(), $integration, $request->file('file')),
            202,
        );
    }

    public function show(DocumentDraft $document): DocumentDraftResource
    {
        Gate::authorize('view', $document);

        return new DocumentDraftResource($document);
    }

    public function update(UpdateDocumentDraftRequest $request, DocumentDraft $document): DocumentDraftResource|JsonResponse
    {
        Gate::authorize('view', $document);

        return $this->respond(fn (): DocumentDraft => $this->drafts->update($document, $request->validated('data')));
    }

    public function retry(DocumentDraft $document): DocumentDraftResource|JsonResponse
    {
        Gate::authorize('view', $document);

        if (! $document->isProcessed()) {
            return $this->respond(fn (): DocumentDraft => $this->uploads->retry($document), 202);
        }

        return $this->respond(fn (): DocumentDraft => $this->drafts->retry($document));
    }

    public function write(DocumentDraft $document): DocumentDraftResource|JsonResponse
    {
        Gate::authorize('view', $document);

        return $this->respond(fn (): DocumentDraft => $this->drafts->write($document));
    }

    public function reconcileWrite(Request $request, DocumentDraft $document, DocumentWriteReview $review): DocumentDraftResource|JsonResponse
    {
        Gate::authorize('reconcile', $document);
        $input = $request->validate([
            'attempt_id' => ['required', 'integer', 'min:1'],
            'outcome' => ['required', 'in:found,absent,catalog_checked'],
            'record_link' => ['required_if:outcome,found', 'nullable', 'string', 'max:2048'],
        ]);

        $account = $request->user();

        return $this->respond(fn (): DocumentDraft => $review->resolve(
            $document, (int) $input['attempt_id'], $input['outcome'], $input['record_link'] ?? null,
            $account->id, $account->getMorphClass(),
        ));
    }

    public function nomenclatureOptions(DocumentDraft $document): JsonResponse
    {
        Gate::authorize('view', $document);

        try {
            return response()->json($this->drafts->nomenclatureOptions($document));
        } catch (DocumentException|OneCRejectedException $exception) {
            return response()->json(['message' => $exception instanceof OneCException ? $exception->publicMessage() : $exception->getMessage()], 422);
        }
    }

    public function createNomenclature(CreateNomenclatureRequest $request, DocumentDraft $document): DocumentDraftResource|JsonResponse
    {
        Gate::authorize('view', $document);

        return $this->respond(fn (): DocumentDraft => $this->drafts->createNomenclature($document, $request->validated('items')));
    }

    public function createCounterparty(DocumentDraft $document): DocumentDraftResource|JsonResponse
    {
        Gate::authorize('view', $document);

        return $this->respond(fn (): DocumentDraft => $this->drafts->createCounterparty($document));
    }

    public function createContract(DocumentDraft $document): DocumentDraftResource|JsonResponse
    {
        Gate::authorize('view', $document);

        return $this->respond(fn (): DocumentDraft => $this->drafts->createContract($document));
    }

    public function destroy(DocumentDraft $document): Response|JsonResponse
    {
        Gate::authorize('delete', $document);

        try {
            $this->uploads->delete($document);
        } catch (DocumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->noContent();
    }

    private function respond(callable $action, int $status = 200): DocumentDraftResource|JsonResponse
    {
        try {
            return (new DocumentDraftResource($action()))->response()->setStatusCode($status);
        } catch (DocumentException|OneCRejectedException $exception) {
            return response()->json(['message' => $exception instanceof OneCException ? $exception->publicMessage() : $exception->getMessage()], 422);
        }
    }
}
