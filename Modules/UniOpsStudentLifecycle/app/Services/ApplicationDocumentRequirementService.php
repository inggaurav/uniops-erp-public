<?php

namespace Modules\UniOpsStudentLifecycle\Services;

use Modules\UniOpsDocumentManagement\Models\DocsDocument;
use Modules\UniOpsStudentLifecycle\Models\StudApplication;

class ApplicationDocumentRequirementService
{
    /**
     * Get missing required document type keys for the specified lifecycle gate.
     * Gates: 'SUBMISSION', 'OFFER', 'ENROLMENT'
     */
    public function getMissingDocuments(StudApplication $application, string $gate = 'SUBMISSION'): array
    {
        $application->load(['offering.documentRequirements', 'documents.document']);

        $requirements = $application->offering?->documentRequirements ?? collect();

        $gatedRequirements = match ($gate) {
            'SUBMISSION' => $requirements->where('required_before_submission', true),
            'OFFER' => $requirements->where('required_before_offer', true),
            'ENROLMENT' => $requirements->where('required_before_enrolment', true),
            default => $requirements->where('required', true),
        };

        $missing = [];

        foreach ($gatedRequirements as $req) {
            $attachedDoc = $application->documents
                ->where('document_type_key', $req->document_type_key)
                ->first();

            if (! $attachedDoc || ! $attachedDoc->document) {
                $missing[] = [
                    'key' => $req->document_type_key,
                    'reason' => 'Document not uploaded.',
                ];

                continue;
            }

            /** @var DocsDocument $doc */
            $doc = $attachedDoc->document;

            // Check if infected
            $isInfected = $doc->is_infected
                || $doc->scan_status === 'INFECTED'
                || ($doc->metadata['is_infected'] ?? false) === true
                || ($doc->currentVersion?->is_infected ?? false)
                || ($doc->currentVersion?->scan_status === 'INFECTED');

            if ($isInfected) {
                $missing[] = [
                    'key' => $req->document_type_key,
                    'reason' => 'Document file is flagged as infected / malicious.',
                ];

                continue;
            }

            // Check verification requirement
            if ($req->verification_required && $attachedDoc->verified_status !== 'VERIFIED' && $doc->status !== 'VERIFIED') {
                $missing[] = [
                    'key' => $req->document_type_key,
                    'reason' => 'Document requires formal verification before proceeding.',
                ];

                continue;
            }

            // Check expiry requirement
            if ($req->expiry_required && $doc->isExpired()) {
                $missing[] = [
                    'key' => $req->document_type_key,
                    'reason' => 'Document has expired.',
                ];

                continue;
            }
        }

        return $missing;
    }

    public function canSubmit(StudApplication $application): bool
    {
        return empty($this->getMissingDocuments($application, 'SUBMISSION'));
    }

    public function canOfferAdmission(StudApplication $application): bool
    {
        return empty($this->getMissingDocuments($application, 'OFFER'));
    }

    public function canConvertToStudent(StudApplication $application): bool
    {
        return empty($this->getMissingDocuments($application, 'ENROLMENT'));
    }
}
