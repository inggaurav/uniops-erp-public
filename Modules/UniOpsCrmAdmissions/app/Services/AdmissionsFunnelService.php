<?php

declare(strict_types=1);

namespace Modules\UniOpsCrmAdmissions\Services;

use App\Models\CrmDeal;
use App\Models\CrmPipeline;
use App\Models\CrmStage;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Modules\UniOpsCrmAdmissions\Enums\AdmissionsFunnelStage;
use Modules\UniOpsCrmAdmissions\Enums\LossCategory;
use Modules\UniOpsCrmAdmissions\Events\AdmissionsDealLost;
use Modules\UniOpsCrmAdmissions\Events\AdmissionsFunnelStageChanged;
use Modules\UniOpsCrmAdmissions\Exceptions\CrossTenantCrmException;
use Modules\UniOpsCrmAdmissions\Exceptions\DealApplicationConflictException;
use Modules\UniOpsCrmAdmissions\Exceptions\InvalidStageTransitionException;
use Modules\UniOpsCrmAdmissions\Models\CrmAdmDealApplication;
use Modules\UniOpsCrmAdmissions\Models\CrmAdmFunnelStage;
use Modules\UniOpsCrmAdmissions\Models\CrmAdmLossLog;
use Modules\UniOpsCrmAdmissions\Models\CrmAdmStageTransitionLog;
use Modules\UniOpsStudentLifecycle\Models\StudApplication;

class AdmissionsFunnelService
{
    /**
     * Map a CRM Pipeline stage to an admissions funnel stage.
     */
    public function configureStageMapping(
        int $organizationId,
        int $workspaceId,
        int $stageId,
        AdmissionsFunnelStage $funnelStage,
        ?string $description = null
    ): CrmAdmFunnelStage {
        $crmStage = CrmStage::findOrFail($stageId);
        $pipeline = CrmPipeline::find($crmStage->pipeline_id);

        if ($pipeline && (int) $pipeline->organization_id !== $organizationId) {
            throw new CrossTenantCrmException('Stage does not belong to specified organization.');
        }

        if ($pipeline && $pipeline->workspace_id !== null && (int) $pipeline->workspace_id !== $workspaceId) {
            throw new CrossTenantCrmException('Stage does not belong to specified workspace.');
        }

        return CrmAdmFunnelStage::updateOrCreate(
            [
                'organization_id' => $organizationId,
                'stage_id' => $stageId,
            ],
            [
                'workspace_id' => $workspaceId,
                'funnel_stage' => $funnelStage,
                'is_terminal' => $funnelStage->isTerminal(),
                'position' => $crmStage->position ?? 0,
                'description' => $description,
            ]
        );
    }

    /**
     * Get mapped funnel stage for a given CRM stage.
     */
    public function getFunnelStageForCrmStage(int $organizationId, int $stageId): ?AdmissionsFunnelStage
    {
        $mapping = CrmAdmFunnelStage::where('organization_id', $organizationId)
            ->where('stage_id', $stageId)
            ->first();

        return $mapping ? $mapping->funnel_stage : null;
    }

    /**
     * Explicitly link an existing CRM Deal to a Student Lifecycle Application.
     */
    public function linkDealToApplication(
        CrmDeal $deal,
        StudApplication $application,
        ?AdmissionsFunnelStage $initialStage = null
    ): CrmAdmDealApplication {
        if ((int) $deal->organization_id !== (int) $application->organization_id) {
            throw new CrossTenantCrmException('Cross-tenant deal and application linkage rejected.');
        }

        if ($deal->workspace_id !== null && $application->workspace_id !== null && (int) $deal->workspace_id !== (int) $application->workspace_id) {
            throw new CrossTenantCrmException('Cross-workspace deal and application linkage rejected.');
        }

        $stage = $initialStage ?? AdmissionsFunnelStage::APPLICATION_STARTED;

        return DB::transaction(function () use ($deal, $application, $stage) {
            $existing = CrmAdmDealApplication::where('organization_id', $deal->organization_id)
                ->where(function ($q) use ($deal, $application) {
                    $q->where('deal_id', $deal->id)
                        ->orWhere('application_id', $application->id);
                })
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if ($existing->deal_id === $deal->id && $existing->application_id === $application->id) {
                    return $existing;
                }
                throw new DealApplicationConflictException('Deal or Application is already linked to another record.');
            }

            try {
                return CrmAdmDealApplication::create([
                    'organization_id' => $deal->organization_id,
                    'workspace_id' => $deal->workspace_id,
                    'deal_id' => $deal->id,
                    'application_id' => $application->id,
                    'applicant_id' => $application->applicant_id,
                    'admission_cycle_id' => $application->admission_cycle_id,
                    'lead_id' => $deal->lead_id,
                    'current_funnel_stage' => $stage,
                    'stage_synced_at' => now(),
                ]);
            } catch (QueryException $e) {
                $recheck = CrmAdmDealApplication::where('organization_id', $deal->organization_id)
                    ->where('deal_id', $deal->id)
                    ->where('application_id', $application->id)
                    ->first();
                if ($recheck) {
                    return $recheck;
                }
                throw new DealApplicationConflictException('Deal or Application conflict occurred during concurrent linkage.');
            }
        });
    }

    /**
     * Transition a Deal-Application record through the admissions funnel.
     */
    public function transitionStage(
        CrmAdmDealApplication $dealApp,
        AdmissionsFunnelStage $targetStage,
        ?User $actor = null,
        ?string $notes = null,
        ?int $contextOrganizationId = null
    ): CrmAdmDealApplication {
        $expectedOrgId = $contextOrganizationId ?? $actor?->current_organization_id;
        if ($expectedOrgId !== null && (int) $dealApp->organization_id !== (int) $expectedOrgId) {
            throw new CrossTenantCrmException('Tenant mismatch on deal application transition.');
        }

        $currentStage = $dealApp->current_funnel_stage;

        if ($currentStage === $targetStage) {
            return $dealApp;
        }

        if ($currentStage->isTerminal()) {
            throw new InvalidStageTransitionException(
                "Cannot transition from terminal stage {$currentStage->value} to {$targetStage->value}."
            );
        }

        $allowedNext = $currentStage->allowedNextStages();
        if (! in_array($targetStage, $allowedNext, true)) {
            throw new InvalidStageTransitionException(
                "Transition from {$currentStage->value} to {$targetStage->value} is not permitted."
            );
        }

        return DB::transaction(function () use ($dealApp, $currentStage, $targetStage, $actor, $notes) {
            $dealApp->current_funnel_stage = $targetStage;
            $dealApp->stage_synced_at = now();
            $dealApp->save();

            // Record transition log
            CrmAdmStageTransitionLog::create([
                'organization_id' => $dealApp->organization_id,
                'workspace_id' => $dealApp->workspace_id,
                'deal_id' => $dealApp->deal_id,
                'from_stage' => $currentStage,
                'to_stage' => $targetStage,
                'transitioned_by' => $actor?->id,
                'notes' => $notes,
            ]);

            // Sync with CRM Deal status
            $deal = $dealApp->deal;
            if ($deal) {
                if ($targetStage === AdmissionsFunnelStage::ENROLLED) {
                    $deal->status = 'won';
                    $deal->closed_at = now();
                    $deal->save();
                } elseif (in_array($targetStage, [AdmissionsFunnelStage::LOST, AdmissionsFunnelStage::REJECTED, AdmissionsFunnelStage::WITHDRAWN], true)) {
                    $deal->status = 'lost';
                    $deal->closed_at = now();
                    if ($notes && empty($deal->loss_reason)) {
                        $deal->loss_reason = $notes;
                    }
                    $deal->save();
                }
            }

            event(new AdmissionsFunnelStageChanged($dealApp, $currentStage, $targetStage));

            return $dealApp;
        });
    }

    /**
     * Record a deal loss and log reason / category.
     */
    public function recordLoss(
        CrmDeal $deal,
        LossCategory $category,
        string $reason,
        ?User $actor = null,
        ?string $notes = null,
        ?int $contextOrganizationId = null
    ): CrmAdmLossLog {
        $expectedOrgId = $contextOrganizationId ?? $actor?->current_organization_id;
        if ($expectedOrgId !== null && (int) $deal->organization_id !== (int) $expectedOrgId) {
            throw new CrossTenantCrmException('Tenant mismatch on deal loss recording.');
        }

        return DB::transaction(function () use ($deal, $category, $reason, $actor, $notes) {
            $deal->status = 'lost';
            $deal->closed_at = now();
            $deal->loss_reason = $reason;
            $deal->save();

            $dealApp = CrmAdmDealApplication::where('organization_id', $deal->organization_id)
                ->where('deal_id', $deal->id)
                ->first();

            if ($dealApp && ! $dealApp->current_funnel_stage->isTerminal()) {
                $dealApp->current_funnel_stage = AdmissionsFunnelStage::LOST;
                $dealApp->stage_synced_at = now();
                $dealApp->save();

                CrmAdmStageTransitionLog::create([
                    'organization_id' => $deal->organization_id,
                    'workspace_id' => $deal->workspace_id,
                    'deal_id' => $deal->id,
                    'from_stage' => $dealApp->getOriginal('current_funnel_stage'),
                    'to_stage' => AdmissionsFunnelStage::LOST,
                    'transitioned_by' => $actor?->id,
                    'notes' => $reason,
                ]);
            }

            $lossLog = CrmAdmLossLog::create([
                'organization_id' => $deal->organization_id,
                'workspace_id' => $deal->workspace_id,
                'deal_id' => $deal->id,
                'loss_category' => $category,
                'loss_reason' => $reason,
                'notes' => $notes,
                'logged_by' => $actor?->id,
                'logged_at' => now(),
            ]);

            event(new AdmissionsDealLost($lossLog));

            return $lossLog;
        });
    }

    /**
     * Aggregate funnel stage metrics for tenant workspace.
     */
    public function getFunnelMetrics(int $organizationId, int $workspaceId): array
    {
        $stageCounts = CrmAdmDealApplication::where('organization_id', $organizationId)
            ->where('workspace_id', $workspaceId)
            ->select('current_funnel_stage', DB::raw('count(*) as count'))
            ->groupBy('current_funnel_stage')
            ->pluck('count', 'current_funnel_stage')
            ->toArray();

        $lossCounts = CrmAdmLossLog::where('organization_id', $organizationId)
            ->where('workspace_id', $workspaceId)
            ->select('loss_category', DB::raw('count(*) as count'))
            ->groupBy('loss_category')
            ->pluck('count', 'loss_category')
            ->toArray();

        return [
            'stages' => $stageCounts,
            'losses' => $lossCounts,
            'total_admissions_deals' => array_sum($stageCounts),
            'total_losses' => array_sum($lossCounts),
        ];
    }
}
