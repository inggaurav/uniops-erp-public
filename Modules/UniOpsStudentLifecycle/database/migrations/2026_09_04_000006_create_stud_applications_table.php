<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stud_applications', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->unsignedBigInteger('organization_id')->index();
            $table->unsignedBigInteger('workspace_id')->nullable()->index();
            $table->unsignedBigInteger('applicant_id')->index();
            $table->unsignedBigInteger('admission_cycle_id')->index();
            $table->unsignedBigInteger('admission_offering_id')->index();
            $table->string('application_number', 60)->index();
            $table->string('status', 40)->default('DRAFT')->index();
            $table->dateTime('submitted_at')->nullable();
            $table->string('source_channel', 50)->default('PORTAL');
            $table->string('current_stage', 50)->default('INITIATED');
            $table->string('decision_status', 50)->default('PENDING');
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->foreign('applicant_id')
                ->references('id')
                ->on('stud_applicants')
                ->cascadeOnDelete();

            $table->foreign('admission_cycle_id')
                ->references('id')
                ->on('stud_admission_cycles')
                ->cascadeOnDelete();

            $table->foreign('admission_offering_id')
                ->references('id')
                ->on('stud_admission_offerings')
                ->cascadeOnDelete();

            $table->unique(['organization_id', 'application_number'], 'stud_app_number_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stud_applications');
    }
};
