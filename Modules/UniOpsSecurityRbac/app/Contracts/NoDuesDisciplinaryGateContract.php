<?php

namespace Modules\UniOpsSecurityRbac\Contracts;

interface NoDuesDisciplinaryGateContract
{
    /**
     * Determine whether a student has active disciplinary holds or is cleared.
     *
     * @param  array<string, mixed>  $context
     * @return bool True if disciplinary clearance is granted, false if blocked by active sanction.
     */
    public function isDisciplinaryCleared(int|object $student, array $context = []): bool;

    /**
     * Get active disciplinary flags/reasons for a student if any.
     *
     * @return array<int, string>
     */
    public function getActiveDisciplinaryHolds(int|object $student): array;
}
