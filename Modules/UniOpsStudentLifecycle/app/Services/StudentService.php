<?php

namespace Modules\UniOpsStudentLifecycle\Services;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\UniOpsStudentLifecycle\Enums\GuardianRelationship;
use Modules\UniOpsStudentLifecycle\Enums\StudentStatus;
use Modules\UniOpsStudentLifecycle\Exceptions\StudentSecurityException;
use Modules\UniOpsStudentLifecycle\Exceptions\StudentValidationException;
use Modules\UniOpsStudentLifecycle\Models\StudGuardian;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;
use Modules\UniOpsStudentLifecycle\Models\StudStudentGuardian;

class StudentService
{
    /**
     * Search and list students safely within tenant scope with capped pagination.
     */
    public function searchStudents(
        int $organizationId,
        array $filters = [],
        int $perPage = 15
    ): LengthAwarePaginator {
        // Enforce maximum page size limit to prevent resource exhaustion attacks
        $perPage = max(1, min($perPage, 100));

        $query = StudStudent::where('organization_id', $organizationId);

        if (! empty($filters['student_number'])) {
            $query->where('student_number', 'like', '%'.trim($filters['student_number']).'%');
        }

        if (! empty($filters['name'])) {
            $name = trim($filters['name']);
            $query->where(function ($q) use ($name) {
                $q->where('first_name', 'like', "%{$name}%")
                    ->orWhere('last_name', 'like', "%{$name}%");
            });
        }

        if (! empty($filters['email'])) {
            $query->where('primary_email', 'like', '%'.strtolower(trim($filters['email'])).'%');
        }

        if (! empty($filters['program_id'])) {
            $query->where('program_id', $filters['program_id']);
        }

        if (! empty($filters['regulation_id'])) {
            $query->where('regulation_id', $filters['regulation_id']);
        }

        if (! empty($filters['campus_id'])) {
            $query->where('campus_id', $filters['campus_id']);
        }

        if (! empty($filters['status'])) {
            $statusVal = $filters['status'] instanceof StudentStatus ? $filters['status']->value : $filters['status'];
            $query->where('current_status', $statusVal);
        }

        return $query->with(['program', 'regulation', 'campus', 'guardians'])
            ->orderBy('student_number')
            ->paginate($perPage);
    }

    /**
     * Update permitted mutable student profile fields.
     * Protects structural academic bindings (program_id, regulation_id, student_number) from modification.
     */
    public function updateStudentProfile(StudStudent $student, array $attributes): StudStudent
    {
        // Strictly protect structural and tenant fields against mass assignment
        unset(
            $attributes['id'],
            $attributes['uuid'],
            $attributes['organization_id'],
            $attributes['workspace_id'],
            $attributes['university_id'],
            $attributes['campus_id'],
            $attributes['faculty_id'],
            $attributes['department_id'],
            $attributes['student_number'],
            $attributes['program_id'],
            $attributes['program_offering_id'],
            $attributes['regulation_id'],
            $attributes['admission_cycle_id'],
            $attributes['admission_date'],
            $attributes['current_status'],
            $attributes['source_application_id'],
            $attributes['admission_offer_id'],
            $attributes['entry_type'],
            $attributes['entry_term_sequence']
        );

        $student->update($attributes);

        return $student->fresh();
    }

    /**
     * Update student status.
     */
    public function updateStudentStatus(
        StudStudent $student,
        StudentStatus|string $status,
        ?string $reason = null
    ): StudStudent {
        $statusVal = $status instanceof StudentStatus ? $status : StudentStatus::from($status);

        $meta = $student->metadata ?? [];
        if ($reason) {
            $meta['status_change_history'][] = [
                'from' => $student->current_status->value,
                'to' => $statusVal->value,
                'reason' => $reason,
                'changed_at' => now()->toIso8601String(),
            ];
        }

        $student->update([
            'current_status' => $statusVal,
            'metadata' => $meta,
        ]);

        return $student->fresh();
    }

    /**
     * Create a guardian master record.
     */
    public function addGuardian(
        int $organizationId,
        string $name,
        GuardianRelationship|string $relationship,
        string $phone,
        ?string $email = null,
        ?string $alternatePhone = null,
        ?string $occupation = null,
        ?User $user = null,
        array $metadata = []
    ): StudGuardian {
        $relVal = $relationship instanceof GuardianRelationship ? $relationship : GuardianRelationship::from($relationship);

        if ($user && $user->current_organization_id && (int) $user->current_organization_id !== $organizationId) {
            throw new StudentValidationException('Guardian login user belongs to another organization.');
        }

        return StudGuardian::create([
            'organization_id' => $organizationId,
            'name' => $name,
            'relationship' => $relVal,
            'phone' => trim($phone),
            'email' => $email ? strtolower(trim($email)) : null,
            'alternate_phone' => $alternatePhone ? trim($alternatePhone) : null,
            'occupation' => $occupation,
            'user_id' => $user?->id,
            'metadata' => $metadata,
        ]);
    }

    /**
     * Link a guardian to a student with relationship metadata.
     */
    public function linkGuardianToStudent(
        StudStudent $student,
        StudGuardian $guardian,
        string $relationshipType = 'GUARDIAN',
        bool $isPrimary = false,
        bool $isEmergencyContact = false,
        bool $canReceiveAcademicUpdates = true,
        bool $canReceiveFinancialUpdates = true
    ): StudStudentGuardian {
        // Enforce tenant isolation
        if ($student->organization_id !== $guardian->organization_id) {
            throw new StudentSecurityException('Cross-tenant guardian linking is prohibited.');
        }

        if ($isPrimary) {
            StudStudentGuardian::where('student_id', $student->id)
                ->update(['is_primary' => false]);
        }

        return StudStudentGuardian::updateOrCreate(
            [
                'student_id' => $student->id,
                'guardian_id' => $guardian->id,
            ],
            [
                'relationship_type' => $relationshipType,
                'is_primary' => $isPrimary,
                'is_emergency_contact' => $isEmergencyContact,
                'can_receive_academic_updates' => $canReceiveAcademicUpdates,
                'can_receive_financial_updates' => $canReceiveFinancialUpdates,
            ]
        );
    }
}
