<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Services;

class TimetablePermissionContributor
{
    /**
     * @return array<string, array{name: string, description: string, category: string}>
     */
    public function uniOpsPermissions(): array
    {
        return [
            'timetable.periods.view' => [
                'name' => 'View Scheduling Periods',
                'description' => 'View academic scheduling periods and calendar windows',
                'category' => 'Timetable & Scheduling',
            ],
            'timetable.periods.manage' => [
                'name' => 'Manage Scheduling Periods',
                'description' => 'Create, edit, and transition scheduling periods',
                'category' => 'Timetable & Scheduling',
            ],
            'timetable.rooms.view' => [
                'name' => 'View Rooms & Facilities',
                'description' => 'View campus classrooms, labs, and capacities',
                'category' => 'Timetable & Scheduling',
            ],
            'timetable.rooms.manage' => [
                'name' => 'Manage Rooms & Facilities',
                'description' => 'Create, edit, and configure room features and capacities',
                'category' => 'Timetable & Scheduling',
            ],
            'timetable.groups.view' => [
                'name' => 'View Student Groups',
                'description' => 'View cohorts, sections, batches, and lab groups',
                'category' => 'Timetable & Scheduling',
            ],
            'timetable.groups.manage' => [
                'name' => 'Manage Student Groups',
                'description' => 'Create and configure student group hierarchies',
                'category' => 'Timetable & Scheduling',
            ],
            'timetable.deliveries.view' => [
                'name' => 'View Course Deliveries',
                'description' => 'View regulation-scoped course teaching offerings',
                'category' => 'Timetable & Scheduling',
            ],
            'timetable.deliveries.manage' => [
                'name' => 'Manage Course Deliveries',
                'description' => 'Create and configure course deliveries and session requirements',
                'category' => 'Timetable & Scheduling',
            ],
            'timetable.instructors.view' => [
                'name' => 'View Teaching Resources',
                'description' => 'View instructors, faculties, and load constraints',
                'category' => 'Timetable & Scheduling',
            ],
            'timetable.instructors.manage' => [
                'name' => 'Manage Teaching Resources',
                'description' => 'Configure instructors and teaching resource parameters',
                'category' => 'Timetable & Scheduling',
            ],
            'timetable.availability.view' => [
                'name' => 'View Resource Availability',
                'description' => 'View instructor availability and blocked slots',
                'category' => 'Timetable & Scheduling',
            ],
            'timetable.availability.manage' => [
                'name' => 'Manage Resource Availability',
                'description' => 'Configure instructor availability and preferences',
                'category' => 'Timetable & Scheduling',
            ],
            'timetable.plans.view' => [
                'name' => 'View Schedule Plans',
                'description' => 'View draft and published schedule plans',
                'category' => 'Timetable & Scheduling',
            ],
            'timetable.plans.create' => [
                'name' => 'Create Schedule Plans',
                'description' => 'Create new schedule planning drafts',
                'category' => 'Timetable & Scheduling',
            ],
            'timetable.plans.manage' => [
                'name' => 'Manage Schedule Plans',
                'description' => 'Edit, generate, and auto-schedule timetable plans',
                'category' => 'Timetable & Scheduling',
            ],
            'timetable.plans.validate' => [
                'name' => 'Validate Schedule Plans',
                'description' => 'Run completeness and deficit validation on plans',
                'category' => 'Timetable & Scheduling',
            ],
            'timetable.plans.approve' => [
                'name' => 'Approve Schedule Plans',
                'description' => 'Formally approve validated schedule plans',
                'category' => 'Timetable & Scheduling',
            ],
            'timetable.plans.publish' => [
                'name' => 'Publish Timetable Plans',
                'description' => 'Officially publish and release timetables downstream',
                'category' => 'Timetable & Scheduling',
            ],
            'timetable.sessions.view' => [
                'name' => 'View Scheduled Sessions',
                'description' => 'View session allocations across rooms and instructors',
                'category' => 'Timetable & Scheduling',
            ],
            'timetable.sessions.manage' => [
                'name' => 'Manage Scheduled Sessions',
                'description' => 'Allocate, reschedule, and delete session entries',
                'category' => 'Timetable & Scheduling',
            ],
            'timetable.sessions.override' => [
                'name' => 'Override Scheduling Constraints',
                'description' => 'Authorize room capacity or type constraint overrides',
                'category' => 'Timetable & Scheduling',
            ],
            'timetable.audit.view' => [
                'name' => 'View Timetable Audit Logs',
                'description' => 'Inspect timetable modification and exception history',
                'category' => 'Timetable & Scheduling',
            ],
        ];
    }

    /**
     * Alias for compatibility.
     *
     * @return array<string, array{name: string, description: string, category: string}>
     */
    public function permissions(): array
    {
        return $this->uniOpsPermissions();
    }
}
