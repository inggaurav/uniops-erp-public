<?php

namespace Modules\UniOpsSecurityRbac\Contracts;

use Modules\UniOpsSecurityRbac\Enums\InstitutionalScopeType;

interface ScopeResolverInterface
{
    /**
     * Check if a parent/grant scope covers a target scope in the institutional hierarchy.
     */
    public function covers(
        string|InstitutionalScopeType $grantedScopeType,
        ?int $grantedScopeId,
        string|InstitutionalScopeType $targetScopeType,
        ?int $targetScopeId
    ): bool;

    /**
     * Resolve child scopes covered by a given scope.
     *
     * @return array<string, array<int, int>>
     */
    public function getDescendantScopes(string|InstitutionalScopeType $scopeType, ?int $scopeId): array;

    /**
     * Resolve target scope type and ID from an arbitrary model or resource.
     *
     * @return array{0: InstitutionalScopeType, 1: ?int}|null
     */
    public function resolveResourceScope(mixed $resource): ?array;
}
