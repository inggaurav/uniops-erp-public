<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stud_admission_offers', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->unsignedBigInteger('organization_id')->index();
            $table->unsignedBigInteger('application_id')->index();
            $table->string('offer_number', 60)->index();
            $table->unsignedBigInteger('program_id')->index();
            $table->unsignedBigInteger('program_offering_id')->nullable()->index();
            $table->unsignedBigInteger('regulation_id')->index(); // authoritative binding resolved at offer issuance!
            $table->dateTime('offered_at');
            $table->dateTime('expires_at')->nullable();
            $table->string('status', 30)->default('ISSUED')->index(); // ISSUED, ACCEPTED, DECLINED, EXPIRED, CANCELLED
            $table->dateTime('accepted_at')->nullable();
            $table->dateTime('declined_at')->nullable();
            $table->unsignedBigInteger('issued_by')->nullable();
            $table->text('conditions')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->foreign('application_id')
                ->references('id')
                ->on('stud_applications')
                ->cascadeOnDelete();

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

            $table->unique(['organization_id', 'offer_number'], 'stud_offer_number_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stud_admission_offers');
    }
};
