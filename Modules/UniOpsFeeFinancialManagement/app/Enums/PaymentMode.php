<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Enums;

enum PaymentMode: string
{
    case CASH = 'CASH';
    case CHEQUE = 'CHEQUE';
    case DD = 'DD';
    case ONLINE = 'ONLINE';
    case NEFT_RTGS = 'NEFT_RTGS';
    case BANK_TRANSFER = 'BANK_TRANSFER';
}
