<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stud_admissions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->index();
            $table->string('admission_number', 50);
            $table->unsignedBigInteger('student_id')->index();
            $table->unsignedBigInteger('application_id')->nullable()->index();
            $table->unsignedBigInteger('offer_id')->nullable()->index();
            $table->unsignedBigInteger('program_id')->index();
            $table->unsignedBigInteger('program_offering_id')->nullable()->index();
            $table->unsignedBigInteger('regulation_id')->index();
            $table->unsignedBigInteger('admission_cycle_id')->nullable()->index();
            $table->date('admission_date');
            $table->string('admission_category', 100)->nullable();
            $table->string('entry_type', 30)->default('REGULAR');
            $table->integer('entry_term_sequence')->default(1);
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'admission_number']);

            $table->foreign('student_id')
                ->references('id')
                ->on('stud_students')
                ->cascadeOnDelete();

            $table->foreign('program_id')
                ->references('id')
                ->on('curr_programs')
                ->cascadeOnDelete();

            $table->foreign('regulation_id')
                ->references('id')
                ->on('curr_regulations')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stud_admissions');
    }
};
