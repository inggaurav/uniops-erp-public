<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stud_application_reviews', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('application_id')->index();
            $table->unsignedBigInteger('reviewer_id')->index();
            $table->string('stage', 50)->default('INITIAL_REVIEW');
            $table->string('decision', 40); // APPROVE, REJECT, RETURN_FOR_INFORMATION, MANUAL_REVIEW, ELIGIBLE, INELIGIBLE
            $table->decimal('score', 6, 2)->nullable();
            $table->text('notes')->nullable();
            $table->json('metadata')->nullable();
            $table->dateTime('reviewed_at');
            $table->timestamps();

            $table->foreign('application_id')
                ->references('id')
                ->on('stud_applications')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stud_application_reviews');
    }
};
