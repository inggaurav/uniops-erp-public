<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Folders
        Schema::create('docs_folders', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->nullable()->index();
            $table->foreignId('workspace_id')->nullable()->index();
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedBigInteger('parent_id')->nullable()->index();
            $table->unsignedBigInteger('created_by')->nullable()->index();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('parent_id')->references('id')->on('docs_folders')->nullOnDelete();
            $table->index(['organization_id', 'parent_id', 'name']);
        });

        // 2. Document Type Registrations (Anti-Hijack & Plugin Registry)
        Schema::create('docs_document_type_registrations', function (Blueprint $table) {
            $table->id();
            $table->string('type_key')->unique();
            $table->string('module_alias')->index();
            $table->string('name');
            $table->text('description')->nullable();
            $table->json('allowed_mime_types')->nullable();
            $table->unsignedInteger('max_size_kb')->nullable();
            $table->boolean('requires_verification')->default(false);
            $table->unsignedInteger('retention_days')->nullable();
            $table->json('metadata_schema')->nullable();
            $table->timestamp('registered_at');
            $table->timestamps();
        });

        // 3. Documents
        Schema::create('docs_documents', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->nullable()->index();
            $table->foreignId('workspace_id')->nullable()->index();

            // Polymorphic owner (User, Student, Employee, Applicant, etc.)
            $table->string('owner_type')->nullable();
            $table->unsignedBigInteger('owner_id')->nullable();

            $table->foreignId('folder_id')->nullable()->constrained('docs_folders')->nullOnDelete();
            $table->string('document_type')->index();
            $table->string('category')->nullable()->index();

            $table->string('title');
            $table->text('description')->nullable();

            $table->string('visibility')->default('private')->index(); // private, internal, public
            $table->string('status')->default('active')->index(); // draft, active, archived, deleted

            $table->unsignedBigInteger('current_version_id')->nullable()->index();
            $table->unsignedBigInteger('created_by')->nullable()->index();
            $table->unsignedBigInteger('updated_by')->nullable();

            $table->timestamp('retention_until')->nullable()->index();
            $table->timestamp('expires_at')->nullable()->index();

            $table->json('metadata')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['owner_type', 'owner_id']);
            $table->index(['organization_id', 'document_type']);
        });

        // 4. Document Versions
        Schema::create('docs_document_versions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('document_id')->constrained('docs_documents')->cascadeOnDelete();
            $table->unsignedInteger('version_number');

            $table->string('disk')->default('local');
            $table->string('storage_path');
            $table->string('original_filename');
            $table->string('mime_type', 150);
            $table->string('extension', 30);
            $table->unsignedBigInteger('size_bytes');
            $table->string('sha256', 64)->index();

            $table->unsignedBigInteger('uploaded_by')->nullable()->index();

            $table->string('scan_status', 30)->default('not_scanned')->index(); // not_scanned, clean, infected, scan_failed
            $table->json('scan_result')->nullable();

            $table->string('verification_status', 30)->default('pending')->index(); // pending, verified, rejected, expired
            $table->unsignedBigInteger('verified_by')->nullable()->index();
            $table->timestamp('verified_at')->nullable();
            $table->text('verification_note')->nullable();
            $table->text('rejection_reason')->nullable();

            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['document_id', 'version_number']);
        });

        // 5. Digital Locker Items (References Documents without binary duplication)
        Schema::create('docs_locker_items', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->nullable()->index();
            $table->foreignId('workspace_id')->nullable()->index();

            $table->string('locker_type')->index(); // student, employee, applicant, institution
            $table->string('holder_type');
            $table->unsignedBigInteger('holder_id');

            $table->foreignId('document_id')->constrained('docs_documents')->cascadeOnDelete();
            $table->string('document_type')->index();
            $table->string('tag')->nullable()->index();
            $table->boolean('is_verified')->default(false)->index();
            $table->json('metadata')->nullable();

            $table->timestamps();

            $table->index(['locker_type', 'holder_type', 'holder_id'], 'docs_locker_holder_idx');
        });

        // 6. Document Shares (Time-limited / Token-hashed public/internal shares)
        Schema::create('docs_shares', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->nullable()->index();
            $table->foreignId('workspace_id')->nullable()->index();

            $table->foreignId('document_id')->constrained('docs_documents')->cascadeOnDelete();
            $table->unsignedBigInteger('version_id')->nullable();
            $table->string('token_hash', 64)->unique();
            $table->string('password_hash')->nullable();

            $table->boolean('is_allow_download')->default(true);
            $table->unsignedInteger('max_downloads')->nullable();
            $table->unsignedInteger('download_count')->default(0);

            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('revoked_at')->nullable()->index();
            $table->unsignedBigInteger('created_by')->nullable()->index();

            $table->timestamps();

            $table->foreign('version_id')->references('id')->on('docs_document_versions')->nullOnDelete();
        });

        // 7. Document Audit Trails
        Schema::create('docs_audit_trails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->index();
            $table->foreignId('workspace_id')->nullable()->index();

            $table->foreignId('document_id')->constrained('docs_documents')->cascadeOnDelete();
            $table->unsignedBigInteger('version_id')->nullable()->index();
            $table->unsignedBigInteger('user_id')->nullable()->index();

            $table->string('action', 50)->index(); // upload, view, download, share, verify, reject, delete, archive, scan
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->json('payload')->nullable();

            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('docs_audit_trails');
        Schema::dropIfExists('docs_shares');
        Schema::dropIfExists('docs_locker_items');
        Schema::dropIfExists('docs_document_versions');
        Schema::dropIfExists('docs_documents');
        Schema::dropIfExists('docs_document_type_registrations');
        Schema::dropIfExists('docs_folders');
    }
};
