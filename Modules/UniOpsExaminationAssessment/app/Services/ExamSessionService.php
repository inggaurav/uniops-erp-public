<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Services;

use Modules\UniOpsCurriculumRegulation\Models\CurrCourse;
use Modules\UniOpsExaminationAssessment\Enums\CourseExamStatus;
use Modules\UniOpsExaminationAssessment\Enums\ExamSessionStatus;
use Modules\UniOpsExaminationAssessment\Enums\ExamSessionType;
use Modules\UniOpsExaminationAssessment\Exceptions\ExamSessionFinalizedException;
use Modules\UniOpsExaminationAssessment\Models\ExamAssessmentScheme;
use Modules\UniOpsExaminationAssessment\Models\ExamCourseExam;
use Modules\UniOpsExaminationAssessment\Models\ExamExamSession;

class ExamSessionService
{
    public function createSession(int $organizationId, array $data): ExamExamSession
    {
        $sessionType = isset($data['session_type']) && $data['session_type'] instanceof ExamSessionType
            ? $data['session_type']
            : ExamSessionType::from(strtoupper((string) ($data['session_type'] ?? 'REGULAR')));

        return ExamExamSession::create([
            'organization_id' => $organizationId,
            'campus_id' => (int) $data['campus_id'],
            'academic_year' => (string) $data['academic_year'],
            'session_code' => (string) $data['session_code'],
            'session_name' => (string) $data['session_name'],
            'session_type' => $sessionType,
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'registration_start_date' => $data['registration_start_date'] ?? null,
            'registration_end_date' => $data['registration_end_date'] ?? null,
            'status' => ExamSessionStatus::DRAFT,
            'created_by' => $data['created_by'] ?? null,
            'metadata' => $data['metadata'] ?? null,
        ]);
    }

    public function updateSessionStatus(ExamExamSession $session, ExamSessionStatus $status, ?int $userId = null): ExamExamSession
    {
        $payload = [
            'status' => $status,
        ];

        if ($status === ExamSessionStatus::FINALIZED) {
            $payload['finalized_at'] = now();
            $payload['finalized_by'] = $userId;
        } elseif ($status === ExamSessionStatus::PUBLISHED) {
            $payload['published_at'] = now();
            $payload['published_by'] = $userId;
        }

        $session->update($payload);

        return $session;
    }

    public function addCourseExam(ExamExamSession $session, array $data): ExamCourseExam
    {
        if ($session->status === ExamSessionStatus::FINALIZED || $session->status === ExamSessionStatus::PUBLISHED) {
            throw new ExamSessionFinalizedException('Cannot schedule exams in a finalized or published exam session.');
        }

        $evaluatorIds = $data['evaluator_ids'] ?? [];
        $evaluatorUserId = ! empty($evaluatorIds) ? (int) $evaluatorIds[0] : ($data['evaluator_user_id'] ?? null);

        $regulationId = $data['regulation_id'] ?? null;
        if (! $regulationId && ! empty($data['course_id'])) {
            $c = CurrCourse::find($data['course_id']);
            $regulationId = $c?->regulation_id;
        }
        if (! $regulationId && ! empty($data['assessment_scheme_id'])) {
            $sch = ExamAssessmentScheme::find($data['assessment_scheme_id']);
            $regulationId = $sch?->regulation_id;
        }

        $courseExam = ExamCourseExam::create([
            'organization_id' => $session->organization_id,
            'campus_id' => $session->campus_id,
            'exam_session_id' => $session->id,
            'course_id' => (int) $data['course_id'],
            'course_delivery_id' => $data['course_delivery_id'] ?? null,
            'regulation_id' => $regulationId,
            'regulation_term_id' => $data['regulation_term_id'] ?? null,
            'assessment_scheme_id' => $data['assessment_scheme_id'] ?? null,
            'exam_date' => $data['exam_date'],
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'],
            'room_id' => $data['room_id'] ?? null,
            'max_marks' => $data['max_marks'] ?? 100.00,
            'status' => CourseExamStatus::SCHEDULED,
            'evaluator_user_id' => $evaluatorUserId,
            'metadata' => ['evaluator_ids' => $evaluatorIds],
        ]);

        return $courseExam;
    }

    public function assignEvaluators(ExamCourseExam $courseExam, array $evaluatorIds): ExamCourseExam
    {
        $courseExam->evaluator_ids = $evaluatorIds;
        $courseExam->save();

        return $courseExam;
    }
}
