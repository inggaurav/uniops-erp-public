<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Contracts;

interface FinalizedCourseResultContract
{
    public function getFinalizedResultForStudent(int $organizationId, int $studentId, int $courseId): ?array;

    public function getStudentCumulativeCourseResults(int $organizationId, int $studentId): array;

    public function isCourseCompleted(int $organizationId, int $studentId, int $courseId): bool;
}
