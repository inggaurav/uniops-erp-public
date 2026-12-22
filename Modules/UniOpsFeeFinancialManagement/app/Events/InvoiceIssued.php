<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\UniOpsFeeFinancialManagement\Models\FeeInvoice;

class InvoiceIssued
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public FeeInvoice $invoice
    ) {}
}
