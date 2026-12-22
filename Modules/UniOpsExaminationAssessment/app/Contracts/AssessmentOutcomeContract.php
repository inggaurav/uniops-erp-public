<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Contracts;

interface AssessmentOutcomeContract
{
    public function getCourseAssessmentComponents(int $regulationId, int $courseId): array;

    public function getStudentComponentScores(int $studentId, int $courseId, int $examSessionId): array;
}
