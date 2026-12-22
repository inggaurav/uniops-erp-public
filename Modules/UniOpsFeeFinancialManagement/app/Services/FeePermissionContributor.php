<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Services;

class FeePermissionContributor
{
    /**
     * @return array<string, array{name: string, description: string, category: string}>
     */
    public function uniOpsPermissions(): array
    {
        return [
            'fees.structures.view' => [
                'name' => 'View Fee Structures',
                'description' => 'View fee structures, versions, categories, and heads',
                'category' => 'Fee & Financial Management',
            ],
            'fees.structures.manage' => [
                'name' => 'Manage Fee Structures',
                'description' => 'Create, edit, version, and publish fee structures',
                'category' => 'Fee & Financial Management',
            ],
            'fees.charges.generate' => [
                'name' => 'Generate Fee Charges',
                'description' => 'Generate student fee assignments and demand notes',
                'category' => 'Fee & Financial Management',
            ],
            'fees.invoices.view' => [
                'name' => 'View Invoices',
                'description' => 'View issued fee invoices and outstanding balances',
                'category' => 'Fee & Financial Management',
            ],
            'fees.payments.collect' => [
                'name' => 'Collect Payments',
                'description' => 'Record and allocate student fee payments',
                'category' => 'Fee & Financial Management',
            ],
            'fees.receipts.view' => [
                'name' => 'View Fee Receipts',
                'description' => 'View and print official fee receipts',
                'category' => 'Fee & Financial Management',
            ],
            'fees.refunds.process' => [
                'name' => 'Process Fee Refunds',
                'description' => 'Approve and execute refunds against paid fees',
                'category' => 'Fee & Financial Management',
            ],
            'fees.concessions.apply' => [
                'name' => 'Apply Concessions & Scholarships',
                'description' => 'Submit student fee concessions, waivers, and scholarships',
                'category' => 'Fee & Financial Management',
            ],
            'fees.concessions.approve' => [
                'name' => 'Approve Fee Concessions',
                'description' => 'Sanction and approve fee concessions and waivers',
                'category' => 'Fee & Financial Management',
            ],
            'fees.fines.manage' => [
                'name' => 'Manage Late Fines',
                'description' => 'Apply or waive late payment penalties and fines',
                'category' => 'Fee & Financial Management',
            ],
            'fees.ledger.view' => [
                'name' => 'View Student Fee Ledger',
                'description' => 'Audit append-only receivables ledger and balances',
                'category' => 'Fee & Financial Management',
            ],
            'fees.reports.view' => [
                'name' => 'View Financial Reports',
                'description' => 'Generate fee collection, defaulter, and reconciliation reports',
                'category' => 'Fee & Financial Management',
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
