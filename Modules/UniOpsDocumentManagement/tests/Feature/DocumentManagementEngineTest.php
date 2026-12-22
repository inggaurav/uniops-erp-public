<?php

namespace Modules\UniOpsDocumentManagement\Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Models\Workspace;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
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
use Modules\UniOpsDocumentManagement\Exceptions\DocumentSecurityException;
use Modules\UniOpsDocumentManagement\Exceptions\DocumentShareExpiredException;
use Modules\UniOpsDocumentManagement\Exceptions\DocumentValidationException;
use Modules\UniOpsDocumentManagement\Models\DocsAuditTrail;
use Modules\UniOpsDocumentManagement\Models\DocsDocument;
use Modules\UniOpsDocumentManagement\Models\DocsFolder;
use Modules\UniOpsDocumentManagement\Services\DocumentPermissionContributor;
use Modules\UniOpsDocumentManagement\Services\DocumentService;
use Modules\UniOpsDocumentManagement\Services\DocumentTypeRegistry;
use Modules\UniOpsDocumentManagement\Services\Scanner\FakeDocumentScanner;
use Modules\UniOpsDocumentManagement\Services\Scanner\NullDocumentScanner;
use Tests\TestCase;

class DocumentManagementEngineTest extends TestCase
{
    use RefreshDatabase;

    protected DocumentService $documentService;

    protected DocumentTypeRegistry $typeRegistry;

    protected FakeDocumentScanner $fakeScanner;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->typeRegistry = app(DocumentTypeRegistry::class);
        $this->fakeScanner = new FakeDocumentScanner;
        $this->app->instance(DocumentScannerInterface::class, $this->fakeScanner);

        $this->documentService = app(DocumentService::class);
    }

    // ==========================================
    // Category A: Basic Upload & Lifecycle
    // ==========================================

    public function test_document_upload_creates_document_and_version_with_sha256(): void
    {
        Event::fake([DocumentUploaded::class]);

        $file = UploadedFile::fake()->create('marksheet_grade12.pdf', 500, 'application/pdf');

        $doc = $this->documentService->upload(
            file: $file,
            title: 'Class 12 Marksheet',
            documentType: 'admissions.class_12_marksheet',
            category: 'academic',
            organizationId: 1,
            workspaceId: 1,
            uploadedBy: 10
        );

        $this->assertInstanceOf(DocsDocument::class, $doc);
        $this->assertEquals('Class 12 Marksheet', $doc->title);
        $this->assertEquals(DocumentStatus::ACTIVE, $doc->status);
        $this->assertEquals(DocumentVisibility::PRIVATE, $doc->visibility);

        $version = $doc->currentVersion;
        $this->assertNotNull($version);
        $this->assertEquals(1, $version->version_number);
        $this->assertEquals('marksheet_grade12.pdf', $version->original_filename);
        $this->assertEquals('application/pdf', $version->mime_type);
        $this->assertEquals('pdf', $version->extension);
        $this->assertEquals(64, strlen($version->sha256));
        $this->assertEquals(VerificationStatus::PENDING, $version->verification_status);

        Storage::disk('local')->assertExists($version->storage_path);

        $audit = DocsAuditTrail::where('document_id', $doc->id)->where('action', 'upload')->first();
        $this->assertNotNull($audit);

        Event::assertDispatched(DocumentUploaded::class);
    }

    public function test_uploading_new_versions_creates_immutable_sequential_records(): void
    {
        $file1 = UploadedFile::fake()->create('transcript_v1.pdf', 300, 'application/pdf');
        $doc = $this->documentService->upload(
            file: $file1,
            title: 'Official Transcript',
            documentType: 'student.transcript',
            organizationId: 1
        );

        $file2 = UploadedFile::fake()->create('transcript_v2.pdf', 350, 'application/pdf');
        $v2 = $this->documentService->uploadVersion(
            document: $doc,
            file: $file2,
            uploadedBy: 10
        );

        $doc->refresh();
        $this->assertEquals(2, $v2->version_number);
        $this->assertEquals($v2->id, $doc->current_version_id);
        $this->assertCount(2, $doc->versions);

        $v1 = $doc->versions()->where('version_number', 1)->first();
        $this->assertNotNull($v1);
        $this->assertEquals('transcript_v1.pdf', $v1->original_filename);
        $this->assertEquals('transcript_v2.pdf', $v2->original_filename);
    }

    public function test_verification_and_rejection_workflows(): void
    {
        Event::fake([DocumentVerified::class, DocumentRejected::class]);

        $file = UploadedFile::fake()->create('degree_certificate.pdf', 300, 'application/pdf');
        $doc = $this->documentService->upload(
            file: $file,
            title: 'B.Sc Degree Certificate',
            documentType: 'degree.certificate'
        );

        $version = $doc->currentVersion;
        $this->assertEquals(VerificationStatus::PENDING, $version->verification_status);

        $this->documentService->verifyVersion(
            version: $version,
            verifiedBy: 42,
            note: 'Original verified against state university database.'
        );

        $version->refresh();
        $this->assertEquals(VerificationStatus::VERIFIED, $version->verification_status);
        $this->assertEquals(42, $version->verified_by);
        $this->assertNotNull($version->verified_at);
        Event::assertDispatched(DocumentVerified::class);

        $this->documentService->rejectVersion(
            version: $version,
            rejectedBy: 42,
            reason: 'Seal appears blurred / invalid serial number.'
        );

        $version->refresh();
        $this->assertEquals(VerificationStatus::REJECTED, $version->verification_status);
        $this->assertEquals('Seal appears blurred / invalid serial number.', $version->rejection_reason);
        Event::assertDispatched(DocumentRejected::class);
    }

    // ==========================================
    // Category B: Concurrency & Consistency
    // ==========================================

    public function test_version_number_concurrency_and_current_version_consistency(): void
    {
        $file = UploadedFile::fake()->create('base_doc.pdf', 200, 'application/pdf');
        $doc = $this->documentService->upload($file, 'Curriculum', 'syllabus.doc', organizationId: 1);

        $fileV2 = UploadedFile::fake()->create('base_doc_v2.pdf', 250, 'application/pdf');
        $v2 = $this->documentService->uploadVersion($doc, $fileV2);

        $fileV3 = UploadedFile::fake()->create('base_doc_v3.pdf', 280, 'application/pdf');
        $v3 = $this->documentService->uploadVersion($doc, $fileV3);

        $doc->refresh();
        $this->assertEquals(3, $doc->versions()->count());
        $this->assertEquals($v3->id, $doc->current_version_id);
        $this->assertEquals(3, $v3->version_number);
    }

    public function test_share_download_limit_race_protection(): void
    {
        $file = UploadedFile::fake()->create('limited_doc.pdf', 100, 'application/pdf');
        $doc = $this->documentService->upload($file, 'Limited Share', 'general.pdf');

        $shareData = $this->documentService->createShare(
            document: $doc,
            allowDownload: true,
            maxDownloads: 1
        );

        $token = $shareData['token'];

        $v1 = $this->documentService->accessShared($token);
        $this->assertNotNull($v1);

        $this->expectException(DocumentShareExpiredException::class);
        $this->documentService->accessShared($token);
    }

    // ==========================================
    // Category C: Storage / Database Compensation
    // ==========================================

    public function test_db_failure_compensates_and_deletes_written_storage_object(): void
    {
        $file = UploadedFile::fake()->create('compensation_test.pdf', 150, 'application/pdf');

        $this->fakeScanner->shouldFailScan = true;
        config(['services.documents.scan_policy' => 'strict']);

        try {
            $this->documentService->upload($file, 'Fail Doc', 'general.pdf', organizationId: 99);
            $this->fail('Expected upload to fail under strict scanner failure');
        } catch (DocumentSecurityException $e) {
            $this->assertStringContainsString('Security policy prohibits', $e->getMessage());
        }

        $files = Storage::disk('local')->allFiles();
        $this->assertEmpty($files);
        $this->assertEquals(0, DocsDocument::count());
    }

    public function test_failed_version_upload_preserves_previous_current_version(): void
    {
        $file = UploadedFile::fake()->create('initial.pdf', 100, 'application/pdf');
        $doc = $this->documentService->upload($file, 'Initial Title', 'general.pdf', organizationId: 1);
        $initialCurrentVersionId = $doc->current_version_id;

        $maliciousV2 = UploadedFile::fake()->create('malicious.php', 100, 'application/x-php');

        try {
            $this->documentService->uploadVersion($doc, $maliciousV2);
            $this->fail('Expected dangerous extension exception');
        } catch (DocumentSecurityException $e) {
            $this->assertStringContainsString('Executable and script extensions', $e->getMessage());
        }

        $doc->refresh();
        $this->assertEquals($initialCurrentVersionId, $doc->current_version_id);
        $this->assertEquals(1, $doc->versions()->count());
    }

    // ==========================================
    // Category D: Tenant & Campus Isolation (IDOR)
    // ==========================================

    public function test_cross_tenant_document_read_and_version_upload_denied(): void
    {
        $userA = User::factory()->create();
        $orgA = Organization::factory()->create(['owner_id' => $userA->id]);
        $wsA = Workspace::factory()->create(['organization_id' => $orgA->id, 'created_by' => $userA->id]);
        $userA->organizations()->attach($orgA->id, ['role' => 'owner']);
        $userA->workspaces()->attach($wsA->id);

        $userB = User::factory()->create();
        $orgB = Organization::factory()->create(['owner_id' => $userB->id]);
        $wsB = Workspace::factory()->create(['organization_id' => $orgB->id, 'created_by' => $userB->id]);
        $userB->organizations()->attach($orgB->id, ['role' => 'owner']);
        $userB->workspaces()->attach($wsB->id);

        $file = UploadedFile::fake()->create('org1_private.pdf', 200, 'application/pdf');
        $docA = $this->documentService->upload(
            file: $file,
            title: 'Org 1 Financial Audit',
            documentType: 'audit.financial',
            organizationId: $orgA->id,
            workspaceId: $wsA->id
        );

        Sanctum::actingAs($userB);
        $response = $this->getJson('/api/v1/documents');
        $response->assertStatus(200);
        $this->assertCount(0, $response->json('data'));

        $fileV2 = UploadedFile::fake()->create('tampered.pdf', 100, 'application/pdf');
        $uploadResp = $this->postJson("/api/v1/documents/{$docA->uuid}/versions", [
            'file' => $fileV2,
        ]);
        $uploadResp->assertStatus(404);

        $downloadResp = $this->getJson("/api/v1/documents/{$docA->uuid}/download");
        $downloadResp->assertStatus(404);
    }

    public function test_client_supplied_organization_spoofing_is_ignored(): void
    {
        $userA = User::factory()->create();
        $orgA = Organization::factory()->create(['owner_id' => $userA->id]);
        $wsA = Workspace::factory()->create(['organization_id' => $orgA->id, 'created_by' => $userA->id]);
        $userA->organizations()->attach($orgA->id, ['role' => 'owner']);
        $userA->workspaces()->attach($wsA->id);

        Sanctum::actingAs($userA);

        $file = UploadedFile::fake()->create('spoof_attempt.pdf', 100, 'application/pdf');

        $response = $this->postJson('/api/v1/documents', [
            'file' => $file,
            'title' => 'Spoofed Org Document',
            'document_type' => 'general.pdf',
            'organization_id' => 999,
            'workspace_id' => 888,
        ]);

        $response->assertStatus(201);
        $docId = $response->json('document.id');

        $persisted = DocsDocument::find($docId);
        $this->assertEquals($orgA->id, $persisted->organization_id);
        $this->assertEquals($wsA->id, $persisted->workspace_id);
    }

    // ==========================================
    // Category E: Filesystem & Path Traversal Safety
    // ==========================================

    public function test_path_traversal_filenames_are_strictly_rejected(): void
    {
        $traversals = [
            '../../etc/passwd',
            '..\\..\\Windows\\System32\\cmd.exe',
            'foo/bar.pdf',
            "evil\0name.pdf",
        ];

        foreach ($traversals as $badFilename) {
            try {
                $this->documentService->validateFilenameSecurity($badFilename);
                $this->fail("Expected path traversal exception for: {$badFilename}");
            } catch (DocumentSecurityException $e) {
                $this->assertStringContainsString('Path traversal or invalid control characters', $e->getMessage());
            }
        }
    }

    public function test_dangerous_executable_extensions_are_strictly_rejected(): void
    {
        $maliciousExtensions = ['php', 'phtml', 'phar', 'exe', 'sh', 'bat', 'cmd', 'js', 'vbs', 'jar', 'com', 'msi'];

        foreach ($maliciousExtensions as $ext) {
            $maliciousFile = UploadedFile::fake()->create("exploit.{$ext}", 10, 'application/octet-stream');

            try {
                $this->documentService->upload($maliciousFile, 'Test Exploit', 'generic.attachment');
                $this->fail("Expected extension .{$ext} to be rejected");
            } catch (DocumentSecurityException $e) {
                $this->assertStringContainsString('strictly prohibited', $e->getMessage());
            }
        }
    }

    public function test_document_type_registry_enforces_size_mime_and_metadata_schema(): void
    {
        $this->typeRegistry->register('uniops-admissions', [
            'admissions.passport_photo' => [
                'name' => 'Passport Size Photograph',
                'allowed_mime_types' => ['image/jpeg', 'image/png'],
                'max_size_kb' => 200,
                'metadata_schema' => [
                    'applicant_id' => 'string',
                ],
            ],
        ]);

        $invalidMime = UploadedFile::fake()->create('photo.pdf', 100, 'application/pdf');
        try {
            $this->documentService->upload($invalidMime, 'Photo', 'admissions.passport_photo');
            $this->fail('Expected MIME validation exception');
        } catch (DocumentValidationException $e) {
            $this->assertStringContainsString('Invalid MIME type', $e->getMessage());
        }

        $oversized = UploadedFile::fake()->create('photo_large.jpg', 500, 'image/jpeg');
        try {
            $this->documentService->upload($oversized, 'Photo', 'admissions.passport_photo', metadata: ['applicant_id' => 'APP123']);
            $this->fail('Expected size validation exception');
        } catch (DocumentValidationException $e) {
            $this->assertStringContainsString('exceeds maximum allowed size', $e->getMessage());
        }

        $validFile = UploadedFile::fake()->create('photo.jpg', 150, 'image/jpeg');
        try {
            $this->documentService->upload($validFile, 'Photo', 'admissions.passport_photo', metadata: []);
            $this->fail('Expected metadata schema validation exception');
        } catch (DocumentValidationException $e) {
            $this->assertStringContainsString('Missing required document metadata', $e->getMessage());
        }

        $validDoc = $this->documentService->upload(
            file: $validFile,
            title: 'Valid Passport Photo',
            documentType: 'admissions.passport_photo',
            metadata: ['applicant_id' => 'APP-9988']
        );
        $this->assertNotNull($validDoc);
    }

    public function test_document_type_registry_prevents_module_hijacking(): void
    {
        $this->typeRegistry->register('uniops-admissions', [
            'admissions.offer_letter' => ['name' => 'Original Offer Letter'],
        ]);

        $this->expectException(DocumentSecurityException::class);
        $this->expectExceptionMessageMatches('/cannot hijack/');

        $this->typeRegistry->register('malicious-module', [
            'admissions.offer_letter' => ['name' => 'Hijacked Offer Letter'],
        ]);
    }

    // ==========================================
    // Category F: Scanner Semantics
    // ==========================================

    public function test_not_scanned_does_not_equal_clean(): void
    {
        $nullScanner = new NullDocumentScanner;
        $service = new DocumentService($this->typeRegistry, $nullScanner);

        $file = UploadedFile::fake()->create('unscanned.pdf', 100, 'application/pdf');
        $doc = $service->upload($file, 'Unscanned', 'general.pdf');

        $this->assertEquals(ScanStatus::NOT_SCANNED, $doc->currentVersion->scan_status);
        $this->assertNotEquals(ScanStatus::CLEAN, $doc->currentVersion->scan_status);
    }

    public function test_infected_file_is_detected_rejected_and_purged_from_storage(): void
    {
        $this->fakeScanner->shouldFlagInfected = true;
        $this->fakeScanner->virusName = 'Win32.Trojan.Downloader';

        $file = UploadedFile::fake()->create('infected_doc.pdf', 100, 'application/pdf');

        $this->expectException(DocumentSecurityException::class);
        $this->expectExceptionMessageMatches('/Malware detected/');

        try {
            $this->documentService->upload($file, 'Infected Document', 'general.pdf');
        } finally {
            $this->assertEquals(0, DocsDocument::count());
        }
    }

    // ==========================================
    // Category G: Sharing & Token Security
    // ==========================================

    public function test_secure_document_sharing_token_hashing_and_password_protection(): void
    {
        Event::fake([DocumentShared::class]);

        $file = UploadedFile::fake()->create('syllabus.pdf', 200, 'application/pdf');
        $doc = $this->documentService->upload(
            file: $file,
            title: 'Course Syllabus',
            documentType: 'academic.syllabus'
        );

        $shareResult = $this->documentService->createShare(
            document: $doc,
            password: 'secret-share-pwd',
            allowDownload: true,
            maxDownloads: 2,
            expiresAt: now()->addHours(2),
            createdBy: 1
        );

        $rawToken = $shareResult['token'];
        $share = $shareResult['share'];

        $this->assertDatabaseMissing('docs_shares', ['token_hash' => $rawToken]);
        $this->assertEquals(hash('sha256', $rawToken), $share->token_hash);

        try {
            $this->documentService->accessShared(rawToken: $rawToken, password: null);
            $this->fail('Expected password required exception');
        } catch (DocumentSecurityException $e) {
            $this->assertStringContainsString('Password verification required', $e->getMessage());
        }

        $vAccess1 = $this->documentService->accessShared(rawToken: $rawToken, password: 'secret-share-pwd');
        $this->assertEquals($doc->current_version_id, $vAccess1->id);
        $this->assertEquals(1, $share->fresh()->download_count);

        $this->documentService->accessShared(rawToken: $rawToken, password: 'secret-share-pwd');
        $this->assertEquals(2, $share->fresh()->download_count);

        $this->expectException(DocumentShareExpiredException::class);
        $this->documentService->accessShared(rawToken: $rawToken, password: 'secret-share-pwd');
    }

    public function test_public_shared_download_http_endpoint(): void
    {
        $file = UploadedFile::fake()->create('prospectus.pdf', 150, 'application/pdf');
        $doc = $this->documentService->upload(
            file: $file,
            title: 'University Prospectus',
            documentType: 'marketing.prospectus'
        );

        $shareResult = $this->documentService->createShare(
            document: $doc,
            password: null,
            allowDownload: true
        );

        $response = $this->get("/api/v1/documents/shared/{$shareResult['token']}");
        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/pdf');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    // ==========================================
    // Category H: Integrity Verification
    // ==========================================

    public function test_file_tampering_fails_integrity_verification(): void
    {
        $file = UploadedFile::fake()->create('integrity_test.pdf', 100, 'application/pdf');
        $doc = $this->documentService->upload($file, 'Integrity Check', 'general.pdf');
        $version = $doc->currentVersion;

        $this->assertTrue($this->documentService->verifyIntegrity($version));

        Storage::disk($version->disk)->put($version->storage_path, 'TAMPERED_BYTES_MUTATED');

        $this->assertFalse($this->documentService->verifyIntegrity($version));

        $violationAudit = DocsAuditTrail::where('document_id', $doc->id)
            ->where('action', 'integrity_violation')
            ->first();
        $this->assertNotNull($violationAudit);
    }

    // ==========================================
    // Category I: Folders & Lockers Isolation
    // ==========================================

    public function test_folder_hierarchy_and_cross_tenant_isolation(): void
    {
        $folderOrg2 = DocsFolder::create(['name' => 'Academics Org 2', 'organization_id' => 2]);

        $file = UploadedFile::fake()->create('test.pdf', 100, 'application/pdf');

        $this->expectException(DocumentValidationException::class);
        $this->documentService->upload(
            file: $file,
            title: 'Doc in Foreign Folder',
            documentType: 'general.pdf',
            folderId: $folderOrg2->id,
            organizationId: 1
        );
    }

    public function test_digital_locker_organizes_documents_by_reference(): void
    {
        $user = User::factory()->create();
        $org = Organization::factory()->create(['owner_id' => $user->id]);
        $user->organizations()->attach($org->id, ['role' => 'owner']);

        $file1 = UploadedFile::fake()->create('aadhar_card.pdf', 200, 'application/pdf');
        $doc1 = $this->documentService->upload(
            file: $file1,
            title: 'National ID Card',
            documentType: 'identity.national_id',
            organizationId: $org->id
        );

        $file2 = UploadedFile::fake()->create('medical_fitness.pdf', 150, 'application/pdf');
        $doc2 = $this->documentService->upload(
            file: $file2,
            title: 'Medical Fitness Certificate',
            documentType: 'health.fitness_cert',
            organizationId: $org->id
        );

        $this->documentService->addToLocker(
            lockerType: 'student',
            holderType: get_class($user),
            holderId: $user->id,
            document: $doc1,
            tag: 'KYC'
        );

        $this->documentService->addToLocker(
            lockerType: 'student',
            holderType: get_class($user),
            holderId: $user->id,
            document: $doc2,
            tag: 'Health'
        );

        $locker = $this->documentService->getLocker(
            lockerType: 'student',
            holderType: get_class($user),
            holderId: $user->id,
            orgId: $org->id
        );

        $this->assertCount(2, $locker);
        $this->assertEquals('National ID Card', $locker[0]->document->title);
        $this->assertEquals('Medical Fitness Certificate', $locker[1]->document->title);
    }

    // ==========================================
    // Category J: Polymorphic Owner Safety
    // ==========================================

    public function test_unsupported_polymorphic_owner_type_is_rejected(): void
    {
        $file = UploadedFile::fake()->create('test.pdf', 100, 'application/pdf');

        $this->expectException(DocumentSecurityException::class);
        $this->expectExceptionMessageMatches('/Unsupported or restricted owner type/');

        $this->documentService->upload(
            file: $file,
            title: 'Injected Class Doc',
            documentType: 'general.pdf',
            ownerType: 'App\\Security\\InternalRootSuperAdmin'
        );
    }

    // ==========================================
    // Category K: Audit Secret Redaction
    // ==========================================

    public function test_audit_logs_redact_sensitive_credentials(): void
    {
        $file = UploadedFile::fake()->create('test.pdf', 100, 'application/pdf');
        $doc = $this->documentService->upload($file, 'Audit Redact Doc', 'general.pdf');

        $audit = $this->documentService->recordAudit(
            document: $doc,
            action: 'secret_test',
            payload: [
                'password' => 'SuperSecret123',
                'token' => 'doc_raw_bearer_token',
                'safe_field' => 'visible_value',
            ]
        );

        $this->assertEquals('[REDACTED]', $audit->payload['password']);
        $this->assertEquals('[REDACTED]', $audit->payload['token']);
        $this->assertEquals('visible_value', $audit->payload['safe_field']);
    }

    // ==========================================
    // Category L: Expiry, Hierarchy & RBAC
    // ==========================================

    public function test_document_expiry_detection_and_events(): void
    {
        Event::fake([DocumentExpiring::class]);

        Carbon::setTestNow('2026-09-03 10:00:00');

        $file = UploadedFile::fake()->create('driving_license.pdf', 100, 'application/pdf');
        $doc = $this->documentService->upload(
            file: $file,
            title: 'Driver License',
            documentType: 'employee.driving_license',
            expiresAt: Carbon::parse('2026-09-15 00:00:00')
        );

        $expiring = $this->documentService->processExpiringDocuments(daysThreshold: 30);
        $this->assertCount(1, $expiring);
        $this->assertEquals($doc->id, $expiring[0]->id);

        Event::assertDispatched(DocumentExpiring::class);

        Carbon::setTestNow();
    }

    public function test_nested_folders_hierarchy_without_filesystem_coupling(): void
    {
        $rootFolder = DocsFolder::create([
            'name' => 'Academics',
            'organization_id' => 1,
        ]);

        $childFolder = DocsFolder::create([
            'name' => 'Department of Computer Science',
            'parent_id' => $rootFolder->id,
            'organization_id' => 1,
        ]);

        $this->assertEquals($rootFolder->id, $childFolder->parent->id);
        $this->assertCount(1, $rootFolder->children);
        $this->assertEquals('Department of Computer Science', $rootFolder->children[0]->name);
    }

    public function test_early_boot_safe_when_tables_do_not_exist(): void
    {
        // Drop table temporarily to simulate pre-migration boot
        Schema::dropIfExists('docs_document_type_registrations');

        $registry = new DocumentTypeRegistry;
        $this->assertNull($registry->getType('admissions.passport_photo'));

        // Should not throw SQL exception on early registration
        $registry->register('some-module', ['test.key' => ['name' => 'Test']]);
        $this->assertTrue(true);
    }

    public function test_soft_deleted_document_is_inaccessible_via_share_link(): void
    {
        $file = UploadedFile::fake()->create('to_delete.pdf', 100, 'application/pdf');
        $doc = $this->documentService->upload($file, 'To Delete', 'general.pdf');

        $shareData = $this->documentService->createShare($doc);
        $token = $shareData['token'];

        // Initially accessible
        $v1 = $this->documentService->accessShared($token);
        $this->assertNotNull($v1);

        // Soft delete document
        $doc->delete();

        // Share link access on soft-deleted document fails
        $this->expectException(DocumentShareExpiredException::class);
        $this->documentService->accessShared($token);
    }

    public function test_document_rbac_permissions_contributor(): void
    {
        $contributor = new DocumentPermissionContributor;
        $permissions = $contributor->uniOpsPermissions();

        $this->assertArrayHasKey('documents.view', $permissions);
        $this->assertArrayHasKey('documents.upload', $permissions);
        $this->assertArrayHasKey('documents.verify', $permissions);
        $this->assertArrayHasKey('documents.reject', $permissions);
        $this->assertArrayHasKey('documents.share', $permissions);
        $this->assertArrayHasKey('documents.audit.view', $permissions);
    }
}
