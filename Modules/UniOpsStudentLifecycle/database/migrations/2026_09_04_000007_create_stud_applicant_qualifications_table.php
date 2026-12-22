<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stud_applicant_qualifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('applicant_id')->index();
            $table->string('qualification_type', 50); // CLASS_10, CLASS_12, DIPLOMA, BACHELORS, MASTERS, OTHER
            $table->string('board_or_university', 200);
            $table->string('institution_name', 200)->nullable();
            $table->integer('year_of_passing');
            $table->decimal('maximum_marks', 8, 2)->nullable();
            $table->decimal('marks_obtained', 8, 2)->nullable();
            $table->decimal('percentage', 5, 2)->nullable();
            $table->decimal('cgpa', 4, 2)->nullable();
            $table->decimal('cgpa_scale', 4, 2)->nullable()->default(10.00);
            $table->string('result_status', 30)->default('PASSED');
            $table->unsignedBigInteger('document_id')->nullable()->index();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->foreign('applicant_id')
                ->references('id')
                ->on('stud_applicants')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stud_applicant_qualifications');
    }
};
