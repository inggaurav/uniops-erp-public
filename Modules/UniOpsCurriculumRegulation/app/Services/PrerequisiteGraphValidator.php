<?php

namespace Modules\UniOpsCurriculumRegulation\Services;

use Modules\UniOpsCurriculumRegulation\Exceptions\CurriculumValidationException;
use Modules\UniOpsCurriculumRegulation\Exceptions\PrerequisiteCycleException;
use Modules\UniOpsCurriculumRegulation\Models\CurrCourse;
use Modules\UniOpsCurriculumRegulation\Models\CurrCoursePrerequisite;

class PrerequisiteGraphValidator
{
    /**
     * Validate that adding a prerequisite does not create a cycle or cross-regulation violation.
     *
     * @throws PrerequisiteCycleException|CurriculumValidationException
     */
    public function assertNoCycle(CurrCourse $course, CurrCourse $prerequisiteCourse): void
    {
        // 1. Self cycle
        if ($course->id === $prerequisiteCourse->id) {
            throw new PrerequisiteCycleException("Course [{$course->code}] cannot have itself as a prerequisite.");
        }

        // 2. Tenant boundary
        $courseOrg = $course->regulation?->organization_id;
        $prereqOrg = $prerequisiteCourse->regulation?->organization_id;
        if ($courseOrg !== null && $prereqOrg !== null && (int) $courseOrg !== (int) $prereqOrg) {
            throw new CurriculumValidationException('Course and prerequisite must belong to the same organization.');
        }

        // 3. Regulation boundary
        if ($course->regulation_id !== $prerequisiteCourse->regulation_id) {
            throw new CurriculumValidationException(
                "Course [{$course->code}] in regulation [{$course->regulation_id}] cannot have prerequisite [{$prerequisiteCourse->code}] from a different regulation [{$prerequisiteCourse->regulation_id}]."
            );
        }

        // 4. Cycle Detection using DFS
        // We want to add an edge: course -> prerequisiteCourse (i.e. to take $course, one must first take $prerequisiteCourse).
        // A cycle occurs if $course is already reachable from $prerequisiteCourse by following existing prerequisite edges.
        $visited = [];
        if ($this->isReachable(startCourseId: $prerequisiteCourse->id, targetCourseId: $course->id, visited: $visited)) {
            throw new PrerequisiteCycleException(
                "Adding prerequisite [{$prerequisiteCourse->code}] to [{$course->code}] creates a circular prerequisite dependency."
            );
        }
    }

    protected function isReachable(int $startCourseId, int $targetCourseId, array &$visited): bool
    {
        if ($startCourseId === $targetCourseId) {
            return true;
        }

        if (isset($visited[$startCourseId])) {
            return false;
        }

        $visited[$startCourseId] = true;

        $prereqs = CurrCoursePrerequisite::where('course_id', $startCourseId)->pluck('prerequisite_course_id');

        foreach ($prereqs as $nextId) {
            if ($this->isReachable((int) $nextId, $targetCourseId, $visited)) {
                return true;
            }
        }

        return false;
    }
}
