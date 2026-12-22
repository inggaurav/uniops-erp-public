<?php

namespace Modules\UniOpsSecurityRbac\Services;

use Modules\UniOpsSecurityRbac\Contracts\NoDuesDisciplinaryGateContract;

class NoDuesDisciplinaryContributor implements NoDuesDisciplinaryGateContract
{
    /**
     * Determine whether a student has active disciplinary holds or is cleared.
     */
    public function isDisciplinaryCleared(int|object $student, array $context = []): bool
    {
        $holds = $this->getActiveDisciplinaryHolds($student);

        return empty($holds);
    }

    /**
     * Get active disciplinary flags/reasons for a student if any.
     */
    public function getActiveDisciplinaryHolds(int|object $student): array
    {
        // Check if student object has active disciplinary records
        if (is_object($student)) {
            if (isset($student->has_disciplinary_hold) && $student->has_disciplinary_hold) {
                return ['Active Disciplinary Sanction / Suspension'];
            }
            if (isset($student->disciplinary_status) && in_array(strtolower((string) $student->disciplinary_status), ['suspended', 'hold', 'penalized'], true)) {
                return ["Disciplinary Hold: {$student->disciplinary_status}"];
            }
        }

        return [];
    }
}
