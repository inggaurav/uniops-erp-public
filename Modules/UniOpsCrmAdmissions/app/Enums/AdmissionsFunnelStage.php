<?php

declare(strict_types=1);

namespace Modules\UniOpsCrmAdmissions\Enums;

enum AdmissionsFunnelStage: string
{
    case ENQUIRY = 'ENQUIRY';
    case APPLICATION_STARTED = 'APPLICATION_STARTED';
    case APPLICATION_SUBMITTED = 'APPLICATION_SUBMITTED';
    case DOCUMENT_VERIFICATION = 'DOCUMENT_VERIFICATION';
    case ELIGIBILITY_APPROVED = 'ELIGIBILITY_APPROVED';
    case OFFER_ISSUED = 'OFFER_ISSUED';
    case OFFER_ACCEPTED = 'OFFER_ACCEPTED';
    case ENROLLED = 'ENROLLED';
    case REJECTED = 'REJECTED';
    case WITHDRAWN = 'WITHDRAWN';
    case LOST = 'LOST';

    public function isTerminal(): bool
    {
        return in_array($this, [
            self::ENROLLED,
            self::REJECTED,
            self::WITHDRAWN,
            self::LOST,
        ], true);
    }

    /**
     * @return array<self>
     */
    public function allowedNextStages(): array
    {
        return match ($this) {
            self::ENQUIRY => [
                self::APPLICATION_STARTED,
                self::LOST,
            ],
            self::APPLICATION_STARTED => [
                self::APPLICATION_SUBMITTED,
                self::WITHDRAWN,
                self::LOST,
            ],
            self::APPLICATION_SUBMITTED => [
                self::DOCUMENT_VERIFICATION,
                self::REJECTED,
                self::WITHDRAWN,
                self::LOST,
            ],
            self::DOCUMENT_VERIFICATION => [
                self::ELIGIBILITY_APPROVED,
                self::REJECTED,
                self::WITHDRAWN,
                self::LOST,
            ],
            self::ELIGIBILITY_APPROVED => [
                self::OFFER_ISSUED,
                self::REJECTED,
                self::WITHDRAWN,
                self::LOST,
            ],
            self::OFFER_ISSUED => [
                self::OFFER_ACCEPTED,
                self::REJECTED,
                self::WITHDRAWN,
                self::LOST,
            ],
            self::OFFER_ACCEPTED => [
                self::ENROLLED,
                self::WITHDRAWN,
                self::LOST,
            ],
            self::ENROLLED, self::REJECTED, self::WITHDRAWN, self::LOST => [],
        };
    }
}
