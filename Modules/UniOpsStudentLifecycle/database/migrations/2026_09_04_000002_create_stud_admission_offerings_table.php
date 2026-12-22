<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stud_admission_offerings', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->unsignedBigInteger('organization_id')->index();
            $table->unsignedBigInteger('admission_cycle_id')->index();
            $table->unsignedBigInteger('program_id')->index();
            $table->unsignedBigInteger('program_offering_id')->nullable()->index();
            $table->unsignedBigInteger('campus_id')->nullable()->index();
            $table->integer('capacity')->default(60);
            $table->integer('application_limit')->nullable();
            $table->string('admission_category', 100)->nullable();
            $table->decimal('application_fee', 10, 2)->nullable();
            $table->string('status', 30)->default('OPEN')->index();
            $table->dateTime('open_from')->nullable();
            $table->dateTime('open_until')->nullable();
            $table->json('eligibility_criteria')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->foreign('admission_cycle_id')
                ->references('id')
                ->on('stud_admission_cycles')
                ->cascadeOnDelete();

            $table->foreign('program_id')
                ->references('id')
                ->on('curr_programs')
                ->cascadeOnDelete();

            $table->foreign('program_offering_id')
                ->references('id')
                ->on('curr_program_offerings')
                ->nullOnDelete();

            $table->unique(['admission_cycle_id', 'program_id', 'program_offering_id'], 'stud_adm_offering_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stud_admission_offerings');
    }
};
