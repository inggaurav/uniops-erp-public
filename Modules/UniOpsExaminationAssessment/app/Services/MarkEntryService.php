<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Services;

use Illuminate\Support\Facades\DB;
use Modules\UniOpsExaminationAssessment\Contracts\InternalMarksSubmittedGate;
use Modules\UniOpsExaminationAssessment\Enums\CourseExamStatus;
use Modules\UniOpsExaminationAssessment\Enums\ExamSpecialStatus;
use Modules\UniOpsExaminationAssessment\Enums\MarkEntryStatus;
use Modules\UniOpsExaminationAssessment\Events\AssessmentMarksFinalized;
use Modules\UniOpsExaminationAssessment\Events\AssessmentMarksSubmitted;
use Modules\UniOpsExaminationAssessment\Exceptions\InvalidMarkException;
use Modules\UniOpsExaminationAssessment\Exceptions\MarkEntryFinalizedException;
use Modules\UniOpsExaminationAssessment\Models\ExamAssessmentComponent;
use Modules\UniOpsExaminationAssessment\Models\ExamCourseExam;
use Modules\UniOpsExaminationAssessment\Models\ExamMarkEntry;
use Modules\UniOpsExaminationAssessment\Models\ExamStudentRegistration;

class MarkEntryService implements InternalMarksSubmittedGate
{
    public function areInternalMarksSubmitted(int $organizationId, int $studentId, int $termId): bool
    {
        $regs = ExamStudentRegistration::where('organization_id', $organizationId)
            ->where('student_id', $studentId)
            ->where('regulation_term_id', $termId)
            ->pluck('id');

        if ($regs->isEmpty()) {
            return true;
        }

        $pending = ExamMarkEntry::whereIn('student_registration_id', $regs)
            ->where('entry_status', MarkEntryStatus::DRAFT)
            ->exists();

        return ! $pending;
    }

    public function getRosterWithMarks(ExamCourseExam $courseExam): array
    {
        $registrations = ExamStudentRegistration::where('course_exam_id', $courseExam->id)
            ->with(['student', 'markEntries'])
            ->get();

        $roster = [];
        foreach ($registrations as $reg) {
            $marksMap = [];
            foreach ($reg->markEntries as $m) {
                $marksMap[$m->assessment_component_id] = [
                    'id' => $m->id,
                    'raw_marks' => $m->raw_score !== null ? (float) $m->raw_score : null,
                    'marks_obtained' => $m->final_score !== null ? (float) $m->final_score : null,
                    'special_status' => $m->special_status?->value,
                    'status' => $m->entry_status?->value,
                    'lock_version' => $m->lock_version,
                ];
            }

            $roster[] = [
                'registration_id' => $reg->id,
                'student_id' => $reg->student_id,
                'student_name' => $reg->student ? "{$reg->student->first_name} {$reg->student->last_name}" : "Student #{$reg->student_id}",
                'anonymous_roll_number' => $reg->anonymous_roll_number,
                'marks' => $marksMap,
            ];
        }

        return $roster;
    }

    public function saveDraftMarks(
        ExamCourseExam|int $courseExam,
        array $entries,
        int $evaluatorUserId,
        ?int $componentId = null
    ): array {
        return $this->saveMarksInternal($courseExam, $entries, $evaluatorUserId, MarkEntryStatus::DRAFT, $componentId);
    }

    public function submitMarksRoster(
        ExamCourseExam|int $courseExam,
        int $evaluatorUserId,
        ?int $componentId = null
    ): int {
        $exam = $courseExam instanceof ExamCourseExam ? $courseExam : ExamCourseExam::findOrFail($courseExam);

        return DB::transaction(function () use ($exam, $evaluatorUserId, $componentId) {
            $query = ExamMarkEntry::where('course_exam_id', $exam->id);
            if ($componentId) {
                $query->where('assessment_component_id', $componentId);
            }

            $count = $query->update([
                'entry_status' => MarkEntryStatus::SUBMITTED,
                'submitted_at' => now(),
            ]);

            $exam->update(['status' => CourseExamStatus::EVALUATING]);
            AssessmentMarksSubmitted::dispatch($exam->id, $componentId ?? 0, $evaluatorUserId, $count);

            return $count;
        });
    }

    public function finalizeMarksRoster(
        ExamCourseExam|int $courseExam,
        int $userId
    ): int {
        $exam = $courseExam instanceof ExamCourseExam ? $courseExam : ExamCourseExam::findOrFail($courseExam);

        return DB::transaction(function () use ($exam, $userId) {
            $lockedExam = ExamCourseExam::where('id', $exam->id)->lockForUpdate()->firstOrFail();

            if ($lockedExam->status === CourseExamStatus::FINALIZED) {
                throw new MarkEntryFinalizedException('Course exam marks are already finalized.');
            }

            $count = ExamMarkEntry::where('course_exam_id', $lockedExam->id)->update([
                'entry_status' => MarkEntryStatus::FINALIZED,
                'finalized_at' => now(),
                'verified_by_user_id' => $userId,
            ]);

            $lockedExam->update([
                'status' => CourseExamStatus::FINALIZED,
                'lock_version' => $lockedExam->lock_version + 1,
            ]);

            AssessmentMarksFinalized::dispatch($lockedExam->id, $userId);

            return $count;
        });
    }

    protected function saveMarksInternal(
        ExamCourseExam|int $courseExam,
        array $entries,
        int $evaluatorUserId,
        MarkEntryStatus $targetStatus,
        ?int $defaultComponentId = null
    ): array {
        $exam = $courseExam instanceof ExamCourseExam ? $courseExam : ExamCourseExam::findOrFail($courseExam);

        return DB::transaction(function () use ($exam, $entries, $evaluatorUserId, $targetStatus, $defaultComponentId) {
            // Check course exam status
            if ($exam->fresh()->status === CourseExamStatus::FINALIZED) {
                throw new MarkEntryFinalizedException('Cannot modify marks: Course exam is already finalized.');
            }

            $saved = [];
            foreach ($entries as $row) {
                $studentId = (int) ($row['student_id'] ?? 0);
                $compId = (int) ($row['assessment_component_id'] ?? ($defaultComponentId ?? 0));
                $component = ExamAssessmentComponent::findOrFail($compId);

                $registration = ExamStudentRegistration::where('course_exam_id', $exam->id)
                    ->where('student_id', $studentId)
                    ->firstOrFail();

                // Check special status
                $specialRaw = $row['special_status'] ?? null;
                $specialStatus = ExamSpecialStatus::PRESENT;
                if (! empty($specialRaw)) {
                    $specialStatus = $specialRaw instanceof ExamSpecialStatus
                        ? $specialRaw
                        : ExamSpecialStatus::from(strtoupper((string) $specialRaw));
                }

                $rawMarks = isset($row['marks_obtained']) && $row['marks_obtained'] !== ''
                    ? (float) $row['marks_obtained']
                    : (isset($row['raw_score']) && $row['raw_score'] !== '' ? (float) $row['raw_score'] : null);

                if ($specialStatus !== ExamSpecialStatus::PRESENT) {
                    $rawMarks = 0.00;
                } else {
                    if ($rawMarks !== null && ($rawMarks < 0 || $rawMarks > (float) $component->max_marks)) {
                        throw new InvalidMarkException("Score {$rawMarks} is out of bounds (0 - {$component->max_marks}).");
                    }
                }

                /** @var ExamMarkEntry $entry */
                $entry = ExamMarkEntry::where('course_exam_id', $exam->id)
                    ->where('student_id', $studentId)
                    ->where('assessment_component_id', $compId)
                    ->lockForUpdate()
                    ->first();

                if ($entry && $entry->entry_status === MarkEntryStatus::FINALIZED) {
                    throw new MarkEntryFinalizedException("Mark entry for student ID {$studentId} is already finalized and cannot be overwritten.");
                }

                // Optimistic Locking verification
                if (isset($row['lock_version']) && $entry) {
                    if ($entry->lock_version !== (int) $row['lock_version']) {
                        throw new \Exception("Optimistic lock conflict for student ID {$studentId}: Expected version {$row['lock_version']}, found {$entry->lock_version}.");
                    }
                }

                $data = [
                    'organization_id' => $exam->organization_id,
                    'campus_id' => $exam->campus_id,
                    'exam_session_id' => $exam->exam_session_id,
                    'course_exam_id' => $exam->id,
                    'student_registration_id' => $registration->id,
                    'student_id' => $studentId,
                    'course_id' => $exam->course_id,
                    'assessment_component_id' => $compId,
                    'attempt_number' => $registration->attempt_number,
                    'raw_score' => $rawMarks,
                    'moderated_score' => $entry?->moderated_score,
                    'final_score' => $entry?->moderated_score !== null ? $entry->moderated_score : $rawMarks,
                    'special_status' => $specialStatus,
                    'entry_status' => $targetStatus,
                    'entered_by_user_id' => $evaluatorUserId,
                    'lock_version' => $entry ? $entry->lock_version + 1 : 0,
                    'remarks' => $row['remarks'] ?? null,
                ];

                if ($entry) {
                    $entry->update($data);
                    $saved[] = $entry;
                } else {
                    $saved[] = ExamMarkEntry::create($data);
                }
            }

            return $saved;
        });
    }
}
