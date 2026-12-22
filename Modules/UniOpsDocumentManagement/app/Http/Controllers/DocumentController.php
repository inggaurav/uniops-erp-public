<?php

namespace Modules\UniOpsDocumentManagement\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Modules\UniOpsDocumentManagement\Enums\DocumentVisibility;
use Modules\UniOpsDocumentManagement\Exceptions\DocumentSecurityException;
use Modules\UniOpsDocumentManagement\Exceptions\DocumentValidationException;
use Modules\UniOpsDocumentManagement\Models\DocsDocument;
use Modules\UniOpsDocumentManagement\Models\DocsDocumentVersion;
use Modules\UniOpsDocumentManagement\Services\DocumentService;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    public function __construct(
        protected DocumentService $documentService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $orgId = $this->getTenantOrganizationId($user);

        $query = DocsDocument::with(['currentVersion', 'folder'])
            ->where('organization_id', $orgId);

        if ($request->has('workspace_id') && $request->get('workspace_id') !== null) {
            $query->where('workspace_id', $request->get('workspace_id'));
        }

        if ($request->has('folder_id')) {
            $query->where('folder_id', $request->get('folder_id'));
        }

        if ($request->has('document_type')) {
            $query->where('document_type', $request->get('document_type'));
        }

        if ($request->has('category')) {
            $query->where('category', $request->get('category'));
        }

        if ($request->has('search')) {
            $term = $request->get('search');
            $query->where(function ($q) use ($term) {
                $q->where('title', 'like', "%{$term}%")
                    ->orWhere('description', 'like', "%{$term}%");
            });
        }

        $documents = $query->orderByDesc('created_at')->paginate((int) $request->get('per_page', 20));

        return response()->json($documents);
    }

    public function upload(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'file' => 'required|file',
            'title' => 'required|string|max:255',
            'document_type' => 'required|string|max:100',
            'category' => 'nullable|string|max:100',
            'description' => 'nullable|string',
            'visibility' => 'nullable|string|in:private,internal,public',
            'folder_id' => 'nullable|integer',
            'owner_type' => 'nullable|string|max:100',
            'owner_id' => 'nullable|integer',
            'expires_at' => 'nullable|date',
            'metadata' => 'nullable|array',
        ]);

        $user = $request->user();
        $orgId = $this->getTenantOrganizationId($user);
        $workspaceId = $this->getTenantWorkspaceId($user);

        try {
            $visibility = DocumentVisibility::from($validated['visibility'] ?? 'private');

            $document = $this->documentService->upload(
                file: $request->file('file'),
                title: $validated['title'],
                documentType: $validated['document_type'],
                category: $validated['category'] ?? null,
                description: $validated['description'] ?? null,
                visibility: $visibility,
                folderId: $validated['folder_id'] ?? null,
                ownerType: $validated['owner_type'] ?? ($user ? get_class($user) : null),
                ownerId: $validated['owner_id'] ?? $user?->id,
                expiresAt: isset($validated['expires_at']) ? new \DateTime($validated['expires_at']) : null,
                metadata: $validated['metadata'] ?? [],
                organizationId: $orgId,
                workspaceId: $workspaceId,
                uploadedBy: $user?->id
            );

            return response()->json([
                'message' => 'Document uploaded successfully.',
                'document' => $document,
            ], 201);
        } catch (DocumentValidationException|DocumentSecurityException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function uploadVersion(Request $request, string $uuid): JsonResponse
    {
        $request->validate([
            'file' => 'required|file',
            'metadata' => 'nullable|array',
        ]);

        $user = $request->user();
        $orgId = $this->getTenantOrganizationId($user);

        $document = DocsDocument::where('uuid', $uuid)
            ->where('organization_id', $orgId)
            ->first();

        if (! $document) {
            return response()->json(['error' => 'Document not found or access denied.'], 404);
        }

        try {
            $version = $this->documentService->uploadVersion(
                document: $document,
                file: $request->file('file'),
                metadata: $request->get('metadata', []),
                uploadedBy: $user?->id
            );

            return response()->json([
                'message' => 'New document version uploaded successfully.',
                'version' => $version,
            ], 201);
        } catch (DocumentValidationException|DocumentSecurityException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function download(Request $request, string $uuid, ?int $versionNumber = null): StreamedResponse|JsonResponse
    {
        $user = $request->user();
        $orgId = $this->getTenantOrganizationId($user);

        $document = DocsDocument::where('uuid', $uuid)
            ->where('organization_id', $orgId)
            ->first();

        if (! $document) {
            return response()->json(['error' => 'Document not found.'], 404);
        }

        $version = $versionNumber !== null
            ? $document->versions()->where('version_number', $versionNumber)->first()
            : $document->currentVersion;

        if (! $version) {
            return response()->json(['error' => 'Document version not found.'], 404);
        }

        if (! $this->documentService->canDownload($version)) {
            return response()->json(['error' => 'Download restricted by malware scanning policy.'], 403);
        }

        $disk = $version->disk;
        $path = $version->storage_path;

        if (! Storage::disk($disk)->exists($path)) {
            return response()->json(['error' => 'Underlying storage binary not found.'], 404);
        }

        $this->documentService->recordAudit(
            document: $document,
            action: 'download',
            versionId: $version->id,
            userId: $user?->id,
            payload: ['version_number' => $version->version_number]
        );

        $safeFilename = str_replace(["\r", "\n", '"', "'"], '', $version->original_filename);

        return Storage::disk($disk)->download($path, $safeFilename, [
            'Content-Type' => $version->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function verify(Request $request, string $versionUuid): JsonResponse
    {
        $validated = $request->validate([
            'note' => 'nullable|string',
        ]);

        $user = $request->user();
        $orgId = $this->getTenantOrganizationId($user);

        $version = DocsDocumentVersion::where('uuid', $versionUuid)
            ->whereHas('document', fn ($q) => $q->where('organization_id', $orgId))
            ->first();

        if (! $version) {
            return response()->json(['error' => 'Document version not found or access denied.'], 404);
        }

        $this->documentService->verifyVersion(
            version: $version,
            verifiedBy: $user->id,
            note: $validated['note'] ?? null
        );

        return response()->json([
            'message' => 'Document version verified successfully.',
            'version' => $version->fresh(),
        ]);
    }

    public function reject(Request $request, string $versionUuid): JsonResponse
    {
        $validated = $request->validate([
            'reason' => 'required|string',
        ]);

        $user = $request->user();
        $orgId = $this->getTenantOrganizationId($user);

        $version = DocsDocumentVersion::where('uuid', $versionUuid)
            ->whereHas('document', fn ($q) => $q->where('organization_id', $orgId))
            ->first();

        if (! $version) {
            return response()->json(['error' => 'Document version not found or access denied.'], 404);
        }

        $this->documentService->rejectVersion(
            version: $version,
            rejectedBy: $user->id,
            reason: $validated['reason']
        );

        return response()->json([
            'message' => 'Document version rejected.',
            'version' => $version->fresh(),
        ]);
    }

    public function share(Request $request, string $uuid): JsonResponse
    {
        $validated = $request->validate([
            'version_id' => 'nullable|integer|exists:docs_document_versions,id',
            'password' => 'nullable|string|min:4',
            'allow_download' => 'nullable|boolean',
            'max_downloads' => 'nullable|integer|min:1',
            'expires_at' => 'nullable|date',
        ]);

        $user = $request->user();
        $orgId = $this->getTenantOrganizationId($user);

        $document = DocsDocument::where('uuid', $uuid)
            ->where('organization_id', $orgId)
            ->first();

        if (! $document) {
            return response()->json(['error' => 'Document not found or access denied.'], 404);
        }

        $expiresAt = isset($validated['expires_at']) ? new \DateTime($validated['expires_at']) : null;

        $shareData = $this->documentService->createShare(
            document: $document,
            versionId: $validated['version_id'] ?? null,
            password: $validated['password'] ?? null,
            allowDownload: (bool) ($validated['allow_download'] ?? true),
            maxDownloads: $validated['max_downloads'] ?? null,
            expiresAt: $expiresAt,
            createdBy: $user?->id
        );

        return response()->json([
            'message' => 'Shareable link created.',
            'share_uuid' => $shareData['share']->uuid,
            'token' => $shareData['token'],
            'url' => url("/api/v1/documents/shared/{$shareData['token']}"),
        ]);
    }

    public function locker(Request $request, string $lockerType): JsonResponse
    {
        $user = $request->user();
        $holderType = get_class($user);
        $holderId = $user->id;
        $orgId = $this->getTenantOrganizationId($user);

        $items = $this->documentService->getLocker($lockerType, $holderType, $holderId, $orgId);

        return response()->json([
            'locker_type' => $lockerType,
            'items' => $items,
        ]);
    }

    protected function getTenantOrganizationId($user): int
    {
        if (! $user) {
            return 0;
        }

        if (isset($user->current_organization_id)) {
            return (int) $user->current_organization_id;
        }

        return (int) ($user->organizations()->first()?->id ?? 0);
    }

    protected function getTenantWorkspaceId($user): ?int
    {
        if (! $user) {
            return null;
        }

        if (isset($user->current_workspace_id)) {
            return (int) $user->current_workspace_id;
        }

        return $user->workspaces()->first()?->id;
    }
}
