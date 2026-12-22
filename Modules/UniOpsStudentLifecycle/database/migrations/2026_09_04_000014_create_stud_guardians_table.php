<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stud_guardians', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->unsignedBigInteger('organization_id')->index();
            $table->string('name', 150);
            $table->string('relationship', 50)->default('LEGAL_GUARDIAN'); // FATHER, MOTHER, LEGAL_GUARDIAN, OTHER
            $table->string('email', 150)->nullable()->index();
            $table->string('phone', 50)->index();
            $table->string('alternate_phone', 50)->nullable();
            $table->string('occupation', 150)->nullable();
            $table->unsignedBigInteger('user_id')->nullable()->index(); // optional login user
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
        Schema::dropIfExists('stud_guardians');
    }
};
