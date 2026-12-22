<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Workspace;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Modules\UniOpsCommunicationNotification\Models\CommDelivery;
use Modules\UniOpsCommunicationNotification\Models\CommDispatch;
use Modules\UniOpsCommunicationNotification\Models\CommInAppNotification;
use Modules\UniOpsCommunicationNotification\Models\CommTemplate;
use Modules\UniOpsCurriculumRegulation\Models\CurrCourse;
use Modules\UniOpsCurriculumRegulation\Models\CurrGradingScheme;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgram;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgramOffering;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulation;
use Modules\UniOpsDocumentManagement\Models\DocsDocument;
use Modules\UniOpsDocumentManagement\Models\DocsFolder;
use Modules\UniOpsDocumentManagement\Models\DocsShare;
use Modules\UniOpsFeeFinancialManagement\Models\FeeCategory;
use Modules\UniOpsFeeFinancialManagement\Models\FeeHead;
use Modules\UniOpsFeeFinancialManagement\Models\FeeInvoice;
use Modules\UniOpsFeeFinancialManagement\Models\FeePayment;
use Modules\UniOpsFeeFinancialManagement\Models\FeeReceipt;
use Modules\UniOpsFeeFinancialManagement\Models\FeeStructure;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsInstitutionalHierarchy\Models\Department;
use Modules\UniOpsInstitutionalHierarchy\Models\Faculty;
use Modules\UniOpsInstitutionalHierarchy\Models\University;
use Modules\UniOpsSecurityRbac\Models\PermissionRegistration;
use Modules\UniOpsSecurityRbac\Models\RbacAuditEvent;
use Modules\UniOpsSecurityRbac\Models\ScopedRoleAssignment;
use Modules\UniOpsStudentLifecycle\Models\StudAdmissionCycle;
use Modules\UniOpsStudentLifecycle\Models\StudAdmissionOffer;
use Modules\UniOpsStudentLifecycle\Models\StudApplicant;
use Modules\UniOpsStudentLifecycle\Models\StudApplication;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;
use Modules\UniOpsTimetableScheduling\Models\TtRoom;
use Modules\UniOpsTimetableScheduling\Models\TtScheduledSession;
use Modules\UniOpsTimetableScheduling\Models\TtSchedulingPeriod;
use Modules\UniOpsTimetableScheduling\Models\TtTeachingResource;
use Modules\UniOpsTimetableScheduling\Models\TtTimeSlot;

/**
 * Generic Inertia index-page controller for the 8 UniOps modules.
 * Mirrors the base ModuleSectionController pattern: match on the {section}
 * segment, resolve a title/columns/records tuple, render ModuleSection.tsx.
 *
 * UniOps models scope by organization_id (not workspace_id like base models),
 * because universities/campuses/programs are cross-workspace within an org.
 */
class UniOpsModuleSectionController extends Controller
{
    public function institutional(Request $request, string $section)
    {
        $orgId = $this->orgId($request);

        [$title, $description, $columns, $records] = match ($section) {
            'universities' => [
                'Universities',
                'Universities / trusts registered under this organization.',
                ['id', 'name', 'code', 'legal_name', 'country', 'state', 'is_active'],
                University::where('organization_id', $orgId)->latest()->paginate(30),
            ],
            'campuses' => [
                'Campuses',
                'Physical or virtual campuses across your universities.',
                ['id', 'name', 'code', 'university_id', 'city', 'state', 'is_active'],
                Campus::where('organization_id', $orgId)->with('university:id,name')->latest()->paginate(30),
            ],
            'faculties' => [
                'Faculties / Schools',
                'Academic faculties or schools under a campus.',
                ['id', 'name', 'code', 'campus_id', 'dean_name', 'is_active'],
                Faculty::where('organization_id', $orgId)->with('campus:id,name')->latest()->paginate(30),
            ],
            'departments' => [
                'Departments',
                'Departments within faculties.',
                ['id', 'name', 'code', 'faculty_id', 'head_name', 'is_active'],
                Department::where('organization_id', $orgId)->with('faculty:id,name')->latest()->paginate(30),
            ],
            default => abort(404),
        };

        return $this->render($request, 'Institutional Hierarchy', $section, $title, $description, $columns, $records, '/uniops/institutional/universities', 'workspace.view');
    }

    public function curriculum(Request $request, string $section)
    {
        $orgId = $this->orgId($request);

        [$title, $description, $columns, $records] = match ($section) {
            'programs' => [
                'Academic Programs',
                'Degree, diploma and certificate programs.',
                ['id', 'name', 'code', 'level', 'duration_years', 'is_active'],
                CurrProgram::where('organization_id', $orgId)->latest()->paginate(30),
            ],
            'offerings' => [
                'Program Offerings',
                'Campus × cycle offerings of a program.',
                ['id', 'program_id', 'campus_id', 'intake_year', 'seats', 'is_active'],
                CurrProgramOffering::where('organization_id', $orgId)->with(['program:id,name', 'campus:id,name'])->latest()->paginate(30),
            ],
            'regulations' => [
                'Regulations',
                'Versioned curricula tied to programs and intake years.',
                ['id', 'name', 'code', 'program_id', 'effective_from_year', 'status'],
                CurrRegulation::where('organization_id', $orgId)->with('program:id,name')->latest()->paginate(30),
            ],
            'courses' => [
                'Courses',
                'Course catalog across regulations.',
                ['id', 'code', 'title', 'credits', 'course_type', 'is_active'],
                CurrCourse::where('organization_id', $orgId)->latest()->paginate(30),
            ],
            'grading' => [
                'Grading Schemes',
                'Grading scales (A/B/C, GPA, percentage).',
                ['id', 'name', 'scale_type', 'min_passing_grade', 'is_active'],
                CurrGradingScheme::where('organization_id', $orgId)->latest()->paginate(30),
            ],
            default => abort(404),
        };

        return $this->render($request, 'Curriculum & Regulation', $section, $title, $description, $columns, $records, '/uniops/curriculum/programs', 'workspace.view');
    }

    public function students(Request $request, string $section)
    {
        $orgId = $this->orgId($request);

        [$title, $description, $columns, $records] = match ($section) {
            'cycles' => [
                'Admission Cycles',
                'Intake cycles (e.g. Fall 2026) that gate offer issuance.',
                ['id', 'name', 'code', 'academic_year', 'starts_at', 'ends_at', 'status'],
                StudAdmissionCycle::where('organization_id', $orgId)->latest()->paginate(30),
            ],
            'applicants' => [
                'Applicants',
                'People who have registered on the admissions portal.',
                ['id', 'first_name', 'last_name', 'primary_email', 'primary_phone', 'nationality'],
                StudApplicant::where('organization_id', $orgId)->latest()->paginate(30),
            ],
            'applications' => [
                'Applications',
                'Applications submitted against admission cycles / program offerings.',
                ['id', 'application_number', 'applicant_id', 'admission_offering_id', 'stage', 'status'],
                StudApplication::where('organization_id', $orgId)->with('applicant:id,first_name,last_name')->latest()->paginate(30),
            ],
            'offers' => [
                'Admission Offers',
                'Offers issued to applicants; track acceptance and expiry.',
                ['id', 'offer_number', 'application_id', 'status', 'expires_at', 'accepted_at'],
                StudAdmissionOffer::where('organization_id', $orgId)->latest()->paginate(30),
            ],
            'students' => [
                'Students',
                'Registered students (post-conversion from admission offer).',
                ['id', 'student_number', 'first_name', 'last_name', 'program_id', 'current_status'],
                StudStudent::where('organization_id', $orgId)->latest()->paginate(30),
            ],
            default => abort(404),
        };

        return $this->render($request, 'Student Lifecycle', $section, $title, $description, $columns, $records, '/uniops/students/applicants', 'workspace.view');
    }

    public function fees(Request $request, string $section)
    {
        $orgId = $this->orgId($request);

        [$title, $description, $columns, $records] = match ($section) {
            'categories' => [
                'Fee Categories',
                'Top-level fee groupings (Tuition, Hostel, Transport, …).',
                ['id', 'name', 'code', 'is_active'],
                FeeCategory::where('organization_id', $orgId)->latest()->paginate(30),
            ],
            'heads' => [
                'Fee Heads',
                'Individual fee line items under categories.',
                ['id', 'name', 'code', 'category_id', 'is_active'],
                FeeHead::where('organization_id', $orgId)->with('category:id,name')->latest()->paginate(30),
            ],
            'structures' => [
                'Fee Structures',
                'Per-program versioned fee configurations.',
                ['id', 'name', 'program_id', 'academic_year', 'is_active'],
                FeeStructure::where('organization_id', $orgId)->latest()->paginate(30),
            ],
            'invoices' => [
                'Invoices',
                'Fee invoices raised against students.',
                ['id', 'invoice_number', 'student_id', 'invoice_date', 'due_date', 'total_amount', 'status'],
                FeeInvoice::where('organization_id', $orgId)->latest()->paginate(30),
            ],
            'payments' => [
                'Payments',
                'Payments received against invoices.',
                ['id', 'payment_number', 'student_id', 'payment_date', 'amount', 'method', 'status'],
                FeePayment::where('organization_id', $orgId)->latest()->paginate(30),
            ],
            'receipts' => [
                'Receipts',
                'Formal receipts issued for reconciled payments.',
                ['id', 'receipt_number', 'payment_id', 'issued_at'],
                FeeReceipt::where('organization_id', $orgId)->latest()->paginate(30),
            ],
            default => abort(404),
        };

        return $this->render($request, 'Fee & Financial', $section, $title, $description, $columns, $records, '/uniops/fees/invoices', 'workspace.view');
    }

    public function timetable(Request $request, string $section)
    {
        $orgId = $this->orgId($request);

        [$title, $description, $columns, $records] = match ($section) {
            'periods' => [
                'Scheduling Periods',
                'Term / semester windows within which timetables run.',
                ['id', 'name', 'code', 'academic_year', 'starts_at', 'ends_at', 'status'],
                TtSchedulingPeriod::where('organization_id', $orgId)->latest()->paginate(30),
            ],
            'time-slots' => [
                'Time Slots',
                'Reusable time-of-day slots (e.g. 09:00–10:00).',
                ['id', 'day_of_week', 'start_time', 'end_time', 'is_active'],
                TtTimeSlot::where('organization_id', $orgId)->latest()->paginate(30),
            ],
            'rooms' => [
                'Rooms',
                'Physical / virtual rooms available for scheduling.',
                ['id', 'name', 'code', 'campus_id', 'capacity', 'room_type', 'is_active'],
                TtRoom::where('organization_id', $orgId)->latest()->paginate(30),
            ],
            'resources' => [
                'Teaching Resources',
                'Instructors and teaching resources.',
                ['id', 'name', 'employee_id', 'max_daily_sessions', 'max_weekly_minutes', 'is_active'],
                TtTeachingResource::where('organization_id', $orgId)->latest()->paginate(30),
            ],
            'sessions' => [
                'Scheduled Sessions',
                'Concrete class sessions after a plan is published.',
                ['id', 'schedule_plan_id', 'course_delivery_id', 'room_id', 'time_slot_id', 'session_date'],
                TtScheduledSession::where('organization_id', $orgId)->latest()->paginate(30),
            ],
            default => abort(404),
        };

        return $this->render($request, 'Timetable & Scheduling', $section, $title, $description, $columns, $records, '/uniops/timetable/periods', 'workspace.view');
    }

    public function documents(Request $request, string $section)
    {
        $orgId = $this->orgId($request);

        [$title, $description, $columns, $records] = match ($section) {
            'documents' => [
                'Documents',
                'Uploaded documents across student, staff and admin lockers.',
                ['id', 'uuid', 'title', 'document_type', 'owner_id', 'created_at'],
                DocsDocument::where('organization_id', $orgId)->latest()->paginate(30),
            ],
            'folders' => [
                'Folders',
                'Organized folder tree per tenant.',
                ['id', 'name', 'parent_id', 'is_system', 'created_at'],
                DocsFolder::where('organization_id', $orgId)->latest()->paginate(30),
            ],
            'shares' => [
                'Shares',
                'Public/private shares granting access to documents.',
                ['id', 'document_id', 'shared_with_email', 'expires_at', 'revoked_at'],
                DocsShare::where('organization_id', $orgId)->latest()->paginate(30),
            ],
            default => abort(404),
        };

        return $this->render($request, 'Document Management', $section, $title, $description, $columns, $records, '/uniops/documents/documents', 'workspace.view');
    }

    public function communications(Request $request, string $section)
    {
        $orgId = $this->orgId($request);

        [$title, $description, $columns, $records] = match ($section) {
            'templates' => [
                'Templates',
                'Multi-channel message templates and their versions.',
                ['id', 'code', 'name', 'channel', 'status'],
                CommTemplate::where('organization_id', $orgId)->latest()->paginate(30),
            ],
            'dispatches' => [
                'Dispatches',
                'Outbound messages queued or sent via any channel.',
                ['id', 'template_code', 'channel', 'status', 'created_at'],
                CommDispatch::where('organization_id', $orgId)->latest()->paginate(30),
            ],
            'deliveries' => [
                'Deliveries',
                'Per-recipient delivery attempts and outcomes.',
                ['id', 'dispatch_id', 'recipient', 'channel', 'status', 'delivered_at'],
                CommDelivery::where('organization_id', $orgId)->latest()->paginate(30),
            ],
            'in-app' => [
                'In-App Notifications',
                'Notifications delivered inside the app.',
                ['id', 'recipient_id', 'title', 'read_at', 'created_at'],
                CommInAppNotification::where('organization_id', $orgId)->latest()->paginate(30),
            ],
            default => abort(404),
        };

        return $this->render($request, 'Communications', $section, $title, $description, $columns, $records, '/uniops/communications/dispatches', 'workspace.view');
    }

    public function security(Request $request, string $section)
    {
        $orgId = $this->orgId($request);

        [$title, $description, $columns, $records] = match ($section) {
            'role-assignments' => [
                'Scoped Role Assignments',
                'Users granted UniOps roles scoped by university / campus / department.',
                ['id', 'user_id', 'role_name', 'scope_type', 'scope_id', 'assigned_by'],
                ScopedRoleAssignment::where('organization_id', $orgId)->latest()->paginate(30),
            ],
            'permissions' => [
                'Permission Registry',
                'Permissions contributed by each installed UniOps module.',
                ['id', 'module_alias', 'permission_name', 'category', 'registered_at'],
                PermissionRegistration::where('organization_id', $orgId)->latest()->paginate(30),
            ],
            'audit' => [
                'Security Audit Log',
                'Every role/permission mutation is journaled here.',
                ['id', 'user_id', 'action', 'subject_type', 'subject_id', 'created_at'],
                RbacAuditEvent::where('organization_id', $orgId)->latest()->paginate(30),
            ],
            default => abort(404),
        };

        return $this->render($request, 'Security & RBAC', $section, $title, $description, $columns, $records, '/uniops/security/role-assignments', 'workspace.view');
    }

    private function render(Request $request, string $module, string $section, string $title, string $description, array $columns, $records, string $moduleHref, string $viewPermission)
    {
        $workspace = Workspace::with('organization')->find($request->session()->get('active_workspace_id'));
        abort_unless($workspace && $request->user()->canInWorkspace($viewPermission, $workspace), 403);

        return Inertia::render('ModuleSection', [
            'module' => $module,
            'section' => $section,
            'title' => $title,
            'description' => $description,
            'columns' => $columns,
            'records' => $records,
            'canManage' => false,
            'lookups' => [],
            'breadcrumbs' => [
                ['label' => 'UniOps', 'href' => '/uniops/institutional/universities'],
                ['label' => $module, 'href' => $moduleHref],
                ['label' => $title],
            ],
        ]);
    }

    private function orgId(Request $request): int
    {
        $orgId = (int) $request->session()->get('active_organization_id');
        abort_unless($orgId > 0, 403, 'No active organization context.');

        return $orgId;
    }
}
