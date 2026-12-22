<?php

namespace Modules\UniOpsStudentLifecycle\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\UniOpsStudentLifecycle\Models\StudAdmissionOffer;

class AdmissionOfferAccepted
{
    use Dispatchable, SerializesModels;

    public function __construct(public StudAdmissionOffer $offer) {}

    public function getIdempotencyKey(): string
    {
        return "admission.offer:{$this->offer->id}:accepted";
    }
}
