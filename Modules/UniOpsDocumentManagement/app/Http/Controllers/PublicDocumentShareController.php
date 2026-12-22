<?php

namespace Modules\UniOpsDocumentManagement\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Modules\UniOpsDocumentManagement\Exceptions\DocumentNotFoundException;
use Modules\UniOpsDocumentManagement\Exceptions\DocumentSecurityException;
use Modules\UniOpsDocumentManagement\Exceptions\DocumentShareExpiredException;
use Modules\UniOpsDocumentManagement\Services\DocumentService;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PublicDocumentShareController extends Controller
{
    public function __construct(
        protected DocumentService $documentService
    ) {}

    public function show(Request $request, string $token): StreamedResponse|JsonResponse
    {
        $password = $request->get('password') ?? $request->header('X-Document-Password');

        try {
            $version = $this->documentService->accessShared(
                rawToken: $token,
                password: $password,
                ip: $request->ip(),
                userAgent: $request->userAgent()
            );

            $disk = $version->disk;
            $path = $version->storage_path;

            if (! Storage::disk($disk)->exists($path)) {
                return response()->json(['error' => 'Underlying storage file missing.'], 404);
            }

            $safeFilename = str_replace(["\r", "\n", '"', "'"], '', $version->original_filename);

            return Storage::disk($disk)->download($path, $safeFilename, [
                'Content-Type' => $version->mime_type,
                'X-Content-Type-Options' => 'nosniff',
            ]);
        } catch (DocumentNotFoundException $e) {
            return response()->json(['error' => $e->getMessage()], 404);
        } catch (DocumentShareExpiredException $e) {
            return response()->json(['error' => $e->getMessage()], 410);
        } catch (DocumentSecurityException $e) {
            return response()->json(['error' => $e->getMessage()], 403);
        }
    }
}
