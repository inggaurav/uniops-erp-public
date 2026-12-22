<?php

namespace Modules\UniOpsSecurityRbac\Services;

use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsInstitutionalHierarchy\Models\Department;
use Modules\UniOpsInstitutionalHierarchy\Models\Faculty;
use Modules\UniOpsInstitutionalHierarchy\Models\University;
use Modules\UniOpsSecurityRbac\Contracts\ScopeResolverInterface;
use Modules\UniOpsSecurityRbac\Enums\InstitutionalScopeType;

class HierarchyScopeResolver implements ScopeResolverInterface
{
    /**
     * Cache for resolved parent relationships during request lifecycle.
     *
     * @var array<string, bool>
     */
    protected array $resolutionCache = [];

    /**
     * Check if granted scope covers target scope.
     */
    public function covers(
        string|InstitutionalScopeType $grantedScopeType,
        ?int $grantedScopeId,
        string|InstitutionalScopeType $targetScopeType,
        ?int $targetScopeId
    ): bool {
        $gType = $grantedScopeType instanceof InstitutionalScopeType ? $grantedScopeType : InstitutionalScopeType::from(strtoupper((string) $grantedScopeType));
        $tType = $targetScopeType instanceof InstitutionalScopeType ? $targetScopeType : InstitutionalScopeType::from(strtoupper((string) $targetScopeType));

        // 1. GLOBAL scope covers everything
        if ($gType === InstitutionalScopeType::GLOBAL) {
            return true;
        }

        // Target is GLOBAL, but grant is not GLOBAL -> cannot cover
        if ($tType === InstitutionalScopeType::GLOBAL) {
            return false;
        }

        // If exact scope match
        if ($gType === $tType && (int) $grantedScopeId === (int) $targetScopeId) {
            return true;
        }

        // Granted scope has lower organizational rank than target (e.g. Department cannot cover Faculty)
        if ($gType->rank() > $tType->rank()) {
            return false;
        }

        $cacheKey = "{$gType->value}_{$grantedScopeId}_{$tType->value}_{$targetScopeId}";
        if (isset($this->resolutionCache[$cacheKey])) {
            return $this->resolutionCache[$cacheKey];
        }

        $result = $this->resolveHierarchyInheritance($gType, (int) $grantedScopeId, $tType, (int) $targetScopeId);
        $this->resolutionCache[$cacheKey] = $result;

        return $result;
    }

    /**
     * Resolve child scopes covered by a given scope.
     */
    public function getDescendantScopes(string|InstitutionalScopeType $scopeType, ?int $scopeId): array
    {
        $type = $scopeType instanceof InstitutionalScopeType ? $scopeType : InstitutionalScopeType::from(strtoupper((string) $scopeType));

        if ($type === InstitutionalScopeType::GLOBAL) {
            return [
                'GLOBAL' => [0],
            ];
        }

        $descendants = [
            $type->value => [(int) $scopeId],
        ];

        if (! class_exists(University::class)) {
            return $descendants;
        }

        try {
            switch ($type) {
                case InstitutionalScopeType::UNIVERSITY:
                    $campuses = Campus::where('university_id', $scopeId)->pluck('id')->all();
                    $faculties = Faculty::where('university_id', $scopeId)->pluck('id')->all();
                    $departments = Department::where('university_id', $scopeId)->pluck('id')->all();
                    $descendants['CAMPUS'] = $campuses;
                    $descendants['FACULTY'] = $faculties;
                    $descendants['DEPARTMENT'] = $departments;
                    break;

                case InstitutionalScopeType::CAMPUS:
                    $faculties = Faculty::where('campus_id', $scopeId)->pluck('id')->all();
                    $departments = Department::where('campus_id', $scopeId)->pluck('id')->all();
                    $descendants['FACULTY'] = $faculties;
                    $descendants['DEPARTMENT'] = $departments;
                    break;

                case InstitutionalScopeType::FACULTY:
                    $departments = Department::where('faculty_id', $scopeId)->pluck('id')->all();
                    $descendants['DEPARTMENT'] = $departments;
                    break;

                default:
                    break;
            }
        } catch (\Throwable) {
            // Safe fallback if tables not yet migrated
        }

        return $descendants;
    }

    /**
     * Resolve target scope from an arbitrary resource object or model.
     */
    public function resolveResourceScope(mixed $resource): ?array
    {
        if ($resource === null) {
            return [InstitutionalScopeType::GLOBAL, null];
        }

        if ($resource instanceof InstitutionalScopeType) {
            return [$resource, null];
        }

        if (is_string($resource)) {
            try {
                return [InstitutionalScopeType::from(strtoupper($resource)), null];
            } catch (\Throwable) {
                return null;
            }
        }

        if ($resource instanceof University) {
            return [InstitutionalScopeType::UNIVERSITY, (int) $resource->id];
        }

        if ($resource instanceof Campus) {
            return [InstitutionalScopeType::CAMPUS, (int) $resource->id];
        }

        if ($resource instanceof Faculty) {
            return [InstitutionalScopeType::FACULTY, (int) $resource->id];
        }

        if ($resource instanceof Department) {
            return [InstitutionalScopeType::DEPARTMENT, (int) $resource->id];
        }

        // Generic object / array with scope_type and scope_id properties
        if (is_object($resource)) {
            if (isset($resource->department_id) && $resource->department_id) {
                return [InstitutionalScopeType::DEPARTMENT, (int) $resource->department_id];
            }
            if (isset($resource->faculty_id) && $resource->faculty_id) {
                return [InstitutionalScopeType::FACULTY, (int) $resource->faculty_id];
            }
            if (isset($resource->campus_id) && $resource->campus_id) {
                return [InstitutionalScopeType::CAMPUS, (int) $resource->campus_id];
            }
            if (isset($resource->university_id) && $resource->university_id) {
                return [InstitutionalScopeType::UNIVERSITY, (int) $resource->university_id];
            }
            if (isset($resource->scope_type) && isset($resource->scope_id)) {
                return [InstitutionalScopeType::from(strtoupper((string) $resource->scope_type)), (int) $resource->scope_id];
            }
        }

        if (is_array($resource)) {
            if (! empty($resource['department_id'])) {
                return [InstitutionalScopeType::DEPARTMENT, (int) $resource['department_id']];
            }
            if (! empty($resource['faculty_id'])) {
                return [InstitutionalScopeType::FACULTY, (int) $resource['faculty_id']];
            }
            if (! empty($resource['campus_id'])) {
                return [InstitutionalScopeType::CAMPUS, (int) $resource['campus_id']];
            }
            if (! empty($resource['university_id'])) {
                return [InstitutionalScopeType::UNIVERSITY, (int) $resource['university_id']];
            }
            if (! empty($resource['scope_type'])) {
                return [InstitutionalScopeType::from(strtoupper((string) $resource['scope_type'])), isset($resource['scope_id']) ? (int) $resource['scope_id'] : null];
            }
        }

        return null;
    }

    /**
     * Resolve hierarchy inheritance using Module 01 models.
     */
    protected function resolveHierarchyInheritance(
        InstitutionalScopeType $grantedType,
        int $grantedId,
        InstitutionalScopeType $targetType,
        int $targetId
    ): bool {
        if (! class_exists(University::class)) {
            return false;
        }

        try {
            return match ($grantedType) {
                InstitutionalScopeType::UNIVERSITY => match ($targetType) {
                    InstitutionalScopeType::CAMPUS => Campus::where('id', $targetId)->where('university_id', $grantedId)->exists(),
                    InstitutionalScopeType::FACULTY => Faculty::where('id', $targetId)->where('university_id', $grantedId)->exists(),
                    InstitutionalScopeType::DEPARTMENT => Department::where('id', $targetId)->where('university_id', $grantedId)->exists(),
                    default => false,
                },

                InstitutionalScopeType::CAMPUS => match ($targetType) {
                    InstitutionalScopeType::FACULTY => Faculty::where('id', $targetId)->where('campus_id', $grantedId)->exists(),
                    InstitutionalScopeType::DEPARTMENT => Department::where('id', $targetId)->where('campus_id', $grantedId)->exists(),
                    default => false,
                },

                InstitutionalScopeType::FACULTY => match ($targetType) {
                    InstitutionalScopeType::DEPARTMENT => Department::where('id', $targetId)->where('faculty_id', $grantedId)->exists(),
                    default => false,
                },

                default => false,
            };
        } catch (\Throwable) {
            return false;
        }
    }
}
