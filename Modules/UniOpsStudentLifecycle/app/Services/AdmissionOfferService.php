<?php

namespace Modules\UniOpsStudentLifecycle\Services;

use Illuminate\Support\Facades\DB;
use Modules\UniOpsCurriculumRegulation\Exceptions\CurriculumNotFoundException;
use Modules\UniOpsCurriculumRegulation\Exceptions\CurriculumValidationException;
use Modules\UniOpsCurriculumRegulation\Services\RegulationResolutionService;
use Modules\UniOpsStudentLifecycle\Enums\AdmissionOfferStatus;
use Modules\UniOpsStudentLifecycle\Enums\ApplicationStatus;
use Modules\UniOpsStudentLifecycle\Events\AdmissionOfferAccepted;
use Modules\UniOpsStudentLifecycle\Events\AdmissionOfferIssued;
use Modules\UniOpsStudentLifecycle\Events\ApplicationStatusChanged;
use Modules\UniOpsStudentLifecycle\Exceptions\OfferAcceptanceException;
use Modules\UniOpsStudentLifecycle\Exceptions\StudentValidationException;
use Modules\UniOpsStudentLifecycle\Models\StudAdmissionOffer;
use Modules\UniOpsStudentLifecycle\Models\StudApplication;

class AdmissionOfferService
{
    public function __construct(
        protected OfferNumberGenerator $numberGenerator,
        protected RegulationResolutionService $regulationResolver,
        protected ApplicationDocumentRequirementService $documentRequirementService
    ) {}

    /**
     * Issue an admission offer binding the deterministic regulation.
     */
    public function issueOffer(
        StudApplication $application,
        int $issuedBy,
        ?\DateTimeInterface $expiresAt = null,
        ?string $conditions = null,
        array $metadata = []
    ): StudAdmissionOffer {
        $application->loadMissing(['offering.program', 'offering.programOffering', 'cycle']);

        if (! $this->documentRequirementService->canOfferAdmission($application)) {
            throw new StudentValidationException('Cannot issue admission offer: required verification documents missing or unverified.');
        }

        $offering = $application->offering;
        $program = $offering->program;

        // Parse admission context year from cycle academic year (e.g., '2026-2027' -> 2026)
        $year = (int) date('Y');
        if ($application->cycle && preg_match('/(\d{4})/', $application->cycle->academic_year, $matches)) {
            $year = (int) $matches[1];
        }

        // Authoritative regulation resolution at offer issuance time
        try {
            $regulation = $this->regulationResolver->resolveForAdmission($program, $year);
        } catch (CurriculumNotFoundException $e) {
            throw new StudentValidationException("Cannot issue admission offer: No active curriculum regulation found for programme [{$program->code}] and year [{$year}].");
        } catch (CurriculumValidationException $e) {
            throw new StudentValidationException("Cannot issue admission offer: Ambiguous/overlapping active curriculum regulations found for programme [{$program->code}].");
        }

        return DB::transaction(function () use ($application, $offering, $program, $regulation, $issuedBy, $expiresAt, $conditions, $metadata, $year) {
            $offerNumber = $this->numberGenerator->generate($application->organization_id, $year);

            $offer = StudAdmissionOffer::create([
                'organization_id' => $application->organization_id,
                'application_id' => $application->id,
                'offer_number' => $offerNumber,
                'program_id' => $program->id,
                'program_offering_id' => $offering->program_offering_id,
                'regulation_id' => $regulation->id,
                'offered_at' => now(),
                'expires_at' => $expiresAt,
                'status' => AdmissionOfferStatus::ISSUED,
                'issued_by' => $issuedBy,
                'conditions' => $conditions,
                'metadata' => $metadata,
            ]);

            $prevStatus = $application->status;
            $application->update([
                'status' => ApplicationStatus::OFFERED,
                'decision_status' => 'OFFERED',
            ]);

            event(new AdmissionOfferIssued($offer));
            event(new ApplicationStatusChanged($application, $prevStatus, ApplicationStatus::OFFERED));

            return $offer;
        });
    }

    /**
     * Accept an issued admission offer. Idempotent.
     */
    public function acceptOffer(StudAdmissionOffer $offer): StudAdmissionOffer
    {
        if ($offer->status === AdmissionOfferStatus::ACCEPTED) {
            return $offer;
        }

        if ($offer->isExpired()) {
            throw new OfferAcceptanceException('Cannot accept expired admission offer.');
        }

        if ($offer->status !== AdmissionOfferStatus::ISSUED) {
            throw new OfferAcceptanceException("Cannot accept admission offer with status [{$offer->status->value}].");
        }

        return DB::transaction(function () use ($offer) {
            $offer->update([
                'status' => AdmissionOfferStatus::ACCEPTED,
                'accepted_at' => now(),
            ]);

            $app = $offer->application;
            $prevStatus = $app->status;
            $app->update([
                'status' => ApplicationStatus::ACCEPTED,
                'decision_status' => 'ACCEPTED',
            ]);

            event(new AdmissionOfferAccepted($offer));
            if ($prevStatus !== ApplicationStatus::ACCEPTED) {
                event(new ApplicationStatusChanged($app, $prevStatus, ApplicationStatus::ACCEPTED));
            }

            return $offer->fresh();
        });
    }

    /**
     * Decline an admission offer.
     */
    public function declineOffer(StudAdmissionOffer $offer, ?string $reason = null): StudAdmissionOffer
    {
        if ($offer->status !== AdmissionOfferStatus::ISSUED) {
            throw new OfferAcceptanceException("Cannot decline admission offer with status [{$offer->status->value}].");
        }

        return DB::transaction(function () use ($offer, $reason) {
            $meta = $offer->metadata ?? [];
            if ($reason) {
                $meta['decline_reason'] = $reason;
            }

            $offer->update([
                'status' => AdmissionOfferStatus::DECLINED,
                'declined_at' => now(),
                'metadata' => $meta,
            ]);

            $app = $offer->application;
            $prevStatus = $app->status;
            $app->update([
                'status' => ApplicationStatus::REJECTED,
                'decision_status' => 'OFFER_DECLINED',
            ]);

            event(new ApplicationStatusChanged($app, $prevStatus, ApplicationStatus::REJECTED));

            return $offer->fresh();
        });
    }

    /**
     * Cancel an issued admission offer.
     */
    public function cancelOffer(StudAdmissionOffer $offer, ?string $reason = null): StudAdmissionOffer
    {
        return DB::transaction(function () use ($offer, $reason) {
            $meta = $offer->metadata ?? [];
            if ($reason) {
                $meta['cancellation_reason'] = $reason;
            }

            $offer->update([
                'status' => AdmissionOfferStatus::CANCELLED,
                'metadata' => $meta,
            ]);

            $app = $offer->application;
            $prevStatus = $app->status;
            $app->update([
                'status' => ApplicationStatus::CANCELLED,
                'decision_status' => 'OFFER_CANCELLED',
            ]);

            event(new ApplicationStatusChanged($app, $prevStatus, ApplicationStatus::CANCELLED));

            return $offer->fresh();
        });
    }
}
