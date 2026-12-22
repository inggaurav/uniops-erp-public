<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stud_addresses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->index();
            $table->string('owner_type', 50)->index(); // applicant, student, guardian
            $table->unsignedBigInteger('owner_id')->index();
            $table->string('type', 30)->default('PERMANENT'); // CURRENT, PERMANENT, CORRESPONDENCE
            $table->string('address_line_1', 255);
            $table->string('address_line_2', 255)->nullable();
            $table->string('city', 100);
            $table->string('district', 100)->nullable();
            $table->string('state', 100);
            $table->string('postal_code', 30);
            $table->string('country', 100)->default('India');
            $table->boolean('is_primary')->default(false);
            $table->timestamps();

            $table->index(['owner_type', 'owner_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stud_addresses');
    }
};
