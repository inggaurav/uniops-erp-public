<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\UniOpsFeeFinancialManagement\Enums\DomicileTier;
use Modules\UniOpsFeeFinancialManagement\Enums\FeeStructureStatus;
use Modules\UniOpsFeeFinancialManagement\Enums\VersionStatus;
use Modules\UniOpsFeeFinancialManagement\Exceptions\FeeLifecycleException;
use Modules\UniOpsFeeFinancialManagement\Exceptions\FeeValidationException;
use Modules\UniOpsFeeFinancialManagement\Models\FeeCategory;
use Modules\UniOpsFeeFinancialManagement\Models\FeeComponent;
use Modules\UniOpsFeeFinancialManagement\Models\FeeHead;
use Modules\UniOpsFeeFinancialManagement\Models\FeeStructure;
use Modules\UniOpsFeeFinancialManagement\Models\FeeStructureVersion;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;

class FeeStructureService
{
    /**
     * Create or retrieve fee category.
     */
    public function createCategory(int $organizationId, array $data): FeeCategory
    {
        return FeeCategory::firstOrCreate(
            ['organization_id' => $organizationId, 'code' => strtoupper(trim($data['code']))],
            [
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'is_active' => $data['is_active'] ?? true,
            ]
        );
    }

    /**
     * Create or retrieve fee head.
     */
    public function createHead(int $organizationId, array $data): FeeHead
    {
        return FeeHead::firstOrCreate(
            ['organization_id' => $organizationId, 'code' => strtoupper(trim($data['code']))],
            [
                'fee_category_id' => $data['fee_category_id'],
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'is_refundable' => $data['is_refundable'] ?? false,
                'is_active' => $data['is_active'] ?? true,
            ]
        );
    }

    /**
     * Create a new fee structure in DRAFT status.
     */
    public function createStructure(int $organizationId, array $data, ?User $actor = null): FeeStructure
    {
        return FeeStructure::create([
            'organization_id' => $organizationId,
            'campus_id' => $data['campus_id'] ?? null,
            'program_id' => $data['program_id'] ?? null,
            'program_offering_id' => $data['program_offering_id'] ?? null,
            'regulation_id' => $data['regulation_id'] ?? null,
            'academic_year' => $data['academic_year'],
            'code' => strtoupper(trim($data['code'])),
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'status' => FeeStructureStatus::DRAFT,
            'created_by' => $actor?->id,
        ]);
    }

    /**
     * Create a version under a fee structure with its components.
     *
     * @param  array<int, array{fee_head_id: int, domicile_tier?: string, quota_category?: string|null, installment_sequence?: int, due_date?: string|null, due_day_offset?: int, amount: float|string|int, is_optional?: bool}>  $components
     */
    public function createVersion(FeeStructure $structure, array $components, array $versionData = [], ?User $actor = null): FeeStructureVersion
    {
        return DB::transaction(function () use ($structure, $components, $versionData) {
            $latestVersionNumber = (int) $structure->versions()->max('version_number');
            $newVersionNumber = $latestVersionNumber + 1;

            /** @var FeeStructureVersion $version */
            $version = FeeStructureVersion::create([
                'fee_structure_id' => $structure->id,
                'version_number' => $newVersionNumber,
                'status' => VersionStatus::DRAFT,
                'currency' => $versionData['currency'] ?? 'INR',
                'effective_from' => $versionData['effective_from'] ?? null,
                'effective_to' => $versionData['effective_to'] ?? null,
                'notes' => $versionData['notes'] ?? null,
                'published_by' => null,
            ]);

            foreach ($components as $comp) {
                $amount = (float) $comp['amount'];
                if ($amount < 0) {
                    throw new FeeValidationException('Component amount cannot be negative: '.$amount);
                }

                FeeComponent::create([
                    'fee_structure_version_id' => $version->id,
                    'fee_head_id' => $comp['fee_head_id'],
                    'domicile_tier' => $comp['domicile_tier'] ?? DomicileTier::ALL->value,
                    'quota_category' => $comp['quota_category'] ?? null,
                    'installment_sequence' => $comp['installment_sequence'] ?? 1,
                    'due_date' => $comp['due_date'] ?? null,
                    'due_day_offset' => $comp['due_day_offset'] ?? 0,
                    'amount' => number_format($amount, 2, '.', ''),
                    'is_optional' => $comp['is_optional'] ?? false,
                ]);
            }

            return $version->load('components.head');
        });
    }

    /**
     * Publish a fee structure version.
     */
    public function publishVersion(FeeStructureVersion $version, ?User $actor = null): FeeStructureVersion
    {
        if ($version->status === VersionStatus::PUBLISHED) {
            return $version;
        }

        if ($version->components()->count() === 0) {
            throw new FeeLifecycleException('Cannot publish a fee structure version with no components.');
        }

        return DB::transaction(function () use ($version, $actor) {
            $version->status = VersionStatus::PUBLISHED;
            $version->published_at = now();
            $version->published_by = $actor?->id;
            $version->save();

            // Set structure to ACTIVE
            $structure = $version->feeStructure;
            $structure->status = FeeStructureStatus::ACTIVE;
            $structure->approved_by = $actor?->id;
            $structure->save();

            return $version->fresh(['components.head']);
        });
    }

    /**
     * Resolve the applicable published FeeStructureVersion for a student and academic period.
     */
    public function resolveApplicableVersion(
        int $organizationId,
        StudStudent $student,
        string $academicYear,
        ?int $campusId = null
    ): ?FeeStructureVersion {
        $campusId = $campusId ?? $student->campus_id;

        // 1. Match program_offering_id + regulation_id + campus
        if ($student->program_offering_id && $student->regulation_id) {
            $version = $this->queryPublishedVersion(
                $organizationId,
                $academicYear,
                $campusId,
                $student->program_id,
                $student->program_offering_id,
                $student->regulation_id
            );
            if ($version) {
                return $version;
            }
        }

        // 2. Match program_id + regulation_id + campus
        if ($student->program_id && $student->regulation_id) {
            $version = $this->queryPublishedVersion(
                $organizationId,
                $academicYear,
                $campusId,
                $student->program_id,
                null,
                $student->regulation_id
            );
            if ($version) {
                return $version;
            }
        }

        // 3. Match program_id + campus
        if ($student->program_id) {
            $version = $this->queryPublishedVersion(
                $organizationId,
                $academicYear,
                $campusId,
                $student->program_id,
                null,
                null
            );
            if ($version) {
                return $version;
            }
        }

        // 4. Fallback without campus constraint (multi-campus default)
        return $this->queryPublishedVersion(
            $organizationId,
            $academicYear,
            null,
            $student->program_id,
            null,
            null
        );
    }

    protected function queryPublishedVersion(
        int $organizationId,
        string $academicYear,
        ?int $campusId,
        ?int $programId,
        ?int $programOfferingId,
        ?int $regulationId
    ): ?FeeStructureVersion {
        $query = FeeStructure::where('organization_id', $organizationId)
            ->where('academic_year', $academicYear)
            ->where('status', FeeStructureStatus::ACTIVE);

        if ($campusId !== null) {
            $query->where(function ($q) use ($campusId) {
                $q->where('campus_id', $campusId)->orWhereNull('campus_id');
            });
        } else {
            $query->whereNull('campus_id');
        }

        if ($programId !== null) {
            $query->where('program_id', $programId);
        }

        if ($programOfferingId !== null) {
            $query->where('program_offering_id', $programOfferingId);
        }

        if ($regulationId !== null) {
            $query->where('regulation_id', $regulationId);
        }

        $structure = $query->orderByRaw('campus_id IS NOT NULL DESC')
            ->orderByRaw('program_offering_id IS NOT NULL DESC')
            ->orderByRaw('regulation_id IS NOT NULL DESC')
            ->first();

        return $structure?->latestPublishedVersion();
    }
}
