<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\UniOpsFeeFinancialManagement\Models\FeeReceipt;

class ReceiptIssued
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public FeeReceipt $receipt
    ) {}
}
