<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stud_students', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->unsignedBigInteger('organization_id')->index();
            $table->string('student_number', 60)->index();
            $table->unsignedBigInteger('user_id')->nullable()->index(); // optional 1:1 login user
            $table->unsignedBigInteger('applicant_id')->nullable()->index();
            $table->unsignedBigInteger('source_application_id')->nullable()->unique();
            $table->unsignedBigInteger('admission_offer_id')->nullable()->unique();
            $table->unsignedBigInteger('program_id')->index();
            $table->unsignedBigInteger('program_offering_id')->nullable()->index();
            $table->unsignedBigInteger('regulation_id')->index(); // permanent immutable regulation binding!
            $table->unsignedBigInteger('admission_cycle_id')->nullable()->index();
            $table->date('admission_date');
            $table->string('current_status', 30)->default('ACTIVE')->index(); // PROVISIONAL, ACTIVE, ON_HOLD, SUSPENDED, WITHDRAWN, DISCONTINUED, GRADUATED, ALUMNI, DECEASED
            $table->string('entry_type', 30)->default('REGULAR'); // REGULAR, LATERAL_ENTRY, TRANSFER, READMISSION
            $table->integer('entry_term_sequence')->default(1);
            $table->unsignedBigInteger('university_id')->nullable()->index();
            $table->unsignedBigInteger('campus_id')->nullable()->index();
            $table->unsignedBigInteger('faculty_id')->nullable()->index();
            $table->unsignedBigInteger('department_id')->nullable()->index();
            $table->string('first_name', 100);
            $table->string('middle_name', 100)->nullable();
            $table->string('last_name', 100);
            $table->date('date_of_birth');
            $table->string('gender', 30);
            $table->string('primary_email', 150)->index();
            $table->string('primary_phone', 50)->index();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('user_id')
                ->references('id')
                ->on('users')
                ->nullOnDelete();

            $table->foreign('applicant_id')
                ->references('id')
                ->on('stud_applicants')
                ->nullOnDelete();

            $table->foreign('program_id')
                ->references('id')
                ->on('curr_programs')
                ->cascadeOnDelete();

            $table->foreign('program_offering_id')
                ->references('id')
                ->on('curr_program_offerings')
                ->nullOnDelete();

            $table->foreign('regulation_id')
                ->references('id')
                ->on('curr_regulations')
                ->cascadeOnDelete();

            $table->unique(['organization_id', 'student_number'], 'stud_student_number_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stud_students');
    }
};
