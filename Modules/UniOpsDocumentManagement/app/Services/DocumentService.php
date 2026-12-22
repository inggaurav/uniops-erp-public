<?php

namespace Modules\UniOpsDocumentManagement\Services;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\UniOpsDocumentManagement\Contracts\DocumentScannerInterface;
use Modules\UniOpsDocumentManagement\Enums\DocumentStatus;
use Modules\UniOpsDocumentManagement\Enums\DocumentVisibility;
use Modules\UniOpsDocumentManagement\Enums\ScanStatus;
use Modules\UniOpsDocumentManagement\Enums\VerificationStatus;
use Modules\UniOpsDocumentManagement\Events\DocumentExpiring;
use Modules\UniOpsDocumentManagement\Events\DocumentRejected;
use Modules\UniOpsDocumentManagement\Events\DocumentShared;
use Modules\UniOpsDocumentManagement\Events\DocumentUploaded;
use Modules\UniOpsDocumentManagement\Events\DocumentVerified;
use Modules\UniOpsDocumentManagement\Exceptions\DocumentNotFoundException;
use Modules\UniOpsDocumentManagement\Exceptions\DocumentSecurityException;
use Modules\UniOpsDocumentManagement\Exceptions\DocumentShareExpiredException;
use Modules\UniOpsDocumentManagement\Exceptions\DocumentValidationException;
use Modules\UniOpsDocumentManagement\Models\DocsAuditTrail;
use Modules\UniOpsDocumentManagement\Models\DocsDocument;
use Modules\UniOpsDocumentManagement\Models\DocsDocumentVersion;
use Modules\UniOpsDocumentManagement\Models\DocsFolder;
use Modules\UniOpsDocumentManagement\Models\DocsLockerItem;
use Modules\UniOpsDocumentManagement\Models\DocsShare;
use Throwable;

class DocumentService
{
    /**
     * Whitelist of permitted polymorphic owner types.
     *
     * @var array<string>
     */
    protected const ALLOWED_OWNER_TYPES = [
        'user',
        'student',
        'employee',
        'applicant',
        'institution',
        'App\\Models\\User',
    ];

    public function __construct(
        protected DocumentTypeRegistry $typeRegistry,
        protected DocumentScannerInterface $scanner
    ) {}

    /**
     * Upload a new document and its initial version.
     *
     * @throws DocumentValidationException|DocumentSecurityException
     */
    public function upload(
        UploadedFile $file,
        string $title,
        string $documentType,
        ?string $category = null,
        ?string $description = null,
        DocumentVisibility $visibility = DocumentVisibility::PRIVATE,
        ?int $folderId = null,
        ?string $ownerType = null,
        ?int $ownerId = null,
        ?DateTimeInterface $expiresAt = null,
        ?DateTimeInterface $retentionUntil = null,
        array $metadata = [],
        ?int $organizationId = null,
        ?int $workspaceId = null,
        ?int $uploadedBy = null,
        string $disk = 'local'
    ): DocsDocument {
        // 1. Validate polymorphic owner type if provided
        if ($ownerType !== null && ! $this->isAllowedOwnerType($ownerType)) {
            throw new DocumentSecurityException("Unsupported or restricted owner type [{$ownerType}].");
        }

        // 2. Validate folder tenant isolation if folderId provided
        if ($folderId !== null) {
            $folder = DocsFolder::find($folderId);
            if (! $folder || ($organizationId !== null && (int) $folder->organization_id !== (int) $organizationId)) {
                throw new DocumentValidationException('Folder does not exist or does not belong to the target organization.');
            }
        }

        // 3. Validate file against DocumentTypeRegistry
        $this->typeRegistry->validateUpload($documentType, $file, $metadata);

        // 4. Sanitize and validate filename and extension
        $rawFilename = $file->getClientOriginalName();
        $this->validateFilenameSecurity($rawFilename);

        $extension = strtolower($file->getClientOriginalExtension() ?: pathinfo($rawFilename, PATHINFO_EXTENSION));
        $this->assertSafeExtension($extension);

        $sha256 = hash_file('sha256', $file->getRealPath());
        $sizeBytes = $file->getSize();
        $mimeType = $file->getMimeType() ?: 'application/octet-stream';
        $originalFilename = $this->sanitizeFilename($rawFilename);

        // 5. Generate secure random storage path
        $uuid = (string) Str::uuid();
        $storageDir = "documents/{$organizationId}/{$uuid}";
        $storageFilename = 'v1_'.Str::random(24).".{$extension}";
        $storagePath = "{$storageDir}/{$storageFilename}";

        // Store file privately
        $written = Storage::disk($disk)->putFileAs($storageDir, $file, $storageFilename);
        if (! $written) {
            throw new DocumentSecurityException('Failed to write document binary to private storage.');
        }

        try {
            // 6. Antivirus / Malware scanning
            $scanResult = $this->scanner->scan($disk, $storagePath);
            $this->evaluateScanResult($scanResult, $disk, $storagePath, $originalFilename);

            // Auto-calculate retention from type if not explicitly provided
            if ($retentionUntil === null) {
                $reg = $this->typeRegistry->getType($documentType);
                if ($reg && $reg->retention_days) {
                    $retentionUntil = now()->addDays($reg->retention_days);
                }
            }

            return DB::transaction(function () use (
                $uuid,
                $organizationId,
                $workspaceId,
                $ownerType,
                $ownerId,
                $folderId,
                $documentType,
                $category,
                $title,
                $description,
                $visibility,
                $retentionUntil,
                $expiresAt,
                $metadata,
                $uploadedBy,
                $disk,
                $storagePath,
                $originalFilename,
                $mimeType,
                $extension,
                $sizeBytes,
                $sha256,
                $scanResult
            ) {
                $document = DocsDocument::create([
                    'uuid' => $uuid,
                    'organization_id' => $organizationId,
                    'workspace_id' => $workspaceId,
                    'owner_type' => $ownerType,
                    'owner_id' => $ownerId,
                    'folder_id' => $folderId,
                    'document_type' => $documentType,
                    'category' => $category,
                    'title' => $title,
                    'description' => $description,
                    'visibility' => $visibility,
                    'status' => DocumentStatus::ACTIVE,
                    'created_by' => $uploadedBy,
                    'updated_by' => $uploadedBy,
                    'retention_until' => $retentionUntil,
                    'expires_at' => $expiresAt,
                    'metadata' => $metadata,
                ]);

                $version = DocsDocumentVersion::create([
                    'document_id' => $document->id,
                    'version_number' => 1,
                    'disk' => $disk,
                    'storage_path' => $storagePath,
                    'original_filename' => $originalFilename,
                    'mime_type' => $mimeType,
                    'extension' => $extension,
                    'size_bytes' => $sizeBytes,
                    'sha256' => $sha256,
                    'uploaded_by' => $uploadedBy,
                    'scan_status' => $scanResult->status,
                    'scan_result' => $scanResult->rawPayload,
                    'verification_status' => VerificationStatus::PENDING,
                    'metadata' => $metadata,
                ]);

                $document->update(['current_version_id' => $version->id]);

                $this->recordAudit(
                    document: $document,
                    action: 'upload',
                    versionId: $version->id,
                    userId: $uploadedBy,
                    payload: ['version' => 1, 'sha256' => $sha256, 'filename' => $originalFilename]
                );

                event(new DocumentUploaded($document, $version));

                return $document->fresh(['currentVersion', 'versions']);
            });
        } catch (Throwable $e) {
            // Storage compensation: Clean up orphan file if DB write or transaction fails
            Storage::disk($disk)->delete($storagePath);
            throw $e;
        }
    }

    /**
     * Upload a new version for an existing document with concurrency locking and compensation.
     *
     * @throws DocumentValidationException|DocumentSecurityException
     */
    public function uploadVersion(
        DocsDocument $document,
        UploadedFile $file,
        array $metadata = [],
        ?int $uploadedBy = null,
        string $disk = 'local'
    ): DocsDocumentVersion {
        $this->typeRegistry->validateUpload($document->document_type, $file, $metadata);

        $rawFilename = $file->getClientOriginalName();
        $this->validateFilenameSecurity($rawFilename);

        $extension = strtolower($file->getClientOriginalExtension() ?: pathinfo($rawFilename, PATHINFO_EXTENSION));
        $this->assertSafeExtension($extension);

        $sha256 = hash_file('sha256', $file->getRealPath());
        $sizeBytes = $file->getSize();
        $mimeType = $file->getMimeType() ?: 'application/octet-stream';
        $originalFilename = $this->sanitizeFilename($rawFilename);

        $storagePath = null;

        try {
            return DB::transaction(function () use (
                $document,
                $file,
                $disk,
                $originalFilename,
                $mimeType,
                $extension,
                $sizeBytes,
                $sha256,
                $uploadedBy,
                $metadata,
                &$storagePath
            ) {
                // Pessimistic lock on the document row to serialize version number calculations
                $lockedDoc = DocsDocument::where('id', $document->id)->lockForUpdate()->first();
                if (! $lockedDoc) {
                    throw new DocumentNotFoundException('Parent document not found or inaccessible.');
                }

                $nextVersionNumber = ((int) $lockedDoc->versions()->max('version_number')) + 1;
                $storageDir = "documents/{$lockedDoc->organization_id}/{$lockedDoc->uuid}";
                $storageFilename = "v{$nextVersionNumber}_".Str::random(24).".{$extension}";
                $storagePath = "{$storageDir}/{$storageFilename}";

                $written = Storage::disk($disk)->putFileAs($storageDir, $file, $storageFilename);
                if (! $written) {
                    throw new DocumentSecurityException('Failed to write new version binary to storage.');
                }

                $scanResult = $this->scanner->scan($disk, $storagePath);
                $this->evaluateScanResult($scanResult, $disk, $storagePath, $originalFilename);

                $version = DocsDocumentVersion::create([
                    'document_id' => $lockedDoc->id,
                    'version_number' => $nextVersionNumber,
                    'disk' => $disk,
                    'storage_path' => $storagePath,
                    'original_filename' => $originalFilename,
                    'mime_type' => $mimeType,
                    'extension' => $extension,
                    'size_bytes' => $sizeBytes,
                    'sha256' => $sha256,
                    'uploaded_by' => $uploadedBy,
                    'scan_status' => $scanResult->status,
                    'scan_result' => $scanResult->rawPayload,
                    'verification_status' => VerificationStatus::PENDING,
                    'metadata' => $metadata,
                ]);

                $lockedDoc->update([
                    'current_version_id' => $version->id,
                    'updated_by' => $uploadedBy,
                ]);

                $this->recordAudit(
                    document: $lockedDoc,
                    action: 'upload_version',
                    versionId: $version->id,
                    userId: $uploadedBy,
                    payload: ['version' => $nextVersionNumber, 'sha256' => $sha256]
                );

                event(new DocumentUploaded($lockedDoc, $version));

                return $version;
            });
        } catch (Throwable $e) {
            if ($storagePath && Storage::disk($disk)->exists($storagePath)) {
                Storage::disk($disk)->delete($storagePath);
            }
            throw $e;
        }
    }

    /**
     * Verify document integrity by calculating current on-disk checksum and comparing with stored SHA-256.
     */
    public function verifyIntegrity(DocsDocumentVersion $version): bool
    {
        $disk = $version->disk;
        $path = $version->storage_path;

        if (! Storage::disk($disk)->exists($path)) {
            $this->recordAudit(
                document: $version->document,
                action: 'integrity_violation',
                versionId: $version->id,
                payload: ['reason' => 'File missing from storage', 'expected_sha256' => $version->sha256]
            );

            return false;
        }

        $realPath = Storage::disk($disk)->path($path);
        $currentHash = hash_file('sha256', $realPath);

        $matches = hash_equals($version->sha256, $currentHash);

        if (! $matches) {
            $this->recordAudit(
                document: $version->document,
                action: 'integrity_violation',
                versionId: $version->id,
                payload: [
                    'reason' => 'Checksum mismatch',
                    'expected_sha256' => $version->sha256,
                    'actual_sha256' => $currentHash,
                ]
            );
        }

        return $matches;
    }

    /**
     * Check whether a document version is permitted to be downloaded under current scan policy.
     */
    public function canDownload(DocsDocumentVersion $version): bool
    {
        if ($version->scan_status === ScanStatus::INFECTED) {
            return false;
        }

        $policy = config('services.documents.scan_policy', 'permissive');
        if ($policy === 'strict' && $version->scan_status !== ScanStatus::CLEAN) {
            return false;
        }

        return true;
    }

    /**
     * Verify a specific document version.
     */
    public function verifyVersion(
        DocsDocumentVersion $version,
        int $verifiedBy,
        ?string $note = null
    ): DocsDocumentVersion {
        $version->update([
            'verification_status' => VerificationStatus::VERIFIED,
            'verified_by' => $verifiedBy,
            'verified_at' => now(),
            'verification_note' => $note,
            'rejection_reason' => null,
        ]);

        DocsLockerItem::where('document_id', $version->document_id)->update(['is_verified' => true]);

        $this->recordAudit(
            document: $version->document,
            action: 'verify',
            versionId: $version->id,
            userId: $verifiedBy,
            payload: ['note' => $note]
        );

        event(new DocumentVerified($version->document, $version, $verifiedBy, $note));

        return $version;
    }

    /**
     * Reject a specific document version.
     */
    public function rejectVersion(
        DocsDocumentVersion $version,
        int $rejectedBy,
        string $reason
    ): DocsDocumentVersion {
        $version->update([
            'verification_status' => VerificationStatus::REJECTED,
            'verified_by' => $rejectedBy,
            'verified_at' => now(),
            'rejection_reason' => $reason,
        ]);

        DocsLockerItem::where('document_id', $version->document_id)->update(['is_verified' => false]);

        $this->recordAudit(
            document: $version->document,
            action: 'reject',
            versionId: $version->id,
            userId: $rejectedBy,
            payload: ['reason' => $reason]
        );

        event(new DocumentRejected($version->document, $version, $rejectedBy, $reason));

        return $version;
    }

    /**
     * Create a secure shareable link (generates raw high-entropy token and stores token hash).
     *
     * @return array{share: DocsShare, token: string}
     */
    public function createShare(
        DocsDocument $document,
        ?int $versionId = null,
        ?string $password = null,
        bool $allowDownload = true,
        ?int $maxDownloads = null,
        ?DateTimeInterface $expiresAt = null,
        ?int $createdBy = null
    ): array {
        $rawToken = 'doc_'.bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);

        $share = DocsShare::create([
            'organization_id' => $document->organization_id,
            'workspace_id' => $document->workspace_id,
            'document_id' => $document->id,
            'version_id' => $versionId ?? $document->current_version_id,
            'token_hash' => $tokenHash,
            'password_hash' => ! empty($password) ? Hash::make($password) : null,
            'is_allow_download' => $allowDownload,
            'max_downloads' => $maxDownloads,
            'download_count' => 0,
            'expires_at' => $expiresAt,
            'created_by' => $createdBy,
        ]);

        $this->recordAudit(
            document: $document,
            action: 'create_share',
            versionId: $share->version_id,
            userId: $createdBy,
            payload: ['expires_at' => $expiresAt?->format('Y-m-d H:i:s'), 'max_downloads' => $maxDownloads]
        );

        event(new DocumentShared($document, $share));

        return [
            'share' => $share,
            'token' => $rawToken,
        ];
    }

    /**
     * Access/download a shared document using its raw token with atomic download limit protection.
     *
     * @throws DocumentNotFoundException|DocumentShareExpiredException|DocumentSecurityException
     */
    public function accessShared(
        string $rawToken,
        ?string $password = null,
        ?string $ip = null,
        ?string $userAgent = null
    ): DocsDocumentVersion {
        $tokenHash = hash('sha256', $rawToken);
        $share = DocsShare::where('token_hash', $tokenHash)->first();

        if (! $share) {
            throw new DocumentNotFoundException('Invalid document share token.');
        }

        if (! $share->isValid()) {
            throw new DocumentShareExpiredException('Document share link has expired, been revoked, or reached download limits.');
        }

        if ($share->password_hash !== null) {
            if (empty($password) || ! Hash::check($password, $share->password_hash)) {
                throw new DocumentSecurityException('Password verification required or incorrect password for shared document.');
            }
        }

        // Atomic download limit increment to prevent race conditions
        $affected = DocsShare::where('id', $share->id)
            ->whereNull('revoked_at')
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->where(function ($q) {
                $q->whereNull('max_downloads')->orWhereColumn('download_count', '<', 'max_downloads');
            })
            ->increment('download_count');

        if ($affected === 0) {
            throw new DocumentShareExpiredException('Document share link download quota exceeded or expired concurrently.');
        }

        $share->refresh();
        $version = $share->version ?: $share->document->currentVersion;

        if (! $this->canDownload($version)) {
            throw new DocumentSecurityException('Shared document cannot be downloaded due to scan policy restriction.');
        }

        $this->recordAudit(
            document: $share->document,
            action: 'shared_access',
            versionId: $version->id,
            userId: null,
            ip: $ip,
            userAgent: $userAgent,
            payload: ['share_uuid' => $share->uuid, 'downloads' => $share->download_count]
        );

        return $version;
    }

    /**
     * Add a document reference to a Digital Locker with tenant validation.
     *
     * @throws DocumentValidationException|DocumentSecurityException
     */
    public function addToLocker(
        string $lockerType,
        string $holderType,
        int $holderId,
        DocsDocument $document,
        ?string $tag = null,
        array $metadata = []
    ): DocsLockerItem {
        if (! $this->isAllowedOwnerType($holderType)) {
            throw new DocumentSecurityException("Unsupported or restricted holder type [{$holderType}].");
        }

        $isVerified = $document->currentVersion?->verification_status === VerificationStatus::VERIFIED;

        return DocsLockerItem::updateOrCreate(
            [
                'locker_type' => $lockerType,
                'holder_type' => $holderType,
                'holder_id' => $holderId,
                'document_type' => $document->document_type,
                'document_id' => $document->id,
            ],
            [
                'organization_id' => $document->organization_id,
                'workspace_id' => $document->workspace_id,
                'tag' => $tag,
                'is_verified' => $isVerified,
                'metadata' => $metadata,
            ]
        );
    }

    /**
     * Get all locker items for a holder.
     *
     * @return Collection<int, DocsLockerItem>
     */
    public function getLocker(string $lockerType, string $holderType, int $holderId, ?int $orgId = null): Collection
    {
        $query = DocsLockerItem::with(['document.currentVersion', 'document.versions'])
            ->where('locker_type', $lockerType)
            ->where('holder_type', $holderType)
            ->where('holder_id', $holderId);

        if ($orgId !== null) {
            $query->where('organization_id', $orgId);
        }

        return $query->get();
    }

    /**
     * Find documents expiring soon and trigger events.
     *
     * @return Collection<int, DocsDocument>
     */
    public function processExpiringDocuments(int $daysThreshold = 30, ?int $orgId = null): Collection
    {
        $query = DocsDocument::expiringSoon($daysThreshold);
        if ($orgId !== null) {
            $query->where('organization_id', $orgId);
        }

        $expiring = $query->get();

        foreach ($expiring as $doc) {
            $daysRemaining = (int) now()->diffInDays($doc->expires_at, false);
            event(new DocumentExpiring($doc, max(0, $daysRemaining)));
        }

        return $expiring;
    }

    /**
     * Record an append-only audit trail entry with recursive secret redaction.
     */
    public function recordAudit(
        DocsDocument $document,
        string $action,
        ?int $versionId = null,
        ?int $userId = null,
        ?string $ip = null,
        ?string $userAgent = null,
        array $payload = []
    ): DocsAuditTrail {
        $redactedPayload = $this->redactSensitivePayload($payload);

        return DocsAuditTrail::create([
            'organization_id' => $document->organization_id,
            'workspace_id' => $document->workspace_id,
            'document_id' => $document->id,
            'version_id' => $versionId,
            'user_id' => $userId ?? auth()->id(),
            'action' => $action,
            'ip_address' => $ip ?? request()?->ip(),
            'user_agent' => $userAgent ?? request()?->userAgent(),
            'payload' => $redactedPayload,
            'created_at' => now(),
        ]);
    }

    protected function evaluateScanResult(
        $scanResult,
        string $disk,
        string $storagePath,
        string $originalFilename
    ): void {
        if ($scanResult->status === ScanStatus::INFECTED) {
            Storage::disk($disk)->delete($storagePath);
            throw new DocumentSecurityException("Malware detected in uploaded file [{$originalFilename}]: {$scanResult->virusName}. Upload rejected.");
        }

        $policy = config('services.documents.scan_policy', 'permissive');
        if ($policy === 'strict' && $scanResult->status === ScanStatus::SCAN_FAILED) {
            Storage::disk($disk)->delete($storagePath);
            throw new DocumentSecurityException("Security policy prohibits uploading file when scanner failed: {$scanResult->errorMessage}");
        }
    }

    public function validateFilenameSecurity(string $filename): void
    {
        if (str_contains($filename, '..') || str_contains($filename, '/') || str_contains($filename, '\\') || str_contains($filename, "\0")) {
            throw new DocumentSecurityException('Path traversal or invalid control characters detected in filename.');
        }
    }

    protected function sanitizeFilename(string $filename): string
    {
        $sanitized = preg_replace('/[^\w\-.]+/u', '_', basename($filename));

        return trim($sanitized, '_') ?: 'document';
    }

    protected function assertSafeExtension(string $extension): void
    {
        $dangerous = ['php', 'phtml', 'phar', 'exe', 'sh', 'bat', 'cmd', 'js', 'vbs', 'jar', 'com', 'scr', 'msi', 'dll', 'asp', 'aspx', 'jsp', 'cgi', 'pl'];
        if (in_array($extension, $dangerous, true)) {
            throw new DocumentSecurityException("Executable and script extensions (.{$extension}) are strictly prohibited.");
        }
    }

    protected function isAllowedOwnerType(string $type): bool
    {
        return in_array($type, self::ALLOWED_OWNER_TYPES, true);
    }

    protected function redactSensitivePayload(array $data): array
    {
        $sensitiveKeys = ['password', 'token', 'secret', 'key', 'rawtoken', 'password_hash', 'token_hash', 'file_content', 'bytes', 'authorization'];

        $redacted = [];
        foreach ($data as $key => $value) {
            $lowerKey = strtolower((string) $key);
            if (in_array($lowerKey, $sensitiveKeys, true)) {
                $redacted[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $redacted[$key] = $this->redactSensitivePayload($value);
            } else {
                $redacted[$key] = $value;
            }
        }

        return $redacted;
    }
}
