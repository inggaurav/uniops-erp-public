<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Idempotent check for crm_webforms if not created by base app
        if (! Schema::hasTable('crm_webforms')) {
            Schema::create('crm_webforms', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
                $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
                $table->string('name');
                $table->string('slug')->unique();
                $table->foreignId('pipeline_id')->nullable()->constrained('crm_pipelines')->nullOnDelete();
                $table->foreignId('stage_id')->nullable()->constrained('crm_stages')->nullOnDelete();
                $table->foreignId('source_id')->nullable()->constrained('crm_sources')->nullOnDelete();
                $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
                $table->json('fields')->nullable();
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        // 2. crm_adm_funnel_stages
        Schema::create('crm_adm_funnel_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stage_id')->constrained('crm_stages')->cascadeOnDelete();
            $table->string('funnel_stage', 50);
            $table->boolean('is_terminal')->default(false);
            $table->unsignedInteger('position')->default(0);
            $table->string('description', 255)->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'stage_id'], 'crm_adm_stage_unique');
            $table->unique(['organization_id', 'workspace_id', 'funnel_stage'], 'crm_adm_ws_funnel_unique');
        });

        // 3. crm_adm_deal_applications
        Schema::create('crm_adm_deal_applications', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('deal_id')->constrained('crm_deals')->cascadeOnDelete();
            $table->foreignId('application_id')->constrained('stud_applications')->cascadeOnDelete();
            $table->foreignId('applicant_id')->nullable()->constrained('stud_applicants')->nullOnDelete();
            $table->foreignId('admission_cycle_id')->nullable()->constrained('stud_admission_cycles')->nullOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained('crm_leads')->nullOnDelete();
            $table->string('current_funnel_stage', 50)->default('ENQUIRY');
            $table->timestamp('stage_synced_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'deal_id'], 'crm_adm_deal_unique');
            $table->unique(['organization_id', 'application_id'], 'crm_adm_app_unique');
            $table->index(['organization_id', 'current_funnel_stage'], 'crm_adm_deal_app_org_stage_idx');
        });

        // 4. crm_adm_loss_logs
        Schema::create('crm_adm_loss_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('deal_id')->constrained('crm_deals')->cascadeOnDelete();
            $table->string('loss_category', 50)->default('OTHER');
            $table->text('loss_reason');
            $table->text('notes')->nullable();
            $table->foreignId('logged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('logged_at');
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'loss_category'], 'crm_adm_loss_org_cat_idx');
            $table->index(['deal_id']);
        });

        // 5. crm_adm_stage_transition_logs
        Schema::create('crm_adm_stage_transition_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('deal_id')->constrained('crm_deals')->cascadeOnDelete();
            $table->string('from_stage', 50)->nullable();
            $table->string('to_stage', 50);
            $table->foreignId('transitioned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['deal_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_adm_stage_transition_logs');
        Schema::dropIfExists('crm_adm_loss_logs');
        Schema::dropIfExists('crm_adm_deal_applications');
        Schema::dropIfExists('crm_adm_funnel_stages');
    }
};
