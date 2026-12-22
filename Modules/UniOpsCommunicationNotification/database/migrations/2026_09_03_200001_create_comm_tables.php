<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comm_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('owning_module');
            $table->boolean('is_critical')->default(false);
            $table->boolean('is_active')->default(true);
            $table->json('merge_field_schema')->nullable();
            $table->json('metadata')->nullable();
            $table->unsignedBigInteger('organization_id')->nullable()->index();
            $table->unsignedBigInteger('workspace_id')->nullable()->index();
            $table->timestamps();

            $table->index(['owning_module', 'is_active']);
        });

        Schema::create('comm_template_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('template_id')->constrained('comm_templates')->cascadeOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->string('channel'); // email, sms, in_app, push, whatsapp
            $table->string('locale', 12)->default('en');
            $table->string('subject')->nullable();
            $table->longText('body');
            $table->string('action_url')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['template_id', 'version', 'channel', 'locale'], 'comm_tmpl_ver_chan_loc_unique');
        });

        Schema::create('comm_template_registrations', function (Blueprint $table) {
            $table->id();
            $table->string('template_key')->unique();
            $table->string('module_alias');
            $table->timestamp('registered_at');
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('comm_dispatches', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('template_id')->nullable()->constrained('comm_templates')->nullOnDelete();
            $table->string('template_key')->index();
            $table->unsignedInteger('template_version')->default(1);
            $table->string('recipient_type')->default('user');
            $table->string('recipient_id')->nullable();
            $table->string('recipient_email')->nullable();
            $table->string('recipient_phone')->nullable();
            $table->string('recipient_push_token')->nullable();
            $table->json('merge_data')->nullable();
            $table->string('idempotency_key')->nullable();
            $table->boolean('is_mandatory')->default(false);
            $table->string('status', 32)->default('queued')->index(); // queued, processing, completed, partial, failed, cancelled
            $table->timestamp('scheduled_at')->nullable()->index();
            $table->unsignedBigInteger('organization_id')->nullable()->index();
            $table->unsignedBigInteger('workspace_id')->nullable()->index();
            $table->unsignedBigInteger('created_by_id')->nullable()->index();
            $table->timestamps();

            $table->index(['recipient_type', 'recipient_id']);
            $table->index(['organization_id', 'idempotency_key']);
        });

        Schema::create('comm_deliveries', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('dispatch_id')->constrained('comm_dispatches')->cascadeOnDelete();
            $table->string('channel', 32); // email, sms, in_app, push
            $table->string('status', 32)->default('queued')->index(); // queued, sending, sent, delivered, failed, bounced, cancelled, suppressed
            $table->string('destination')->nullable();
            $table->string('rendered_subject')->nullable();
            $table->longText('rendered_body')->nullable();
            $table->unsignedInteger('attempts_count')->default(0);
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->string('error_category', 64)->nullable(); // transient, permanent, unconfigured_provider, opt_out, missing_destination
            $table->text('error_message')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['dispatch_id', 'channel']);
        });

        Schema::create('comm_delivery_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_id')->constrained('comm_deliveries')->cascadeOnDelete();
            $table->unsignedInteger('attempt_number');
            $table->string('provider', 64);
            $table->string('provider_message_id')->nullable()->index();
            $table->string('status', 32);
            $table->unsignedSmallInteger('http_status_code')->nullable();
            $table->string('error_category', 64)->nullable();
            $table->text('error_message')->nullable();
            $table->json('response_payload')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['delivery_id', 'attempt_number']);
        });

        Schema::create('comm_in_app_notifications', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->unsignedBigInteger('user_id')->index();
            $table->foreignId('dispatch_id')->nullable()->constrained('comm_dispatches')->nullOnDelete();
            $table->foreignId('delivery_id')->nullable()->constrained('comm_deliveries')->nullOnDelete();
            $table->string('title');
            $table->text('body');
            $table->string('category', 64)->default('general');
            $table->string('related_entity_type')->nullable();
            $table->string('related_entity_id')->nullable();
            $table->string('action_url')->nullable();
            $table->timestamp('read_at')->nullable()->index();
            $table->json('metadata')->nullable();
            $table->unsignedBigInteger('organization_id')->nullable()->index();
            $table->unsignedBigInteger('workspace_id')->nullable()->index();
            $table->timestamps();

            $table->index(['user_id', 'read_at']);
            $table->index(['organization_id', 'workspace_id']);
        });

        Schema::create('comm_recipient_preferences', function (Blueprint $table) {
            $table->id();
            $table->string('recipient_type', 64);
            $table->string('recipient_id');
            $table->string('channel', 32);
            $table->string('category', 64)->default('all');
            $table->boolean('is_enabled')->default(true);
            $table->unsignedBigInteger('organization_id')->nullable()->index();
            $table->unsignedBigInteger('workspace_id')->nullable()->index();
            $table->timestamps();

            $table->unique(['organization_id', 'recipient_type', 'recipient_id', 'channel', 'category'], 'comm_pref_unique_scope');
        });

        Schema::create('comm_preference_audits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->nullable()->index();
            $table->string('recipient_type', 64);
            $table->string('recipient_id');
            $table->string('channel', 32);
            $table->string('category', 64);
            $table->boolean('old_value');
            $table->boolean('new_value');
            $table->unsignedBigInteger('changed_by_user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comm_preference_audits');
        Schema::dropIfExists('comm_recipient_preferences');
        Schema::dropIfExists('comm_in_app_notifications');
        Schema::dropIfExists('comm_delivery_attempts');
        Schema::dropIfExists('comm_deliveries');
        Schema::dropIfExists('comm_dispatches');
        Schema::dropIfExists('comm_template_registrations');
        Schema::dropIfExists('comm_template_versions');
        Schema::dropIfExists('comm_templates');
    }
};
