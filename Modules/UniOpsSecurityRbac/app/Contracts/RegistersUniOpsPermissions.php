<?php

namespace Modules\UniOpsSecurityRbac\Contracts;

interface RegistersUniOpsPermissions
{
    /**
     * Get permission definitions contributed by this module.
     *
     * @return array<int, array{name: string, display_name?: string, description?: string, module?: string}>
     */
    public function permissions(): array;
}
