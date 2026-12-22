<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MarkCorrectionApproved
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly int $markCorrectionId,
        public readonly int $approvedByUserId,
        public readonly float $oldScore,
        public readonly float $newScore
    ) {}
}
