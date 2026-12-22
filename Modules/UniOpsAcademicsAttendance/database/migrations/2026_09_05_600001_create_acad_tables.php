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
        // 1. acad_threshold_policies
        Schema::create('acad_threshold_policies', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('campus_id')->nullable()->constrained('inst_campuses')->nullOnDelete();
            $table->foreignId('program_id')->nullable();
            $table->foreignId('regulation_id')->nullable()->constrained('curr_regulations')->nullOnDelete();
            $table->string('name', 150);
            $table->decimal('min_attendance_percentage', 5, 2)->nullable();
            $table->decimal('warning_threshold', 5, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'campus_id']);
        });

        // 2. acad_student_enrolments
        Schema::create('acad_student_enrolments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('campus_id')->constrained('inst_campuses')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('stud_students')->restrictOnDelete();
            $table->foreignId('course_delivery_id')->constrained('tt_course_deliveries')->restrictOnDelete();
            $table->foreignId('course_id')->constrained('curr_courses')->restrictOnDelete();
            $table->foreignId('regulation_id')->constrained('curr_regulations')->restrictOnDelete();
            $table->foreignId('regulation_term_id')->constrained('curr_regulation_terms')->restrictOnDelete();
            $table->foreignId('student_group_id')->nullable()->constrained('tt_student_groups')->nullOnDelete();
            $table->string('enrolment_type', 30)->default('REGULAR'); // REGULAR, BACKLOG, AUDIT, ELECTIVE, REPEAT
            $table->string('status', 30)->default('ENROLLED'); // ENROLLED, DROPPED, WITHDRAWN, COMPLETED
            $table->timestamp('enrolled_at');
            $table->timestamp('dropped_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'course_delivery_id', 'student_id'], 'acad_enrolment_unique');
            $table->index(['organization_id', 'campus_id', 'status']);
            $table->index(['student_id', 'status']);
            $table->index(['course_delivery_id', 'status']);
        });

        // 3. acad_attendance_sessions
        Schema::create('acad_attendance_sessions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('campus_id')->constrained('inst_campuses')->cascadeOnDelete();
            $table->foreignId('course_delivery_id')->constrained('tt_course_deliveries')->restrictOnDelete();
            $table->foreignId('scheduled_session_id')->nullable()->constrained('tt_scheduled_sessions')->nullOnDelete();
            $table->foreignId('teaching_resource_id')->nullable()->constrained('tt_teaching_resources')->nullOnDelete();
            $table->foreignId('room_id')->nullable()->constrained('tt_rooms')->nullOnDelete();
            $table->date('session_date');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('session_type', 30)->default('LECTURE'); // LECTURE, TUTORIAL, PRACTICAL, EXTRA_CLASS, REMEDIAL
            $table->string('session_topic', 255)->nullable();
            $table->text('diary_notes')->nullable();
            $table->foreignId('conducted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 30)->default('SCHEDULED'); // SCHEDULED, CONDUCTED, CANCELLED, FINALIZED
            $table->timestamp('finalized_at')->nullable();
            $table->foreignId('finalized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('total_enrolled')->default(0);
            $table->unsignedInteger('total_present')->default(0);
            $table->unsignedInteger('total_absent')->default(0);
            $table->unsignedInteger('total_late')->default(0);
            $table->unsignedInteger('total_excused')->default(0);
            $table->boolean('is_makeup')->default(false);
            $table->unsignedInteger('lock_version')->default(0);
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'campus_id', 'session_date']);
            $table->index(['course_delivery_id', 'session_date']);
            $table->index(['conducted_by_user_id', 'session_date']);
        });

        // 4. acad_attendance_records
        Schema::create('acad_attendance_records', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('attendance_session_id')->constrained('acad_attendance_sessions')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('stud_students')->restrictOnDelete();
            $table->foreignId('course_enrolment_id')->constrained('acad_student_enrolments')->restrictOnDelete();
            $table->string('status', 20)->default('PRESENT'); // PRESENT, ABSENT, LATE, EXCUSED
            $table->foreignId('marked_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('remarks', 255)->nullable();
            $table->string('entry_mode', 30)->default('MANUAL'); // MANUAL, BIOMETRIC, QR_SCAN, SYSTEM
            $table->timestamps();

            $table->unique(['attendance_session_id', 'student_id'], 'acad_att_record_unique');
            $table->index(['student_id', 'status']);
            $table->index(['course_enrolment_id', 'status']);
        });

        // 5. acad_attendance_corrections
        Schema::create('acad_attendance_corrections', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('attendance_record_id')->constrained('acad_attendance_records')->cascadeOnDelete();
            $table->foreignId('attendance_session_id')->constrained('acad_attendance_sessions')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('stud_students')->restrictOnDelete();
            $table->string('old_status', 20);
            $table->string('new_status', 20);
            $table->text('reason');
            $table->foreignId('requested_by_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('PENDING'); // PENDING, APPROVED, REJECTED
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
            $table->index(['attendance_session_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('acad_attendance_corrections');
        Schema::dropIfExists('acad_attendance_records');
        Schema::dropIfExists('acad_attendance_sessions');
        Schema::dropIfExists('acad_student_enrolments');
        Schema::dropIfExists('acad_threshold_policies');
    }
};
