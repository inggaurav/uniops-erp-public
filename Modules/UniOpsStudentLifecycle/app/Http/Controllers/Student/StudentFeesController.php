<?php

declare(strict_types=1);

namespace Modules\UniOpsStudentLifecycle\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\UniOpsFeeFinancialManagement\Models\FeeInvoice;
use Modules\UniOpsFeeFinancialManagement\Models\FeePayment;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;

class StudentFeesController extends Controller
{
    public function index(Request $request): Response
    {
        $student = $this->resolveStudent($request);

        $invoices = FeeInvoice::where('organization_id', $student->organization_id)
            ->where('student_id', $student->id)
            ->latest('invoice_date')
            ->paginate(20);

        $summary = [
            'total_billed' => (float) FeeInvoice::where('student_id', $student->id)->sum('total_payable'),
            'total_paid' => (float) FeeInvoice::where('student_id', $student->id)->sum('paid_amount'),
            'total_outstanding' => (float) FeeInvoice::where('student_id', $student->id)->sum('outstanding_amount'),
            'overdue_count' => FeeInvoice::where('student_id', $student->id)->where('status', 'overdue')->count(),
        ];

        return Inertia::render('Student/MyFees', [
            'invoices' => $invoices,
            'summary' => $summary,
        ]);
    }

    public function show(Request $request, int $id): Response
    {
        $student = $this->resolveStudent($request);

        $invoice = FeeInvoice::where('organization_id', $student->organization_id)
            ->where('student_id', $student->id)
            ->where('id', $id)
            ->firstOrFail();

        $items = $invoice->items()->get() ?? collect();

        $payments = FeePayment::where('organization_id', $student->organization_id)
            ->where('student_id', $student->id)
            ->whereHas('allocations', fn ($q) => $q->where('fee_invoice_id', $invoice->id))
            ->latest('payment_date')
            ->get(['id', 'payment_number', 'payment_date', 'amount', 'method', 'status']);

        return Inertia::render('Student/InvoiceDetail', [
            'invoice' => $invoice,
            'items' => $items,
            'payments' => $payments,
        ]);
    }

    private function resolveStudent(Request $request): StudStudent
    {
        $student = StudStudent::where('user_id', $request->user()->id)->first();
        abort_unless($student, 404, 'No student record linked to this account.');

        return $student;
    }
}
