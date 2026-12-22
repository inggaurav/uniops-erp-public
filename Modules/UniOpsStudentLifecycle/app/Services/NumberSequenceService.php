<?php

namespace Modules\UniOpsStudentLifecycle\Services;

use Illuminate\Support\Facades\DB;
use Modules\UniOpsStudentLifecycle\Models\StudAdmission;
use Modules\UniOpsStudentLifecycle\Models\StudAdmissionOffer;
use Modules\UniOpsStudentLifecycle\Models\StudApplication;
use Modules\UniOpsStudentLifecycle\Models\StudNumberSequence;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;

class NumberSequenceService
{
    /**
     * Atomically allocate the next sequential number for a given organization, type, and scope.
     * Guaranteed safe even when zero rows exist initially or under heavy concurrent requests.
     */
    public function getNextValue(int $organizationId, string $sequenceType, string $scopeKey = '', ?int $year = null): int
    {
        $year = $year ?? (int) date('Y');
        $scopeKey = strtoupper(trim($scopeKey));

        return DB::transaction(function () use ($organizationId, $sequenceType, $scopeKey, $year) {
            try {
                StudNumberSequence::insertOrIgnore([
                    'organization_id' => $organizationId,
                    'sequence_type' => $sequenceType,
                    'scope_key' => $scopeKey,
                    'sequence_year' => $year,
                    'current_value' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } catch (\Throwable $e) {
                // Ignore unique collision on initial insert
            }

            /** @var StudNumberSequence|null $seq */
            $seq = StudNumberSequence::where('organization_id', $organizationId)
                ->where('sequence_type', $sequenceType)
                ->where('scope_key', $scopeKey)
                ->where('sequence_year', $year)
                ->lockForUpdate()
                ->first();

            if (! $seq) {
                $seq = StudNumberSequence::firstOrCreate(
                    [
                        'organization_id' => $organizationId,
                        'sequence_type' => $sequenceType,
                        'scope_key' => $scopeKey,
                        'sequence_year' => $year,
                    ],
                    ['current_value' => 0]
                );

                $seq = StudNumberSequence::where('id', $seq->id)->lockForUpdate()->first();
            }

            if ($seq->current_value === 0) {
                $existingMax = $this->resolveExistingTableMax($organizationId, $sequenceType, $scopeKey, $year);
                $seq->current_value = $existingMax + 1;
            } else {
                $seq->current_value++;
            }

            $seq->save();

            return (int) $seq->current_value;
        });
    }

    /**
     * Resolve existing table max for backward compatibility when initializing a counter.
     */
    protected function resolveExistingTableMax(int $organizationId, string $sequenceType, string $scopeKey, int $year): int
    {
        return match ($sequenceType) {
            'APPLICATION' => $this->resolveMaxApplication($organizationId, $scopeKey, $year),
            'OFFER' => $this->resolveMaxOffer($organizationId, $year),
            'STUDENT' => $this->resolveMaxStudent($organizationId, $scopeKey, $year),
            'ADMISSION' => $this->resolveMaxAdmission($organizationId, $year),
            default => 0,
        };
    }

    protected function resolveMaxApplication(int $organizationId, string $scopeKey, int $year): int
    {
        $displayPrefix = substr($scopeKey, 0, 8);
        $prefix = "APP-{$year}-{$displayPrefix}-";
        $latest = StudApplication::where('organization_id', $organizationId)
            ->where('application_number', 'like', "{$prefix}%")
            ->orderByDesc('id')
            ->first();

        if ($latest && is_numeric($suffix = substr($latest->application_number, strlen($prefix)))) {
            return (int) $suffix;
        }

        return 0;
    }

    protected function resolveMaxOffer(int $organizationId, int $year): int
    {
        $prefix = "OFF-{$year}-";
        $latest = StudAdmissionOffer::where('organization_id', $organizationId)
            ->where('offer_number', 'like', "{$prefix}%")
            ->orderByDesc('id')
            ->first();

        if ($latest && is_numeric($suffix = substr($latest->offer_number, strlen($prefix)))) {
            return (int) $suffix;
        }

        return 0;
    }

    protected function resolveMaxStudent(int $organizationId, string $scopeKey, int $year): int
    {
        $displayPrefix = substr($scopeKey, 0, 6);
        $prefix = "{$year}{$displayPrefix}";
        $latest = StudStudent::where('organization_id', $organizationId)
            ->where('student_number', 'like', "{$prefix}%")
            ->orderByDesc('id')
            ->first();

        if ($latest && is_numeric($suffix = substr($latest->student_number, strlen($prefix)))) {
            return (int) $suffix;
        }

        return 0;
    }

    protected function resolveMaxAdmission(int $organizationId, int $year): int
    {
        $prefix = "ADM-{$year}-";
        $latest = StudAdmission::where('organization_id', $organizationId)
            ->where('admission_number', 'like', "{$prefix}%")
            ->orderByDesc('id')
            ->first();

        if ($latest && is_numeric($suffix = substr($latest->admission_number, strlen($prefix)))) {
            return (int) $suffix;
        }

        return 0;
    }
}
