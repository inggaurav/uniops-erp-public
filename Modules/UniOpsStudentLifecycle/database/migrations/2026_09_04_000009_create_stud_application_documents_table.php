<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stud_application_documents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('application_id')->index();
            $table->string('document_type_key', 100);
            $table->unsignedBigInteger('document_id')->index(); // references docs_documents
            $table->string('verified_status', 30)->default('PENDING')->index();
            $table->unsignedBigInteger('verified_by')->nullable();
            $table->dateTime('verified_at')->nullable();
            $table->string('rejection_reason', 255)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->foreign('application_id')
                ->references('id')
                ->on('stud_applications')
                ->cascadeOnDelete();

            $table->unique(['application_id', 'document_type_key', 'document_id'], 'stud_app_doc_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stud_application_documents');
    }
};
