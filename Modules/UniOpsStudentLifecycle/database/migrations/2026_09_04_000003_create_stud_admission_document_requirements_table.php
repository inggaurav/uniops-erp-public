<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stud_admission_document_requirements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->index();
            $table->unsignedBigInteger('admission_offering_id')->index();
            $table->string('document_type_key', 100);
            $table->boolean('required')->default(true);
            $table->boolean('required_before_submission')->default(true);
            $table->boolean('required_before_offer')->default(false);
            $table->boolean('required_before_enrolment')->default(false);
            $table->boolean('expiry_required')->default(false);
            $table->boolean('verification_required')->default(false);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->foreign('admission_offering_id')
                ->references('id')
                ->on('stud_admission_offerings')
                ->cascadeOnDelete();

            $table->unique(['admission_offering_id', 'document_type_key'], 'stud_doc_req_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stud_admission_document_requirements');
    }
};
