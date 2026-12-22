<?php

declare(strict_types=1);

namespace Modules\UniOpsStudentLifecycle\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\UniOpsCommunicationNotification\Models\CommInAppNotification;
use Modules\UniOpsFeeFinancialManagement\Models\FeeInvoice;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;

class StudentDashboardController extends Controller
{
    public function dashboard(Request $request): Response
    {
        $student = $this->resolveStudent($request);

        $outstandingFees = FeeInvoice::where('organization_id', $student->organization_id)
            ->where('student_id', $student->id)
            ->whereIn('status', ['unpaid', 'partial', 'overdue'])
            ->sum('outstanding_amount');

        $unreadAnnouncements = CommInAppNotification::where('user_id', $student->user_id)
            ->whereNull('read_at')
            ->count();

        $recentInvoices = FeeInvoice::where('organization_id', $student->organization_id)
            ->where('student_id', $student->id)
            ->latest('invoice_date')
            ->take(5)
            ->get(['id', 'invoice_number', 'invoice_date', 'due_date', 'total_payable', 'outstanding_amount', 'status']);

        $recentAnnouncements = CommInAppNotification::where('user_id', $student->user_id)
            ->latest()
            ->take(5)
            ->get(['id', 'uuid', 'title', 'body', 'category', 'created_at', 'read_at']);

        return Inertia::render('Student/Dashboard', [
            'student' => [
                'id' => $student->id,
                'student_number' => $student->student_number,
                'name' => trim("{$student->first_name} {$student->middle_name} {$student->last_name}"),
                'current_status' => $student->current_status,
                'admission_date' => $student->admission_date,
                'primary_email' => $student->primary_email,
                'primary_phone' => $student->primary_phone,
            ],
            'metrics' => [
                'outstandingFees' => (float) $outstandingFees,
                'unreadAnnouncements' => (int) $unreadAnnouncements,
                'invoicesCount' => FeeInvoice::where('student_id', $student->id)->count(),
            ],
            'recentInvoices' => $recentInvoices,
            'recentAnnouncements' => $recentAnnouncements,
        ]);
    }

    public function profile(Request $request): Response
    {
        $student = $this->resolveStudent($request);

        return Inertia::render('Student/Profile', [
            'student' => $student->only([
                'id', 'uuid', 'student_number', 'first_name', 'middle_name', 'last_name',
                'primary_email', 'primary_phone', 'date_of_birth', 'gender',
                'admission_date', 'current_status', 'entry_type',
                'program_id', 'regulation_id', 'admission_cycle_id',
                'university_id', 'campus_id', 'faculty_id', 'department_id',
            ]),
        ]);
    }

    private function resolveStudent(Request $request): StudStudent
    {
        $student = StudStudent::where('user_id', $request->user()->id)->first();
        abort_unless($student, 404, 'No student record linked to this account.');

        return $student;
    }
}
