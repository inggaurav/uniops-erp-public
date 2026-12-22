<?php

declare(strict_types=1);

namespace Modules\UniOpsAcademicsAttendance\Tests\Feature;

use App\Domain\Modules\SecureModuleInstaller;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AcademicsModuleInstallerTest extends TestCase
{
    use RefreshDatabase;

    public function test_fresh_install_creates_all_acad_tables(): void
    {
        $expectedTables = [
            'acad_threshold_policies',
            'acad_student_enrolments',
            'acad_attendance_sessions',
            'acad_attendance_records',
            'acad_attendance_corrections',
        ];

        foreach ($expectedTables as $tbl) {
            $this->assertTrue(
                Schema::hasTable($tbl),
                "Expected table '{$tbl}' does not exist in schema."
            );
        }
    }

    public function test_module_manifest_is_valid(): void
    {
        $manifestPath = base_path('Modules/UniOpsAcademicsAttendance/module.json');
        $this->assertFileExists($manifestPath);

        $manifest = json_decode(file_get_contents($manifestPath), true);
        $this->assertIsArray($manifest);
        $this->assertEquals('UniOpsAcademicsAttendance', $manifest['name']);
        $this->assertEquals('uniops-academics-attendance', $manifest['alias']);
        $this->assertEquals('acad_', $manifest['migrations_namespace']);
        $this->assertEquals(3, $manifest['tier']);

        $expectedDeps = [
            'uniops-institutional-hierarchy',
            'uniops-curriculum-regulation-architecture',
            'uniops-student-lifecycle-admissions',
            'uniops-timetable-scheduling',
        ];
        foreach ($expectedDeps as $dep) {
            $this->assertContains($dep, $manifest['dependencies']);
        }
    }

    public function test_installer_blocks_deactivation_of_prerequisites_while_academics_active(): void
    {
        $installer = app(SecureModuleInstaller::class);
        $manifest = json_decode(file_get_contents(base_path('Modules/UniOpsAcademicsAttendance/module.json')), true);

        // Blocking deactivation of timetable
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/Cannot deactivate module \'uniops-timetable-scheduling\'/i');

        $installer->validateDeactivation('uniops-timetable-scheduling', [
            'uniops-academics-attendance' => $manifest,
        ]);
    }
}
