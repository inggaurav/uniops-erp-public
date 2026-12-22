<?php

namespace Tests\Feature\Modules;

use App\Domain\Modules\SecureModuleInstaller;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\Support\LicenseTestKeys;
use Tests\TestCase;
use ZipArchive;

class SecureModuleInstallerTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = storage_path('framework/testing/modules-'.uniqid());
        File::ensureDirectoryExists($this->root);
        config([
            'modules.directory' => $this->root.'/installed',
            'modules.public_key' => LicenseTestKeys::get()['public'],
            'modules.core_version' => '2.0.0',
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_signed_module_package_installs_safely(): void
    {
        $archive = $this->package(['src/module.php' => '<?php return true;']);
        $manifest = app(SecureModuleInstaller::class)->install($archive);
        $this->assertSame('sample', $manifest['alias']);
        $this->assertFileExists($this->root.'/installed/sample/src/module.php');
    }

    public function test_traversal_and_tampered_signature_are_rejected(): void
    {
        $unsafe = $this->root.'/unsafe.zip';
        $zip = new ZipArchive;
        $zip->open($unsafe, ZipArchive::CREATE);
        $zip->addFromString('../escape.php', 'bad');
        $zip->addFromString('module.json', '{}');
        $zip->close();
        $this->expectException(RuntimeException::class);
        app(SecureModuleInstaller::class)->install($unsafe);
    }

    public function test_invalid_signature_is_rejected(): void
    {
        $archive = $this->package(['src/module.php' => 'changed']);
        $zip = new ZipArchive;
        $zip->open($archive);
        $manifest = json_decode($zip->getFromName('module.json'), true);
        $manifest['version'] = '9.9.9';
        $zip->addFromString('module.json', json_encode($manifest));
        $zip->close();
        $this->expectException(RuntimeException::class);
        app(SecureModuleInstaller::class)->install($archive);
    }

    public function test_missing_dependency_is_rejected_with_dependency_names(): void
    {
        $archive = $this->package(
            ['src/plugin.php' => '<?php return 1;'],
            ['alias' => 'dependent-mod', 'dependencies' => ['non-existent-addon-xyz', 'another-missing-plugin']]
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Missing required module dependencies: non-existent-addon-xyz, another-missing-plugin');
        app(SecureModuleInstaller::class)->install($archive);
    }

    public function test_colliding_migration_namespace_is_rejected(): void
    {
        // 'inst_' is already registered by uniops-institutional-hierarchy
        $archive = $this->package(
            ['src/plugin.php' => '<?php return 1;'],
            ['alias' => 'rogue-module', 'migrations_namespace' => 'inst_']
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Migration namespace collision: 'inst_' is already registered by module 'uniops-institutional-hierarchy'.");
        app(SecureModuleInstaller::class)->install($archive);
    }

    public function test_requiring_newer_uniops_core_is_rejected(): void
    {
        // Config core_version is 2.0.0, module requires >= 3.5.0
        $archive = $this->package(
            ['src/plugin.php' => '<?php return 1;'],
            ['alias' => 'future-module', 'requires_uniops' => '>= 3.5.0']
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Module requires UniOps core version >= 3.5.0, current platform version is 2.0.0.');
        app(SecureModuleInstaller::class)->install($archive);
    }

    public function test_deactivation_is_blocked_when_other_active_modules_depend_on_it(): void
    {
        $installer = app(SecureModuleInstaller::class);

        $activeManifests = [
            'base-core' => [
                'name' => 'Base Core Module',
                'alias' => 'base-core',
                'dependencies' => [],
            ],
            'advanced-admissions' => [
                'name' => 'Advanced Admissions',
                'alias' => 'advanced-admissions',
                'dependencies' => ['base-core', 'uniops-institutional-hierarchy'],
            ],
        ];

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Cannot deactivate module 'base-core'. It is required by active module(s): Advanced Admissions");

        $installer->validateDeactivation('base-core', $activeManifests);
    }

    public function test_shipped_student_lifecycle_manifest_installs_against_active_dependencies(): void
    {
        $installed = $this->root.'/installed';
        File::ensureDirectoryExists($installed);

        // Seed dependency modules by copying their real shipped manifests into the
        // fake active-modules directory. UniOpsInstitutionalHierarchy is already
        // recognised via the installer's hardcoded active-alias list, so we only
        // need to seed the other three.
        $depSources = [
            'uniops-document-management' => base_path('Modules/UniOpsDocumentManagement/module.json'),
            'uniops-security-rbac-multicampus' => base_path('Modules/UniOpsSecurityRbac/module.json'),
            'uniops-curriculum-regulation-architecture' => base_path('Modules/UniOpsCurriculumRegulation/module.json'),
        ];
        foreach ($depSources as $alias => $src) {
            File::ensureDirectoryExists($installed.'/'.$alias);
            File::copy($src, $installed.'/'.$alias.'/module.json');
        }

        // Package the ACTUAL shipped Student Lifecycle manifest — no synthetic
        // alias substitution. Checksum + signature are re-derived by package().
        $shipped = json_decode(
            (string) file_get_contents(base_path('Modules/UniOpsStudentLifecycle/module.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        $archive = $this->package(['src/module.php' => '<?php return true;'], $shipped);

        $result = app(SecureModuleInstaller::class)->install($archive);

        $this->assertSame('uniops-student-lifecycle-admissions', $result['alias']);
        $this->assertFileExists($installed.'/uniops-student-lifecycle-admissions/module.json');
        $this->assertFileExists($installed.'/uniops-student-lifecycle-admissions/src/module.php');
    }

    public function test_alias_with_invalid_characters_is_rejected(): void
    {
        $archive = $this->package(
            ['src/plugin.php' => '<?php return 1;'],
            ['alias' => 'UPPERCASE!!']
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Module manifest alias is invalid.');
        app(SecureModuleInstaller::class)->install($archive);
    }

    public function test_dependencies_as_string_instead_of_array_is_rejected(): void
    {
        $archive = $this->package(
            ['src/plugin.php' => '<?php return 1;'],
            ['alias' => 'bad-deps-shape', 'dependencies' => 'not-an-array']
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Module manifest dependencies must be an array.');
        app(SecureModuleInstaller::class)->install($archive);
    }

    public function test_malformed_checksum_is_rejected(): void
    {
        $archive = $this->package(
            ['src/plugin.php' => '<?php return 1;'],
            ['alias' => 'bad-checksum', 'checksum' => 'not-a-valid-64-hex-checksum']
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Module manifest checksum is invalid.');
        app(SecureModuleInstaller::class)->install($archive);
    }

    public function test_duplicate_alias_when_already_installed_is_rejected(): void
    {
        $installed = $this->root.'/installed';
        File::ensureDirectoryExists($installed.'/sample');
        file_put_contents(
            $installed.'/sample/module.json',
            json_encode(['alias' => 'sample', 'name' => 'Existing Sample'])
        );

        $archive = $this->package(['src/plugin.php' => '<?php return 1;']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('A module with this alias is already installed.');
        app(SecureModuleInstaller::class)->install($archive);
    }

    public function test_archive_exceeding_size_cap_is_rejected(): void
    {
        $archive = $this->package(['src/plugin.php' => '<?php return 1;']);
        config(['modules.maximum_bytes' => 10]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Module package is missing or exceeds the size limit.');
        app(SecureModuleInstaller::class)->install($archive);
    }

    private function package(array $files, array $manifestOverrides = []): string
    {
        $hashes = [];
        foreach ($files as $name => $content) {
            $hashes[$name] = hash('sha256', $content);
        }
        ksort($hashes);

        $manifest = array_merge([
            'id' => 'com.hiddenleaf.sample',
            'name' => 'Sample',
            'alias' => 'sample',
            'version' => '1.0.0',
            'minimum_core' => '2.0.0',
            'requires_uniops' => '>= 2.0.0',
            'dependencies' => [],
            'checksum' => hash('sha256', json_encode($hashes, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)),
        ], $manifestOverrides);

        // Recalculate checksum if not overridden
        if (! isset($manifestOverrides['checksum'])) {
            $manifest['checksum'] = hash('sha256', json_encode($hashes, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        }

        $canonical = $manifest;
        unset($canonical['signature']);
        ksort($canonical);

        openssl_sign(json_encode($canonical, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), $signature, LicenseTestKeys::get()['private'], OPENSSL_ALGO_SHA256);
        $manifest['signature'] = base64_encode($signature);

        $archive = $this->root.'/module-'.uniqid().'.zip';
        $zip = new ZipArchive;
        $zip->open($archive, ZipArchive::CREATE);
        $zip->addFromString('module.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        return $archive;
    }
}
