<?php

namespace Modules\UniOpsDocumentManagement\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\UniOpsDocumentManagement\Exceptions\DocumentSecurityException;
use Modules\UniOpsDocumentManagement\Exceptions\DocumentValidationException;
use Modules\UniOpsDocumentManagement\Models\DocsDocumentTypeRegistration;

class DocumentTypeRegistry
{
    /**
     * Register document types from a plugin module.
     *
     * @param  array<string, array<string, mixed>>  $types
     *
     * @throws DocumentSecurityException
     */
    public function register(string $module, array $types): void
    {
        if (! Schema::hasTable('docs_document_type_registrations')) {
            return;
        }

        DB::transaction(function () use ($module, $types) {
            foreach ($types as $key => $config) {
                $existing = DocsDocumentTypeRegistration::where('type_key', $key)->first();

                if ($existing && $existing->module_alias !== $module) {
                    throw new DocumentSecurityException(
                        "Document type [{$key}] is already registered by module [{$existing->module_alias}]. Module [{$module}] cannot hijack it."
                    );
                }

                DocsDocumentTypeRegistration::updateOrCreate(
                    ['type_key' => $key],
                    [
                        'module_alias' => $module,
                        'name' => $config['name'] ?? $key,
                        'description' => $config['description'] ?? null,
                        'allowed_mime_types' => $config['allowed_mime_types'] ?? null,
                        'max_size_kb' => $config['max_size_kb'] ?? 10240, // default 10MB
                        'requires_verification' => (bool) ($config['requires_verification'] ?? false),
                        'retention_days' => $config['retention_days'] ?? null,
                        'metadata_schema' => $config['metadata_schema'] ?? null,
                        'registered_at' => now(),
                    ]
                );
            }
        });
    }

    public function getType(string $key): ?DocsDocumentTypeRegistration
    {
        if (! Schema::hasTable('docs_document_type_registrations')) {
            return null;
        }

        return DocsDocumentTypeRegistration::where('type_key', $key)->first();
    }

    /**
     * Validate an uploaded file against type constraints.
     *
     * @throws DocumentValidationException
     */
    public function validateUpload(string $typeKey, UploadedFile $file, array $metadata = []): void
    {
        $reg = $this->getType($typeKey);
        if (! $reg) {
            return; // Generic unconstrained document type
        }

        // 1. Validate File Size
        if ($reg->max_size_kb !== null) {
            $fileSizeKb = ceil($file->getSize() / 1024);
            if ($fileSizeKb > $reg->max_size_kb) {
                throw new DocumentValidationException(
                    "Uploaded file size ({$fileSizeKb} KB) exceeds maximum allowed size ({$reg->max_size_kb} KB) for type [{$typeKey}]."
                );
            }
        }

        // 2. Validate MIME Type (Server-detected, not user client claim)
        if (! empty($reg->allowed_mime_types)) {
            $detectedMime = $file->getMimeType();
            if (! in_array($detectedMime, $reg->allowed_mime_types, true)) {
                $allowedList = implode(', ', $reg->allowed_mime_types);
                throw new DocumentValidationException(
                    "Invalid MIME type [{$detectedMime}]. Allowed types for [{$typeKey}] are: {$allowedList}."
                );
            }
        }

        // 3. Validate Metadata Schema if defined
        if (! empty($reg->metadata_schema)) {
            $missing = [];
            foreach ($reg->metadata_schema as $field => $type) {
                if (! array_key_exists($field, $metadata) || $metadata[$field] === null || $metadata[$field] === '') {
                    $missing[] = $field;
                }
            }

            if (! empty($missing)) {
                $missingStr = implode(', ', $missing);
                throw new DocumentValidationException(
                    "Missing required document metadata fields for [{$typeKey}]: {$missingStr}."
                );
            }
        }
    }
}
