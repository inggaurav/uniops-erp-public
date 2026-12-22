<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\UniOpsFeeFinancialManagement\Models\FeeInvoice;
use Modules\UniOpsFeeFinancialManagement\Models\FeePayment;
use Modules\UniOpsFeeFinancialManagement\Models\FeeReceipt;

class PaymentReceived
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public FeePayment $payment,
        public FeeInvoice $invoice,
        public FeeReceipt $receipt
    ) {}
}
