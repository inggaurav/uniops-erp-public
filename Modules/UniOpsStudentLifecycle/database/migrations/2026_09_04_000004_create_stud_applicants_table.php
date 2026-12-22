<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stud_applicants', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->unsignedBigInteger('organization_id')->index();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('first_name', 100);
            $table->string('middle_name', 100)->nullable();
            $table->string('last_name', 100);
            $table->string('preferred_name', 100)->nullable();
            $table->date('date_of_birth');
            $table->string('gender', 30);
            $table->string('primary_email', 150)->index();
            $table->string('primary_phone', 50)->index();
            $table->string('alternate_email', 150)->nullable();
            $table->string('alternate_phone', 50)->nullable();
            $table->string('nationality', 100)->default('Indian');
            $table->string('country_of_residence', 100)->default('India');
            $table->string('blood_group', 10)->nullable();
            $table->string('government_id_type', 50)->nullable();
            $table->text('government_id_number')->nullable(); // stored encrypted or masked
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->foreign('user_id')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stud_applicants');
    }
};
