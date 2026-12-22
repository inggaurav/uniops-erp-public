<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Services;

use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsTimetableScheduling\Enums\StudentGroupType;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableSecurityException;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableValidationException;
use Modules\UniOpsTimetableScheduling\Models\TtStudentGroup;

class StudentGroupService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(int $organizationId, int $campusId, array $data): TtStudentGroup
    {
        $campus = Campus::query()->find($campusId);
        if (! $campus || (int) $campus->organization_id !== $organizationId) {
            throw new TimetableSecurityException('Campus does not belong to the authenticated organization.');
        }

        $parentGroupId = isset($data['parent_group_id']) ? (int) $data['parent_group_id'] : null;
        if ($parentGroupId) {
            $parent = TtStudentGroup::query()->find($parentGroupId);
            if (! $parent || (int) $parent->organization_id !== $organizationId) {
                throw new TimetableSecurityException('Parent group belongs to a foreign organization.');
            }
            if ((int) $parent->campus_id !== $campusId) {
                throw new TimetableValidationException('Parent group belongs to a different campus.');
            }
        }

        $groupType = $data['group_type'] ?? StudentGroupType::SECTION->value;
        if (is_string($groupType)) {
            $groupType = StudentGroupType::from($groupType);
        }

        return TtStudentGroup::query()->create([
            'organization_id' => $organizationId,
            'campus_id' => $campusId,
            'program_id' => $data['program_id'] ?? null,
            'program_offering_id' => $data['program_offering_id'] ?? null,
            'regulation_id' => $data['regulation_id'] ?? null,
            'regulation_term_id' => $data['regulation_term_id'] ?? null,
            'scheduling_period_id' => $data['scheduling_period_id'] ?? null,
            'parent_group_id' => $parentGroupId,
            'group_type' => $groupType,
            'code' => $data['code'],
            'name' => $data['name'],
            'expected_strength' => (int) ($data['expected_strength'] ?? 0),
            'metadata' => $data['metadata'] ?? null,
        ]);
    }

    /**
     * Set or update parent group, rejecting self-parenting and cycles.
     */
    public function setParentGroup(TtStudentGroup $group, ?int $newParentId): TtStudentGroup
    {
        if ($newParentId === null) {
            $group->parent_group_id = null;
            $group->save();

            return $group;
        }

        if ($newParentId === $group->id) {
            throw new TimetableValidationException('A student group cannot be its own parent.');
        }

        $newParent = TtStudentGroup::query()->find($newParentId);
        if (! $newParent || (int) $newParent->organization_id !== (int) $group->organization_id) {
            throw new TimetableSecurityException('Parent group belongs to a foreign organization.');
        }

        // Cycle check: ensure $group is not an ancestor of $newParent
        $current = $newParent;
        while ($current) {
            if ($current->id === $group->id) {
                throw new TimetableValidationException('Cyclic parent relationship detected.');
            }
            $current = $current->parentGroup;
        }

        $group->parent_group_id = $newParentId;
        $group->save();

        return $group;
    }
}
