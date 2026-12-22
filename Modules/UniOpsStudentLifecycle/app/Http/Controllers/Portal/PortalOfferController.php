<?php

declare(strict_types=1);

namespace Modules\UniOpsStudentLifecycle\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\UniOpsStudentLifecycle\Models\StudAdmissionOffer;
use Modules\UniOpsStudentLifecycle\Models\StudApplicant;
use Modules\UniOpsStudentLifecycle\Services\AdmissionOfferService;
use Spatie\LaravelPdf\Facades\Pdf;

class PortalOfferController extends Controller
{
    public function __construct(protected AdmissionOfferService $offerService) {}

    protected function resolveApplicant(Request $request): StudApplicant
    {
        $user = $request->user();
        abort_unless($user, 401);

        return StudApplicant::where('user_id', $user->id)
            ->orWhere('primary_email', $user->email)
            ->firstOrFail();
    }

    public function showOffer(Request $request, int $id): Response
    {
        $applicant = $this->resolveApplicant($request);

        $offer = StudAdmissionOffer::whereHas('application', function ($q) use ($applicant) {
            $q->where('applicant_id', $applicant->id);
        })
            ->with(['application.offering.campus', 'program', 'regulation', 'organization'])
            ->findOrFail($id);

        return Inertia::render('UniOps/Portal/MyOffer', [
            'offer' => $offer,
        ]);
    }

    public function accept(Request $request, int $id): RedirectResponse
    {
        $applicant = $this->resolveApplicant($request);

        $offer = StudAdmissionOffer::whereHas('application', function ($q) use ($applicant) {
            $q->where('applicant_id', $applicant->id);
        })->findOrFail($id);

        $this->offerService->acceptOffer($offer);

        return redirect()->back()->with('success', 'Congratulations! You have accepted your admission offer.');
    }

    public function decline(Request $request, int $id): RedirectResponse
    {
        $applicant = $this->resolveApplicant($request);

        $offer = StudAdmissionOffer::whereHas('application', function ($q) use ($applicant) {
            $q->where('applicant_id', $applicant->id);
        })->findOrFail($id);

        $reason = $request->input('reason', 'Declined by applicant');
        $this->offerService->declineOffer($offer, $reason);

        return redirect()->back()->with('success', 'Admission offer declined.');
    }

    public function downloadPdf(Request $request, int $id)
    {
        $applicant = $this->resolveApplicant($request);

        $offer = StudAdmissionOffer::whereHas('application', function ($q) use ($applicant) {
            $q->where('applicant_id', $applicant->id);
        })
            ->with(['application.applicant', 'application.offering.campus', 'program', 'regulation', 'organization'])
            ->findOrFail($id);

        return Pdf::view('pdf.uniops.admission-offer', ['offer' => $offer])
            ->format('a4')
            ->name("admission-offer-{$offer->offer_number}.pdf");
    }
}
