<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\UniOpsCommunicationNotification\Services\TemplateRegistry;
use Modules\UniOpsDocumentManagement\Services\DocumentTypeRegistry;
use Modules\UniOpsFeeFinancialManagement\Services\ConcessionService;
use Modules\UniOpsFeeFinancialManagement\Services\FeeChargeService;
use Modules\UniOpsFeeFinancialManagement\Services\FeeDuesService;
use Modules\UniOpsFeeFinancialManagement\Services\FeePermissionContributor;
use Modules\UniOpsFeeFinancialManagement\Services\FeeSequenceService;
use Modules\UniOpsFeeFinancialManagement\Services\FeeStructureService;
use Modules\UniOpsFeeFinancialManagement\Services\InvoiceService;
use Modules\UniOpsFeeFinancialManagement\Services\PaymentService;
use Modules\UniOpsFeeFinancialManagement\Services\ReceiptService;
use Modules\UniOpsFeeFinancialManagement\Services\RefundService;
use Modules\UniOpsFeeFinancialManagement\Services\StudentFeeLedgerService;
use Modules\UniOpsSecurityRbac\Services\PermissionRegistry;

class UniOpsFeeFinancialManagementServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'UniOpsFeeFinancialManagement';

    public function register(): void
    {
        $this->app->singleton(FeeSequenceService::class);
        $this->app->singleton(FeeStructureService::class);
        $this->app->singleton(FeeChargeService::class);
        $this->app->singleton(InvoiceService::class);
        $this->app->singleton(PaymentService::class);
        $this->app->singleton(ReceiptService::class);
        $this->app->singleton(RefundService::class);
        $this->app->singleton(ConcessionService::class);
        $this->app->singleton(StudentFeeLedgerService::class);
        $this->app->singleton(FeeDuesService::class);

        $this->app->alias(FeeChargeService::class, 'uniops.fees');
        $this->app->alias(FeeDuesService::class, 'uniops.fees.dues');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../../database/migrations');

        $this->registerRoutes();
        $this->registerRbacPermissions();
        $this->registerCommunicationTemplates();
        $this->registerDocumentTypes();
    }

    protected function registerRoutes(): void
    {
        if (file_exists(__DIR__.'/../../routes/api.php')) {
            Route::prefix('api/v1/fees')
                ->middleware(['api'])
                ->group(__DIR__.'/../../routes/api.php');
        }
    }

    public function registerRbacPermissions(): void
    {
        try {
            if (class_exists(PermissionRegistry::class) && $this->app->bound(PermissionRegistry::class)) {
                /** @var PermissionRegistry $registry */
                $registry = $this->app->make(PermissionRegistry::class);
                $contributor = new FeePermissionContributor;
                $registry->register('uniops-fee-financial-management', $contributor->uniOpsPermissions());
            }
        } catch (\Throwable $e) {
            // Non-blocking during early boot / testing
        }
    }

    public function registerCommunicationTemplates(): void
    {
        try {
            if (class_exists(TemplateRegistry::class) && $this->app->bound(TemplateRegistry::class)) {
                /** @var TemplateRegistry $templateRegistry */
                $templateRegistry = $this->app->make(TemplateRegistry::class);
                $templateRegistry->register('uniops-fee-financial-management', [
                    'fees.invoice_issued' => [
                        'name' => 'Fee Invoice Issued Notification',
                        'description' => 'Notifies student when a fee invoice is issued',
                        'is_critical' => false,
                        'merge_field_schema' => [
                            'student_name' => 'string',
                            'invoice_number' => 'string',
                            'total_payable' => 'string',
                            'due_date' => 'string',
                        ],
                        'channels' => [
                            'in_app' => [
                                'subject' => 'Fee Invoice Issued',
                                'body' => 'Fee invoice {{invoice_number}} of amount {{total_payable}} is due by {{due_date}}.',
                            ],
                        ],
                    ],
                    'fees.payment_received' => [
                        'name' => 'Fee Payment Received Notification',
                        'description' => 'Notifies student when fee payment is confirmed',
                        'is_critical' => false,
                        'merge_field_schema' => [
                            'student_name' => 'string',
                            'receipt_number' => 'string',
                            'amount' => 'string',
                        ],
                        'channels' => [
                            'in_app' => [
                                'subject' => 'Fee Payment Received',
                                'body' => 'Payment of {{amount}} received successfully. Receipt: {{receipt_number}}.',
                            ],
                        ],
                    ],
                ]);
            }
        } catch (\Throwable $e) {
            // Non-blocking
        }
    }

    public function registerDocumentTypes(): void
    {
        try {
            if (class_exists(DocumentTypeRegistry::class) && $this->app->bound(DocumentTypeRegistry::class)) {
                /** @var DocumentTypeRegistry $docRegistry */
                $docRegistry = $this->app->make(DocumentTypeRegistry::class);
                $docRegistry->register('fee_receipt.pdf', [
                    'name' => 'Official Fee Receipt',
                    'category' => 'FINANCE',
                    'is_required' => false,
                ]);
                $docRegistry->register('fee_invoice.pdf', [
                    'name' => 'Fee Demand Note / Invoice',
                    'category' => 'FINANCE',
                    'is_required' => false,
                ]);
            }
        } catch (\Throwable $e) {
            // Non-blocking
        }
    }
}
