<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Grading Schemes
        Schema::create('curr_grading_schemes', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->unsignedBigInteger('organization_id')->nullable()->index();
            $table->unsignedBigInteger('workspace_id')->nullable()->index();
            $table->string('code', 50);
            $table->string('name', 255);
            $table->text('description')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->index(['organization_id', 'code']);
        });

        // 2. Grade Bands
        Schema::create('curr_grade_bands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scheme_id')->constrained('curr_grading_schemes')->cascadeOnDelete();
            $table->string('letter_grade', 20);
            $table->decimal('grade_points', 4, 2);
            $table->decimal('minimum_score', 5, 2);
            $table->decimal('maximum_score', 5, 2);
            $table->string('result_type', 30)->default('pass');
            $table->string('description', 255)->nullable();
            $table->integer('sequence')->default(1);
            $table->timestamps();

            $table->unique(['scheme_id', 'letter_grade']);
        });

        // 3. Programs
        Schema::create('curr_programs', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->unsignedBigInteger('organization_id')->nullable()->index();
            $table->unsignedBigInteger('workspace_id')->nullable()->index();
            $table->unsignedBigInteger('university_id')->nullable()->index();
            $table->unsignedBigInteger('faculty_id')->nullable()->index();
            $table->unsignedBigInteger('department_id')->nullable()->index();
            $table->string('code', 50);
            $table->string('name', 255);
            $table->string('short_name', 100)->nullable();
            $table->string('award_type', 50)->default('bachelor');
            $table->string('level', 50)->default('undergraduate');
            $table->integer('duration_value')->default(4);
            $table->string('duration_unit', 20)->default('years');
            $table->integer('default_semesters')->default(8);
            $table->decimal('total_required_credits', 6, 2)->nullable();
            $table->string('status', 30)->default('active')->index();
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'code']);
        });

        // 4. Program Offerings (Campus Delivery Instances)
        Schema::create('curr_program_offerings', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->unsignedBigInteger('organization_id')->nullable()->index();
            $table->unsignedBigInteger('workspace_id')->nullable()->index();
            $table->foreignId('program_id')->constrained('curr_programs')->cascadeOnDelete();
            $table->unsignedBigInteger('campus_id')->index();
            $table->unsignedBigInteger('department_id')->nullable()->index();
            $table->string('status', 30)->default('active');
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();
            $table->integer('capacity')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['program_id', 'campus_id']);
        });

        // 5. Regulations / Schemes
        Schema::create('curr_regulations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->unsignedBigInteger('organization_id')->nullable()->index();
            $table->unsignedBigInteger('workspace_id')->nullable()->index();
            $table->foreignId('program_id')->constrained('curr_programs')->cascadeOnDelete();
            $table->foreignId('grading_scheme_id')->nullable()->constrained('curr_grading_schemes')->nullOnDelete();
            $table->string('code', 50);
            $table->string('name', 255);
            $table->integer('catalog_year')->nullable()->index();
            $table->integer('admission_year_from')->nullable()->index();
            $table->integer('admission_year_to')->nullable()->index();
            $table->date('effective_from')->nullable();
            $table->date('effective_until')->nullable();
            $table->string('status', 30)->default('draft')->index();
            $table->decimal('total_required_credits', 6, 2)->default(0);
            $table->integer('minimum_duration')->nullable();
            $table->integer('maximum_duration')->nullable();
            $table->dateTime('approved_at')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->string('approval_reference', 255)->nullable();
            $table->unsignedBigInteger('approval_document_id')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['program_id', 'code']);
        });

        // 6. Regulation Terms (Semester/Term slots)
        Schema::create('curr_regulation_terms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('regulation_id')->constrained('curr_regulations')->cascadeOnDelete();
            $table->integer('sequence')->default(1);
            $table->string('code', 30);
            $table->string('name', 100);
            $table->string('term_type', 30)->default('semester');
            $table->decimal('minimum_credits', 5, 2)->default(0);
            $table->decimal('maximum_credits', 5, 2)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['regulation_id', 'sequence']);
        });

        // 7. Regulation-Scoped Courses
        Schema::create('curr_courses', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('regulation_id')->constrained('curr_regulations')->cascadeOnDelete();
            $table->string('code', 50)->index();
            $table->string('title', 255);
            $table->string('short_title', 100)->nullable();
            $table->string('course_type', 50)->default('core')->index();
            $table->decimal('credits', 4, 2)->default(0);
            $table->decimal('lecture_hours', 4, 2)->default(0);
            $table->decimal('tutorial_hours', 4, 2)->default(0);
            $table->decimal('practical_hours', 4, 2)->default(0);
            $table->decimal('self_study_hours', 4, 2)->default(0);
            $table->string('syllabus_version', 50)->nullable();
            $table->text('syllabus_reference')->nullable();
            $table->unsignedBigInteger('syllabus_document_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();

            // Authoritative regulation-scoped course identity
            $table->unique(['regulation_id', 'code']);
        });

        // 8. Requirement Groups (Curriculum Baskets)
        Schema::create('curr_requirement_groups', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('regulation_id')->constrained('curr_regulations')->cascadeOnDelete();
            $table->string('code', 50);
            $table->string('name', 255);
            $table->string('type', 30)->default('mandatory');
            $table->integer('minimum_courses')->nullable();
            $table->integer('maximum_courses')->nullable();
            $table->decimal('minimum_credits', 6, 2)->default(0);
            $table->decimal('maximum_credits', 6, 2)->nullable();
            $table->string('selection_rule', 255)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['regulation_id', 'code']);
        });

        // 9. Requirement Group Courses
        Schema::create('curr_requirement_group_courses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requirement_group_id')->constrained('curr_requirement_groups')->cascadeOnDelete();
            $table->foreignId('course_id')->constrained('curr_courses')->cascadeOnDelete();
            $table->boolean('is_mandatory')->default(false);
            $table->timestamps();

            $table->unique(['requirement_group_id', 'course_id']);
        });

        // 10. Term Courses (Course placement in terms)
        Schema::create('curr_term_courses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('regulation_term_id')->constrained('curr_regulation_terms')->cascadeOnDelete();
            $table->foreignId('course_id')->constrained('curr_courses')->cascadeOnDelete();
            $table->integer('sequence')->default(1);
            $table->boolean('is_mandatory')->default(true);
            $table->timestamps();

            $table->unique(['regulation_term_id', 'course_id']);
        });

        // 11. Course Prerequisites & Corequisites
        Schema::create('curr_course_prerequisites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained('curr_courses')->cascadeOnDelete();
            $table->foreignId('prerequisite_course_id')->constrained('curr_courses')->cascadeOnDelete();
            $table->string('type', 30)->default('prerequisite');
            $table->string('minimum_grade', 20)->nullable();
            $table->decimal('minimum_grade_points', 4, 2)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['course_id', 'prerequisite_course_id', 'type'], 'curr_prereq_unique');
        });

        // 12. Course Equivalences
        Schema::create('curr_course_equivalences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_course_id')->constrained('curr_courses')->cascadeOnDelete();
            $table->foreignId('target_course_id')->constrained('curr_courses')->cascadeOnDelete();
            $table->string('equivalence_type', 30)->default('equivalent');
            $table->date('effective_from')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['source_course_id', 'target_course_id', 'equivalence_type'], 'curr_equiv_unique');
        });
    }

    public function down(): void
    {
        try {
            DB::statement('PRAGMA foreign_keys = OFF;');
            DB::statement('PRAGMA legacy_alter_table = ON;');
        } catch (Throwable) {
        }
        Schema::disableForeignKeyConstraints();

        Schema::dropIfExists('curr_course_equivalences');
        Schema::dropIfExists('curr_course_prerequisites');
        Schema::dropIfExists('curr_term_courses');
        Schema::dropIfExists('curr_requirement_group_courses');
        Schema::dropIfExists('curr_requirement_groups');
        Schema::dropIfExists('curr_courses');
        Schema::dropIfExists('curr_regulation_terms');
        Schema::dropIfExists('curr_regulations');
        Schema::dropIfExists('curr_program_offerings');
        Schema::dropIfExists('curr_programs');
        Schema::dropIfExists('curr_grade_bands');
        Schema::dropIfExists('curr_grading_schemes');

        Schema::enableForeignKeyConstraints();
        try {
            DB::statement('PRAGMA foreign_keys = ON;');
            DB::statement('PRAGMA legacy_alter_table = OFF;');
        } catch (Throwable) {
        }
    }
};
