<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. tt_scheduling_periods
        Schema::create('tt_scheduling_periods', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained('organizations');
            $table->foreignId('university_id')->nullable()->constrained('inst_universities');
            $table->foreignId('campus_id')->constrained('inst_campuses');
            $table->string('code', 50);
            $table->string('name', 200);
            $table->string('academic_year', 20);
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 20)->default('DRAFT');
            $table->string('timezone', 50)->default('Asia/Kolkata');
            $table->json('working_days')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('published_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'campus_id', 'code']);
        });

        // 2. tt_time_slots
        Schema::create('tt_time_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations');
            $table->foreignId('campus_id')->constrained('inst_campuses');
            $table->foreignId('scheduling_period_id')->nullable()->constrained('tt_scheduling_periods');
            $table->string('code', 30);
            $table->string('label', 100);
            $table->time('start_time');
            $table->time('end_time');
            $table->string('slot_type', 20)->default('TEACHING');
            $table->integer('sequence')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['organization_id', 'campus_id', 'scheduling_period_id', 'code'], 'tt_time_slots_org_camp_sp_code_unique');
        });

        // 3. tt_rooms
        Schema::create('tt_rooms', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained('organizations');
            $table->foreignId('university_id')->nullable()->constrained('inst_universities');
            $table->foreignId('campus_id')->constrained('inst_campuses');
            $table->string('building', 100)->nullable();
            $table->string('floor', 20)->nullable();
            $table->string('code', 50);
            $table->string('name', 200);
            $table->string('room_type', 30)->default('LECTURE_ROOM');
            $table->unsignedInteger('capacity')->default(0);
            $table->boolean('is_accessible')->default(false);
            $table->boolean('is_active')->default(true);
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'campus_id', 'code']);
        });

        // 4. tt_room_features
        Schema::create('tt_room_features', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations');
            $table->string('code', 50);
            $table->string('name', 200);
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'code']);
        });

        // 5. tt_room_feature_assignments
        Schema::create('tt_room_feature_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained('tt_rooms')->cascadeOnDelete();
            $table->foreignId('feature_id')->constrained('tt_room_features')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['room_id', 'feature_id']);
        });

        // 6. tt_student_groups
        Schema::create('tt_student_groups', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained('organizations');
            $table->foreignId('campus_id')->constrained('inst_campuses');
            $table->unsignedBigInteger('program_id')->nullable();
            $table->unsignedBigInteger('program_offering_id')->nullable();
            $table->unsignedBigInteger('regulation_id')->nullable();
            $table->unsignedBigInteger('regulation_term_id')->nullable();
            $table->foreignId('scheduling_period_id')->nullable()->constrained('tt_scheduling_periods');
            $table->foreignId('parent_group_id')->nullable()->constrained('tt_student_groups')->nullOnDelete();
            $table->string('group_type', 30)->default('SECTION');
            $table->string('code', 50);
            $table->string('name', 200);
            $table->unsignedInteger('expected_strength')->default(0);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'campus_id', 'scheduling_period_id', 'code'], 'tt_student_groups_org_camp_sp_code_unique');
        });

        // 7. tt_teaching_resources
        Schema::create('tt_teaching_resources', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained('organizations');
            $table->foreignId('campus_id')->constrained('inst_campuses');
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->string('code', 50);
            $table->string('name', 200);
            $table->string('email', 200)->nullable();
            $table->unsignedInteger('max_daily_sessions')->nullable();
            $table->unsignedInteger('max_consecutive_slots')->nullable();
            $table->unsignedInteger('max_weekly_minutes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'code']);
        });

        // 8. tt_resource_availability
        Schema::create('tt_resource_availability', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teaching_resource_id')->constrained('tt_teaching_resources')->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('availability_type', 20)->default('AVAILABLE');
            $table->date('effective_date')->nullable();
            $table->date('expiry_date')->nullable();
            $table->foreignId('campus_id')->nullable()->constrained('inst_campuses');
            $table->timestamps();

            $table->index(['teaching_resource_id', 'day_of_week']);
        });

        // 9. tt_course_deliveries
        Schema::create('tt_course_deliveries', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained('organizations');
            $table->foreignId('campus_id')->constrained('inst_campuses');
            $table->unsignedBigInteger('program_id')->index();
            $table->unsignedBigInteger('program_offering_id')->index();
            $table->unsignedBigInteger('regulation_id')->index();
            $table->unsignedBigInteger('regulation_term_id')->index();
            $table->unsignedBigInteger('course_id')->index();
            $table->foreignId('scheduling_period_id')->constrained('tt_scheduling_periods');
            $table->string('delivery_code', 50)->nullable();
            $table->string('section_code', 30)->nullable();
            $table->unsignedInteger('expected_strength')->default(0);
            $table->string('delivery_mode', 20)->default('IN_PERSON');
            $table->string('status', 20)->default('ACTIVE');
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'scheduling_period_id', 'course_id', 'section_code'], 'tt_course_deliveries_org_sp_course_section_unique');
        });

        // 10. tt_session_requirements
        Schema::create('tt_session_requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_delivery_id')->constrained('tt_course_deliveries')->cascadeOnDelete();
            $table->string('session_type', 20)->default('LECTURE');
            $table->unsignedInteger('duration_minutes')->default(50);
            $table->unsignedInteger('occurrences_per_week')->default(1);
            $table->string('required_room_type', 30)->nullable();
            $table->json('required_features')->nullable();
            $table->timestamps();
        });

        // 11. tt_schedule_plans
        Schema::create('tt_schedule_plans', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained('organizations');
            $table->foreignId('campus_id')->constrained('inst_campuses');
            $table->foreignId('scheduling_period_id')->constrained('tt_scheduling_periods');
            $table->string('code', 50);
            $table->string('name', 200);
            $table->unsignedInteger('version')->default(1);
            $table->string('status', 20)->default('DRAFT');
            $table->string('generation_mode', 20)->default('MANUAL');
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('published_at')->nullable();
            $table->foreignId('supersedes_plan_id')->nullable()->constrained('tt_schedule_plans')->nullOnDelete();
            $table->unsignedInteger('lock_version')->default(0);
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'campus_id', 'scheduling_period_id', 'code'], 'tt_schedule_plans_org_camp_sp_code_unique');
        });

        // 14. tt_constraint_overrides (Created before 12 to resolve FK reference)
        Schema::create('tt_constraint_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations');
            $table->foreignId('schedule_plan_id')->constrained('tt_schedule_plans')->cascadeOnDelete();
            $table->string('override_type', 30);
            $table->text('reason');
            $table->foreignId('actor_id')->nullable()->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->json('original_conflict_details')->nullable();
            $table->timestamps();
        });

        // 12. tt_scheduled_sessions
        Schema::create('tt_scheduled_sessions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('schedule_plan_id')->constrained('tt_schedule_plans')->cascadeOnDelete();
            $table->foreignId('course_delivery_id')->constrained('tt_course_deliveries')->restrictOnDelete();
            $table->foreignId('session_requirement_id')->nullable()->constrained('tt_session_requirements')->nullOnDelete();
            $table->foreignId('student_group_id')->constrained('tt_student_groups')->restrictOnDelete();
            $table->foreignId('teaching_resource_id')->nullable()->constrained('tt_teaching_resources')->restrictOnDelete();
            $table->foreignId('room_id')->nullable()->constrained('tt_rooms')->restrictOnDelete();
            $table->unsignedTinyInteger('day_of_week')->index();
            $table->time('start_time');
            $table->time('end_time');
            $table->string('session_type', 20)->default('LECTURE');
            $table->boolean('is_recurring')->default(true);
            $table->date('specific_date')->nullable();
            $table->foreignId('override_id')->nullable()->constrained('tt_constraint_overrides')->nullOnDelete();
            $table->timestamps();

            $table->index(['schedule_plan_id', 'room_id', 'day_of_week'], 'tt_sched_sess_plan_room_day_idx');
            $table->index(['schedule_plan_id', 'teaching_resource_id', 'day_of_week'], 'tt_sched_sess_plan_resource_day_idx');
            $table->index(['schedule_plan_id', 'student_group_id', 'day_of_week'], 'tt_sched_sess_plan_group_day_idx');
        });

        // 13. tt_session_exceptions
        Schema::create('tt_session_exceptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scheduled_session_id')->constrained('tt_scheduled_sessions')->cascadeOnDelete();
            $table->date('exception_date');
            $table->string('exception_type', 30);
            $table->foreignId('replacement_room_id')->nullable()->constrained('tt_rooms')->nullOnDelete();
            $table->foreignId('replacement_resource_id')->nullable()->constrained('tt_teaching_resources')->nullOnDelete();
            $table->time('replacement_start_time')->nullable();
            $table->time('replacement_end_time')->nullable();
            $table->text('reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();

            $table->unique(['scheduled_session_id', 'exception_date'], 'tt_session_exceptions_session_date_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tt_session_exceptions');
        Schema::dropIfExists('tt_scheduled_sessions');
        Schema::dropIfExists('tt_constraint_overrides');
        Schema::dropIfExists('tt_schedule_plans');
        Schema::dropIfExists('tt_session_requirements');
        Schema::dropIfExists('tt_course_deliveries');
        Schema::dropIfExists('tt_resource_availability');
        Schema::dropIfExists('tt_teaching_resources');
        Schema::dropIfExists('tt_student_groups');
        Schema::dropIfExists('tt_room_feature_assignments');
        Schema::dropIfExists('tt_room_features');
        Schema::dropIfExists('tt_rooms');
        Schema::dropIfExists('tt_time_slots');
        Schema::dropIfExists('tt_scheduling_periods');
    }
};
