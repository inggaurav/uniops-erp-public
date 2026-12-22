<?php

namespace Modules\UniOpsStudentLifecycle\Services;

use Illuminate\Support\Facades\DB;
use Modules\UniOpsStudentLifecycle\Enums\ApplicationStatus;
use Modules\UniOpsStudentLifecycle\Enums\ReviewDecision;
use Modules\UniOpsStudentLifecycle\Events\ApplicationStatusChanged;
use Modules\UniOpsStudentLifecycle\Events\ApplicationSubmitted;
use Modules\UniOpsStudentLifecycle\Events\DocumentPending;
use Modules\UniOpsStudentLifecycle\Exceptions\ApplicationLifecycleException;
use Modules\UniOpsStudentLifecycle\Exceptions\StudentValidationException;
use Modules\UniOpsStudentLifecycle\Models\StudApplication;
use Modules\UniOpsStudentLifecycle\Models\StudApplicationReview;

class ApplicationLifecycleService
{
    public function __construct(
        protected ApplicationDocumentRequirementService $documentRequirementService,
        protected EligibilityEvaluationService $eligibilityService
    ) {}

    /**
     * Submit a draft application.
     */
    public function submit(StudApplication $application): StudApplication
    {
        if ($application->status !== ApplicationStatus::DRAFT) {
            throw new ApplicationLifecycleException("Cannot submit application with status [{$application->status->value}].");
        }

        // Validate cycle and offering open
        if (! $application->offering->isOpen()) {
            throw new StudentValidationException('Admission cycle or offering has closed.');
        }

        // Validate required submission documents
        $missingDocs = $this->documentRequirementService->getMissingDocuments($application, 'SUBMISSION');
        if (! empty($missingDocs)) {
            event(new DocumentPending($application, array_column($missingDocs, 'key')));
            throw new StudentValidationException('Cannot submit application: required documents are missing or invalid.');
        }

        $prevStatus = $application->status;
        $application->update([
            'status' => ApplicationStatus::SUBMITTED,
            'submitted_at' => now(),
            'current_stage' => 'SUBMITTED',
        ]);

        event(new ApplicationSubmitted($application));
        event(new ApplicationStatusChanged($application, $prevStatus, ApplicationStatus::SUBMITTED));

        return $application->fresh();
    }

    /**
     * Add a review decision to an application.
     */
    public function review(
        StudApplication $application,
        int $reviewerId,
        ReviewDecision|string $decision,
        string $stage = 'REVIEW',
        ?float $score = null,
        ?string $notes = null,
        array $metadata = []
    ): StudApplicationReview {
        $decisionVal = $decision instanceof ReviewDecision ? $decision : ReviewDecision::from($decision);

        return DB::transaction(function () use ($application, $reviewerId, $decisionVal, $stage, $score, $notes, $metadata) {
            $review = StudApplicationReview::create([
                'application_id' => $application->id,
                'reviewer_id' => $reviewerId,
                'stage' => $stage,
                'decision' => $decisionVal,
                'score' => $score,
                'notes' => $notes,
                'metadata' => $metadata,
                'reviewed_at' => now(),
            ]);

            $prevStatus = $application->status;
            $newStatus = match ($decisionVal) {
                ReviewDecision::APPROVE, ReviewDecision::ELIGIBLE => ApplicationStatus::ELIGIBLE,
                ReviewDecision::REJECT, ReviewDecision::INELIGIBLE => ApplicationStatus::REJECTED,
                ReviewDecision::RETURN_FOR_INFORMATION => ApplicationStatus::DOCUMENT_PENDING,
                ReviewDecision::MANUAL_REVIEW => ApplicationStatus::UNDER_REVIEW,
            };

            $application->update([
                'status' => $newStatus,
                'current_stage' => $stage,
                'decision_status' => $decisionVal->value,
            ]);

            if ($prevStatus !== $newStatus) {
                event(new ApplicationStatusChanged($application, $prevStatus, $newStatus));
            }

            return $review;
        });
    }

    /**
     * Automated eligibility evaluation.
     */
    public function evaluateEligibility(StudApplication $application): array
    {
        $result = $this->eligibilityService->evaluate($application);

        $prevStatus = $application->status;
        $newStatus = match ($result['decision']) {
            ReviewDecision::ELIGIBLE => ApplicationStatus::ELIGIBLE,
            ReviewDecision::INELIGIBLE => ApplicationStatus::INELIGIBLE,
            default => ApplicationStatus::UNDER_REVIEW,
        };

        $application->update([
            'status' => $newStatus,
            'decision_status' => $result['decision']->value,
        ]);

        if ($prevStatus !== $newStatus) {
            event(new ApplicationStatusChanged($application, $prevStatus, $newStatus));
        }

        return $result;
    }

    /**
     * Withdraw an application before student conversion.
     */
    public function withdraw(StudApplication $application, ?string $reason = null): StudApplication
    {
        if ($application->status === ApplicationStatus::CONVERTED_TO_STUDENT) {
            throw new ApplicationLifecycleException('Cannot withdraw application that has already been converted to a student.');
        }

        $prevStatus = $application->status;
        $meta = $application->metadata ?? [];
        if ($reason) {
            $meta['withdrawal_reason'] = $reason;
        }

        $application->update([
            'status' => ApplicationStatus::WITHDRAWN,
            'metadata' => $meta,
        ]);

        event(new ApplicationStatusChanged($application, $prevStatus, ApplicationStatus::WITHDRAWN));

        return $application->fresh();
    }

    /**
     * Cancel an application.
     */
    public function cancel(StudApplication $application, ?string $reason = null): StudApplication
    {
        if ($application->status === ApplicationStatus::CONVERTED_TO_STUDENT) {
            throw new ApplicationLifecycleException('Cannot cancel application that has already been converted to a student.');
        }

        $prevStatus = $application->status;
        $meta = $application->metadata ?? [];
        if ($reason) {
            $meta['cancellation_reason'] = $reason;
        }

        $application->update([
            'status' => ApplicationStatus::CANCELLED,
            'metadata' => $meta,
        ]);

        event(new ApplicationStatusChanged($application, $prevStatus, ApplicationStatus::CANCELLED));

        return $application->fresh();
    }
}
