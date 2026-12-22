<?php

namespace Modules\UniOpsStudentLifecycle\Services;

use Modules\UniOpsDocumentManagement\Models\DocsDocument;
use Modules\UniOpsStudentLifecycle\Enums\ApplicationStatus;
use Modules\UniOpsStudentLifecycle\Enums\ScoreType;
use Modules\UniOpsStudentLifecycle\Exceptions\StudentSecurityException;
use Modules\UniOpsStudentLifecycle\Exceptions\StudentValidationException;
use Modules\UniOpsStudentLifecycle\Models\StudAdmissionOffering;
use Modules\UniOpsStudentLifecycle\Models\StudAdmissionScore;
use Modules\UniOpsStudentLifecycle\Models\StudApplicant;
use Modules\UniOpsStudentLifecycle\Models\StudApplication;
use Modules\UniOpsStudentLifecycle\Models\StudApplicationDocument;

class ApplicationService
{
    public function __construct(
        protected ApplicationNumberGenerator $numberGenerator
    ) {}

    /**
     * Create an application for an applicant to a specific admission offering.
     */
    public function createApplication(
        StudApplicant $applicant,
        StudAdmissionOffering $offering,
        ?int $workspaceId = null,
        string $sourceChannel = 'PORTAL',
        array $metadata = []
    ): StudApplication {
        // Enforce tenant boundary
        if ($applicant->organization_id !== $offering->organization_id) {
            throw new StudentValidationException('Applicant and Offering belong to different organizations.');
        }

        // Check if offering and cycle are open
        if (! $offering->isOpen()) {
            throw new StudentValidationException('The selected admission offering is closed or inactive.');
        }

        $program = $offering->program;
        $appNumber = $this->numberGenerator->generate(
            $applicant->organization_id,
            $program->code
        );

        return StudApplication::create([
            'organization_id' => $applicant->organization_id,
            'workspace_id' => $workspaceId,
            'applicant_id' => $applicant->id,
            'admission_cycle_id' => $offering->admission_cycle_id,
            'admission_offering_id' => $offering->id,
            'application_number' => $appNumber,
            'status' => ApplicationStatus::DRAFT,
            'source_channel' => $sourceChannel,
            'current_stage' => 'INITIATED',
            'decision_status' => 'PENDING',
            'metadata' => $metadata,
        ]);
    }

    /**
     * Add entrance / admission score to an application.
     */
    public function addAdmissionScore(
        StudApplication $application,
        ScoreType|string $scoreType,
        string $registrationNumber,
        int $examYear,
        ?float $score = null,
        ?float $percentile = null,
        ?int $rank = null,
        ?int $categoryRank = null,
        ?int $documentId = null,
        string $verifiedStatus = 'PENDING',
        array $metadata = []
    ): StudAdmissionScore {
        if ($application->isSubmitted() && $application->status !== ApplicationStatus::UNDER_REVIEW) {
            throw new StudentValidationException('Cannot mutate scores on a finalized application.');
        }

        $typeVal = $scoreType instanceof ScoreType ? $scoreType : ScoreType::from($scoreType);

        if ($percentile !== null && ($percentile < 0 || $percentile > 100)) {
            throw new StudentValidationException('Percentile must be between 0 and 100.');
        }

        return StudAdmissionScore::create([
            'application_id' => $application->id,
            'score_type' => $typeVal,
            'registration_number' => $registrationNumber,
            'score' => $score,
            'percentile' => $percentile,
            'rank' => $rank,
            'category_rank' => $categoryRank,
            'exam_year' => $examYear,
            'document_id' => $documentId,
            'verified_status' => $verifiedStatus,
            'metadata' => $metadata,
        ]);
    }

    /**
     * Attach a document (from Module 18) to the application.
     */
    public function attachDocument(
        StudApplication $application,
        string $documentTypeKey,
        int $documentId,
        array $metadata = []
    ): StudApplicationDocument {
        // Enforce Module 18 tenant and owner check
        $doc = DocsDocument::find($documentId);
        if (! $doc) {
            throw new StudentValidationException('Referenced document does not exist.');
        }

        if ($doc->organization_id !== $application->organization_id) {
            throw new StudentSecurityException('Referenced document belongs to another organization.');
        }

        if ($doc->owner_type === 'applicant' && (int) $doc->owner_id !== (int) $application->applicant_id) {
            throw new StudentSecurityException('Referenced document does not belong to this applicant.');
        }

        return StudApplicationDocument::updateOrCreate(
            [
                'application_id' => $application->id,
                'document_type_key' => $documentTypeKey,
            ],
            [
                'document_id' => $doc->id,
                'verified_status' => $doc->status === 'VERIFIED' ? 'VERIFIED' : 'PENDING',
                'metadata' => $metadata,
            ]
        );
    }

    /**
     * Mark application document as verified or rejected.
     */
    public function verifyDocument(
        StudApplication $application,
        int $documentId,
        int $verifiedBy,
        bool $isApproved = true,
        ?string $rejectionReason = null
    ): StudApplicationDocument {
        $appDoc = StudApplicationDocument::where('application_id', $application->id)
            ->where('document_id', $documentId)
            ->firstOrFail();

        $appDoc->update([
            'verified_status' => $isApproved ? 'VERIFIED' : 'REJECTED',
            'verified_by' => $verifiedBy,
            'verified_at' => now(),
            'rejection_reason' => $isApproved ? null : $rejectionReason,
        ]);

        return $appDoc->fresh();
    }
}
