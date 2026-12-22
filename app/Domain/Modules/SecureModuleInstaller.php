<?php

namespace App\Domain\Modules;

use App\Models\Addon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

class SecureModuleInstaller
{
    /**
     * Install a signed module package archive.
     *
     * @return array<string, mixed>
     */
    public function install(string $archive): array
    {
        if (! is_file($archive) || filesize($archive) > config('modules.maximum_bytes')) {
            throw new RuntimeException('Module package is missing or exceeds the size limit.');
        }

        $zip = new ZipArchive;
        if ($zip->open($archive) !== true) {
            throw new RuntimeException('Unable to open module package.');
        }

        try {
            // Check for directory traversal, absolute paths, or unsafe symlinks
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = str_replace('\\', '/', $zip->getNameIndex($i));
                $has = $zip->getExternalAttributesIndex($i, $ops, $attrs);
                $mode = $has ? (($attrs >> 16) & 0170000) : 0;
                if ($name === '' || str_starts_with($name, '/') || preg_match('/^[A-Za-z]:\//', $name) || in_array('..', explode('/', $name), true) || $mode === 0120000) {
                    throw new RuntimeException('Module package contains an unsafe path or symbolic link.');
                }
            }

            // Step a: Parse module.json before extracting or finalizing
            $manifestRaw = $zip->getFromName('module.json');
            if ($manifestRaw === false) {
                throw new RuntimeException('Module manifest is missing.');
            }

            $manifest = json_decode($manifestRaw, true, flags: JSON_THROW_ON_ERROR);

            // Validate manifest structure, dependencies, namespace collisions, and core compatibility
            $this->validateManifestRequirements($manifest);

            // Verify signature against canonical manifest content
            $this->verifySignature($manifest);

            // Staged extraction
            $stage = storage_path('app/modules/staging/'.Str::uuid());
            File::ensureDirectoryExists($stage);
            if (! $zip->extractTo($stage)) {
                throw new RuntimeException('Unable to extract module package.');
            }
        } finally {
            $zip->close();
        }

        // Verify checksum integrity of all extracted files
        $hashes = [];
        foreach (File::allFiles($stage) as $file) {
            $relative = str_replace('\\', '/', $file->getRelativePathname());
            if ($relative !== 'module.json') {
                $hashes[$relative] = hash_file('sha256', $file->getPathname());
            }
        }
        ksort($hashes);
        $checksum = hash('sha256', json_encode($hashes, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        if (! hash_equals(strtolower((string) $manifest['checksum']), $checksum)) {
            File::deleteDirectory($stage);
            throw new RuntimeException('Module package checksum is invalid.');
        }

        $alias = $manifest['alias'] ?? Str::slug($manifest['name']);
        $destination = rtrim(config('modules.directory'), '/\\').DIRECTORY_SEPARATOR.$alias;
        if (is_dir($destination)) {
            File::deleteDirectory($stage);
            throw new RuntimeException('A module with this alias is already installed.');
        }

        File::ensureDirectoryExists(dirname($destination));
        if (! File::moveDirectory($stage, $destination)
            && (! File::copyDirectory($stage, $destination) || ! File::deleteDirectory($stage))) {
            File::deleteDirectory($destination);
            throw new RuntimeException('Unable to install module files.');
        }

        return $manifest;
    }

    /**
     * Validate manifest schema, dependencies, namespaces, and core version requirements.
     */
    public function validateManifestRequirements(array $manifest): void
    {
        $requiredFields = ['name', 'version', 'checksum', 'signature'];
        foreach ($requiredFields as $field) {
            if (! array_key_exists($field, $manifest)) {
                throw new RuntimeException("Module manifest field {$field} is missing.");
            }
        }

        $alias = $manifest['alias'] ?? Str::slug($manifest['name']);
        if (! preg_match('/^[a-z][a-z0-9-_]{1,63}$/', $alias)) {
            throw new RuntimeException('Module manifest alias is invalid.');
        }

        if (! is_array($manifest['dependencies'] ?? [])) {
            throw new RuntimeException('Module manifest dependencies must be an array.');
        }

        if (! preg_match('/^[a-f0-9]{64}$/i', (string) $manifest['checksum'])) {
            throw new RuntimeException('Module manifest checksum is invalid.');
        }

        // Step d: Validate requires_uniops / minimum_core against current platform version
        $coreRequirement = $manifest['requires_uniops'] ?? $manifest['minimum_core'] ?? null;
        if ($coreRequirement !== null) {
            $currentCore = (string) config('modules.core_version', '2.0.0');
            if (! $this->satisfiesVersionConstraint($currentCore, (string) $coreRequirement)) {
                throw new RuntimeException("Module requires UniOps core version {$coreRequirement}, current platform version is {$currentCore}.");
            }
        }

        // Step b: Validate dependencies against currently active modules
        $dependencies = (array) ($manifest['dependencies'] ?? []);
        if ($dependencies !== []) {
            $missing = $this->findMissingDependencies($dependencies);
            if ($missing !== []) {
                throw new RuntimeException('Missing required module dependencies: '.implode(', ', $missing));
            }
        }

        // Step c: Validate migrations_namespace doesn't collide with existing modules
        $namespace = $manifest['migrations_namespace'] ?? null;
        if ($namespace !== null && $namespace !== '') {
            $collision = $this->findNamespaceCollision($alias, (string) $namespace);
            if ($collision !== null) {
                throw new RuntimeException("Migration namespace collision: '{$namespace}' is already registered by module '{$collision}'.");
            }
        }
    }

    /**
     * Validate deactivation safety for a module.
     *
     * @param  array<string, mixed>|null  $activeManifests
     */
    public function validateDeactivation(string $alias, ?array $activeManifests = null): void
    {
        $alias = strtolower($alias);
        $dependents = [];

        // Check provided active manifests or scan active addons/manifests
        $manifests = $activeManifests ?? $this->getActiveModuleManifests();

        foreach ($manifests as $modAlias => $manifest) {
            if (strtolower((string) $modAlias) === $alias) {
                continue;
            }

            $deps = array_map('strtolower', (array) ($manifest['dependencies'] ?? []));
            if (in_array($alias, $deps, true)) {
                $dependents[] = $manifest['name'] ?? $modAlias;
            }
        }

        if ($dependents !== []) {
            throw new RuntimeException("Cannot deactivate module '{$alias}'. It is required by active module(s): ".implode(', ', array_unique($dependents)));
        }
    }

    /**
     * Check if current core version satisfies a requirement expression.
     */
    public function satisfiesVersionConstraint(string $currentVersion, string $constraint): bool
    {
        $constraint = trim($constraint);
        if ($constraint === '' || $constraint === '*') {
            return true;
        }

        if (preg_match('/^([><=!~^]+)?\s*([0-9]+(?:\.[0-9]+)*(?:-[0-9A-Za-z.-]+)?)/', $constraint, $matches)) {
            $operator = $matches[1] ?? '>=';
            $targetVersion = $matches[2];

            if ($operator === '^') {
                $currentParts = explode('.', $currentVersion);
                $targetParts = explode('.', $targetVersion);
                if ($currentParts[0] !== $targetParts[0]) {
                    return false;
                }

                return version_compare($currentVersion, $targetVersion, '>=');
            }

            if ($operator === '~') {
                $currentParts = explode('.', $currentVersion);
                $targetParts = explode('.', $targetVersion);
                if (($currentParts[0] ?? 0) !== ($targetParts[0] ?? 0) || ($currentParts[1] ?? 0) !== ($targetParts[1] ?? 0)) {
                    return false;
                }

                return version_compare($currentVersion, $targetVersion, '>=');
            }

            return version_compare($currentVersion, $targetVersion, $operator);
        }

        return version_compare($currentVersion, $constraint, '>=');
    }

    /**
     * Identify missing dependencies from the active modules list.
     *
     * @param  array<int, string>  $dependencies
     * @return array<int, string>
     */
    public function findMissingDependencies(array $dependencies): array
    {
        $activeAliases = array_map('strtolower', $this->getActiveModuleAliases());
        $missing = [];

        foreach ($dependencies as $dep) {
            if (! in_array(strtolower(trim($dep)), $activeAliases, true)) {
                $missing[] = $dep;
            }
        }

        return $missing;
    }

    /**
     * Check if a migrations namespace collides with an existing module.
     */
    public function findNamespaceCollision(string $currentAlias, string $namespace): ?string
    {
        $namespace = strtolower(trim($namespace));
        $registered = $this->getRegisteredMigrationNamespaces();

        if (isset($registered[$namespace]) && strtolower($registered[$namespace]) !== strtolower($currentAlias)) {
            return $registered[$namespace];
        }

        return null;
    }

    /**
     * Get all active module aliases (core bundled, active addons, and active nwidart modules).
     *
     * @return array<int, string>
     */
    public function getActiveModuleAliases(): array
    {
        $aliases = [
            'account',
            'accounting',
            'hrm',
            'lead',
            'crm',
            'taskly',
            'pos',
            'product-service',
            'productservice',
            'landing-page',
            'landingpage',
            'uniopsinstitutionalhierarchy',
            'uniops-institutional-hierarchy',
        ];

        // Include registered Addons from database if available
        try {
            if (class_exists(Addon::class)) {
                $addonAliases = Addon::query()
                    ->whereIn('status', ['installed', 'enabled', 'active'])
                    ->pluck('alias')
                    ->all();
                $aliases = array_merge($aliases, $addonAliases);
            }
        } catch (\Throwable) {
            // Fallback during isolated unit tests
        }

        // Include modules installed in modules.directory
        $modDir = config('modules.directory');
        if (is_dir((string) $modDir)) {
            foreach (File::directories($modDir) as $dir) {
                $manifestPath = $dir.'/module.json';
                if (is_file($manifestPath)) {
                    $json = json_decode((string) file_get_contents($manifestPath), true);
                    if (isset($json['alias'])) {
                        $aliases[] = $json['alias'];
                    } elseif (isset($json['name'])) {
                        $aliases[] = $json['name'];
                    }
                }
            }
        }

        return array_values(array_unique(array_map('strtolower', $aliases)));
    }

    /**
     * Get all registered migration namespaces mapped to module alias.
     *
     * @return array<string, string>
     */
    public function getRegisteredMigrationNamespaces(): array
    {
        $namespaces = [
            'inst_' => 'uniops-institutional-hierarchy',
            'crm_' => 'crm',
            'hrm_' => 'hrm',
            'pos_' => 'pos',
            'acc_' => 'accounting',
        ];

        // Scan installed modules for declared namespaces
        $modDir = config('modules.directory');
        if (is_dir((string) $modDir)) {
            foreach (File::directories($modDir) as $dir) {
                $manifestPath = $dir.'/module.json';
                if (is_file($manifestPath)) {
                    $json = json_decode((string) file_get_contents($manifestPath), true);
                    if (! empty($json['migrations_namespace'])) {
                        $ns = strtolower((string) $json['migrations_namespace']);
                        $alias = $json['alias'] ?? $json['name'] ?? basename($dir);
                        $namespaces[$ns] = $alias;
                    }
                }
            }
        }

        return $namespaces;
    }

    /**
     * Get active module manifests.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getActiveModuleManifests(): array
    {
        $manifests = [];

        // Scan modules directory
        $modDir = config('modules.directory');
        if (is_dir((string) $modDir)) {
            foreach (File::directories($modDir) as $dir) {
                $manifestPath = $dir.'/module.json';
                if (is_file($manifestPath)) {
                    $json = json_decode((string) file_get_contents($manifestPath), true);
                    $alias = strtolower($json['alias'] ?? $json['name'] ?? basename($dir));
                    $manifests[$alias] = $json;
                }
            }
        }

        // Add standard UniOps hierarchy manifest if present
        $hierarchyManifest = base_path('Modules/UniOpsInstitutionalHierarchy/module.json');
        if (is_file($hierarchyManifest)) {
            $json = json_decode((string) file_get_contents($hierarchyManifest), true);
            $manifests['uniops-institutional-hierarchy'] = $json;
        }

        return $manifests;
    }

    /**
     * Verify cryptographic signature.
     */
    private function verifySignature(array $manifest): void
    {
        $canonical = $manifest;
        unset($canonical['signature']);
        ksort($canonical);

        $key = config('modules.public_key');
        if (is_file((string) $key)) {
            $key = file_get_contents($key);
        }

        $signature = base64_decode((string) ($manifest['signature'] ?? ''), true);
        $public = $key ? openssl_pkey_get_public(str_replace('\\n', "\n", $key)) : false;

        if (! $signature || ! $public || openssl_verify(json_encode($canonical, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), $signature, $public, OPENSSL_ALGO_SHA256) !== 1) {
            throw new RuntimeException('Module signature is invalid.');
        }
    }
}
