<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stud_admission_cycles', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->unsignedBigInteger('organization_id')->index();
            $table->string('code', 50);
            $table->string('name', 200);
            $table->string('academic_year', 30);
            $table->string('intake_term', 50)->default('Fall');
            $table->dateTime('application_open_at')->nullable();
            $table->dateTime('application_close_at')->nullable();
            $table->dateTime('admission_start_at')->nullable();
            $table->dateTime('admission_end_at')->nullable();
            $table->string('status', 30)->default('DRAFT')->index();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stud_admission_cycles');
    }
};
