<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Assessment Schemes
        Schema::create('exam_assessment_schemes', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('regulation_id')->constrained('curr_regulations')->cascadeOnDelete();
            $table->foreignId('course_id')->nullable()->constrained('curr_courses')->nullOnDelete();
            $table->string('code', 50);
            $table->string('name', 200);
            $table->decimal('total_internal_weight', 5, 2)->default(40.00);
            $table->decimal('total_external_weight', 5, 2)->default(60.00);
            $table->decimal('total_weight', 5, 2)->default(100.00);
            $table->decimal('pass_percentage', 5, 2)->default(40.00);
            $table->string('status', 30)->default('ACTIVE'); // DRAFT, ACTIVE, SUPERSEDED, RETIRED
            $table->unsignedInteger('version')->default(1);
            $table->unsignedSmallInteger('effective_year')->default(2026);
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'regulation_id', 'course_id', 'code', 'version'], 'exam_schemes_org_reg_course_code_ver_unique');
        });

        // 2. Assessment Components
        Schema::create('exam_assessment_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_scheme_id')->constrained('exam_assessment_schemes')->cascadeOnDelete();
            $table->string('code', 50);
            $table->string('name', 150);
            $table->string('component_type', 30); // INTERNAL, EXTERNAL, CONTINUOUS, PRACTICAL, VIVA, PROJECT
            $table->decimal('max_marks', 5, 2);
            $table->decimal('min_pass_marks', 5, 2)->nullable();
            $table->decimal('weightage', 5, 2);
            $table->unsignedSmallInteger('sequence')->default(1);
            $table->boolean('is_mandatory')->default(true);
            $table->json('co_target_tags')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['assessment_scheme_id', 'code'], 'exam_components_scheme_code_unique');
        });

        // 3. Exam Sessions
        Schema::create('exam_exam_sessions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('campus_id')->constrained('inst_campuses')->cascadeOnDelete();
            $table->string('academic_year', 20);
            $table->string('session_code', 50);
            $table->string('session_name', 200);
            $table->string('session_type', 30)->default('REGULAR'); // REGULAR, SUPPLEMENTARY, SPECIAL
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 30)->default('DRAFT'); // DRAFT, REGISTRATION_OPEN, IN_PROGRESS, EVALUATION, FINALIZED, PUBLISHED
            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finalized_at')->nullable();
            $table->foreignId('finalized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('lock_version')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'campus_id', 'session_code'], 'exam_sessions_org_campus_code_unique');
            $table->index(['organization_id', 'campus_id', 'academic_year']);
        });

        // 4. Course Exams
        Schema::create('exam_course_exams', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('campus_id')->constrained('inst_campuses')->cascadeOnDelete();
            $table->foreignId('exam_session_id')->constrained('exam_exam_sessions')->cascadeOnDelete();
            $table->foreignId('course_id')->constrained('curr_courses')->cascadeOnDelete();
            $table->foreignId('course_delivery_id')->nullable()->constrained('tt_course_deliveries')->nullOnDelete();
            $table->foreignId('regulation_id')->constrained('curr_regulations')->cascadeOnDelete();
            $table->foreignId('regulation_term_id')->nullable()->constrained('curr_regulation_terms')->nullOnDelete();
            $table->foreignId('assessment_scheme_id')->nullable()->constrained('exam_assessment_schemes')->nullOnDelete();
            $table->date('exam_date')->nullable();
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->foreignId('room_id')->nullable()->constrained('tt_rooms')->nullOnDelete();
            $table->decimal('max_marks', 5, 2)->default(100.00);
            $table->string('status', 30)->default('SCHEDULED'); // SCHEDULED, CONDUCTED, EVALUATING, EVALUATED, FINALIZED
            $table->foreignId('evaluator_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('moderator_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('lock_version')->default(0);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['exam_session_id', 'course_id']);
            $table->index(['campus_id', 'evaluator_user_id']);
        });

        // 5. Student Exam Registrations
        Schema::create('exam_student_registrations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('campus_id')->constrained('inst_campuses')->cascadeOnDelete();
            $table->foreignId('exam_session_id')->constrained('exam_exam_sessions')->cascadeOnDelete();
            $table->foreignId('course_exam_id')->constrained('exam_course_exams')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('stud_students')->cascadeOnDelete();
            $table->foreignId('course_id')->constrained('curr_courses')->cascadeOnDelete();
            $table->foreignId('course_delivery_id')->nullable()->constrained('tt_course_deliveries')->nullOnDelete();
            $table->foreignId('regulation_id')->constrained('curr_regulations')->cascadeOnDelete();
            $table->foreignId('regulation_term_id')->nullable()->constrained('curr_regulation_terms')->nullOnDelete();
            $table->unsignedSmallInteger('attempt_number')->default(1);
            $table->string('attempt_type', 30)->default('REGULAR'); // REGULAR, BACKLOG, REPEAT, IMPROVEMENT
            $table->string('registration_status', 30)->default('REGISTERED'); // REGISTERED, ELIGIBLE, INELIGIBLE, WITHDRAWN
            $table->json('eligibility_reasons')->nullable();
            $table->string('roll_mask_code', 50)->nullable();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamps();

            $table->unique(['exam_session_id', 'course_id', 'student_id', 'attempt_number'], 'exam_registrations_session_course_student_attempt_unique');
            $table->index(['student_id', 'registration_status']);
            $table->index(['course_exam_id', 'registration_status']);
        });

        // 6. Mark Entries
        Schema::create('exam_mark_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('campus_id')->constrained('inst_campuses')->cascadeOnDelete();
            $table->foreignId('exam_session_id')->constrained('exam_exam_sessions')->cascadeOnDelete();
            $table->foreignId('course_exam_id')->nullable()->constrained('exam_course_exams')->nullOnDelete();
            $table->foreignId('student_registration_id')->constrained('exam_student_registrations')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('stud_students')->cascadeOnDelete();
            $table->foreignId('course_id')->constrained('curr_courses')->cascadeOnDelete();
            $table->foreignId('assessment_component_id')->constrained('exam_assessment_components')->cascadeOnDelete();
            $table->unsignedSmallInteger('attempt_number')->default(1);
            $table->decimal('raw_score', 5, 2)->nullable();
            $table->decimal('moderated_score', 5, 2)->nullable();
            $table->decimal('final_score', 5, 2)->nullable();
            $table->string('special_status', 30)->default('PRESENT'); // PRESENT, ABSENT, WITHHELD, MALPRACTICE, INCOMPLETE, NOT_APPLICABLE
            $table->string('entry_status', 30)->default('DRAFT'); // DRAFT, SUBMITTED, VERIFIED, FINALIZED
            $table->foreignId('entered_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->unsignedInteger('lock_version')->default(0);
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->unique(['student_registration_id', 'assessment_component_id'], 'exam_marks_reg_component_unique');
            $table->index(['exam_session_id', 'course_id']);
            $table->index(['student_id', 'course_id']);
        });

        // 7. Mark Corrections
        Schema::create('exam_mark_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('campus_id')->constrained('inst_campuses')->cascadeOnDelete();
            $table->foreignId('mark_entry_id')->constrained('exam_mark_entries')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('stud_students')->cascadeOnDelete();
            $table->foreignId('course_id')->constrained('curr_courses')->cascadeOnDelete();
            $table->foreignId('assessment_component_id')->constrained('exam_assessment_components')->cascadeOnDelete();
            $table->decimal('old_score', 5, 2)->nullable();
            $table->decimal('new_score', 5, 2)->nullable();
            $table->string('old_special_status', 30)->nullable();
            $table->string('new_special_status', 30)->nullable();
            $table->text('reason');
            $table->foreignId('requested_by_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 30)->default('PENDING'); // PENDING, APPROVED, REJECTED
            $table->text('review_notes')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['mark_entry_id', 'status']);
        });

        // 8. Moderations
        Schema::create('exam_moderations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('campus_id')->constrained('inst_campuses')->cascadeOnDelete();
            $table->foreignId('exam_session_id')->constrained('exam_exam_sessions')->cascadeOnDelete();
            $table->foreignId('course_exam_id')->constrained('exam_course_exams')->cascadeOnDelete();
            $table->foreignId('assessment_component_id')->constrained('exam_assessment_components')->cascadeOnDelete();
            $table->decimal('scaling_delta', 5, 2);
            $table->text('reason');
            $table->foreignId('moderator_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 30)->default('APPLIED'); // APPLIED, REVERTED
            $table->timestamp('applied_at');
            $table->timestamps();
        });

        // 9. Course Results
        Schema::create('exam_course_results', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('campus_id')->constrained('inst_campuses')->cascadeOnDelete();
            $table->foreignId('exam_session_id')->constrained('exam_exam_sessions')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('stud_students')->cascadeOnDelete();
            $table->foreignId('course_id')->constrained('curr_courses')->cascadeOnDelete();
            $table->foreignId('course_delivery_id')->nullable()->constrained('tt_course_deliveries')->nullOnDelete();
            $table->foreignId('regulation_id')->constrained('curr_regulations')->cascadeOnDelete();
            $table->foreignId('regulation_term_id')->nullable()->constrained('curr_regulation_terms')->nullOnDelete();
            $table->foreignId('student_registration_id')->constrained('exam_student_registrations')->cascadeOnDelete();
            $table->unsignedSmallInteger('attempt_number')->default(1);
            $table->decimal('total_internal_marks', 6, 2)->default(0.00);
            $table->decimal('total_external_marks', 6, 2)->default(0.00);
            $table->decimal('total_marks', 6, 2)->default(0.00);
            $table->decimal('total_max_marks', 6, 2)->default(100.00);
            $table->decimal('percentage', 5, 2)->default(0.00);
            $table->foreignId('grade_band_id')->nullable()->constrained('curr_grade_bands')->nullOnDelete();
            $table->string('letter_grade', 10)->default('F');
            $table->decimal('grade_points', 4, 2)->default(0.00);
            $table->decimal('credits_earned', 4, 2)->default(0.00);
            $table->string('result_status', 30)->default('FAIL'); // PASS, FAIL, BACKLOG, ABSENT, WITHHELD
            $table->boolean('is_finalized')->default(false);
            $table->boolean('is_published')->default(false);
            $table->timestamp('finalized_at')->nullable();
            $table->foreignId('finalized_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('lock_version')->default(0);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique('student_registration_id', 'exam_results_student_reg_unique');
            $table->index(['student_id', 'is_published']);
            $table->index(['exam_session_id', 'course_id']);
        });

        // 10. Revaluations
        Schema::create('exam_revaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('campus_id')->constrained('inst_campuses')->cascadeOnDelete();
            $table->foreignId('course_result_id')->constrained('exam_course_results')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('stud_students')->cascadeOnDelete();
            $table->foreignId('course_id')->constrained('curr_courses')->cascadeOnDelete();
            $table->decimal('original_marks', 6, 2);
            $table->string('original_grade', 10);
            $table->decimal('revalued_marks', 6, 2)->nullable();
            $table->string('revalued_grade', 10)->nullable();
            $table->foreignId('assigned_evaluator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason');
            $table->string('status', 30)->default('REQUESTED'); // REQUESTED, ASSIGNED, EVALUATED, APPROVED, REJECTED
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('remarks')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['course_result_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_revaluations');
        Schema::dropIfExists('exam_course_results');
        Schema::dropIfExists('exam_moderations');
        Schema::dropIfExists('exam_mark_corrections');
        Schema::dropIfExists('exam_mark_entries');
        Schema::dropIfExists('exam_student_registrations');
        Schema::dropIfExists('exam_course_exams');
        Schema::dropIfExists('exam_exam_sessions');
        Schema::dropIfExists('exam_assessment_components');
        Schema::dropIfExists('exam_assessment_schemes');
    }
};
