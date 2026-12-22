<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stud_admission_scores', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('application_id')->index();
            $table->string('score_type', 50); // JEE, NEET, CAT, CUET, GATE, INSTITUTIONAL, MERIT, OTHER
            $table->string('registration_number', 100);
            $table->decimal('score', 8, 2)->nullable();
            $table->decimal('percentile', 6, 3)->nullable();
            $table->integer('rank')->nullable();
            $table->integer('category_rank')->nullable();
            $table->integer('exam_year');
            $table->unsignedBigInteger('document_id')->nullable()->index();
            $table->string('verified_status', 30)->default('PENDING');
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->foreign('application_id')
                ->references('id')
                ->on('stud_applications')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stud_admission_scores');
    }
};
