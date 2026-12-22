<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('inst_universities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->string('name');
            $table->string('code')->index();
            $table->string('legal_name')->nullable();
            $table->string('trust_name')->nullable();
            $table->string('country')->nullable();
            $table->string('state')->nullable();
            $table->string('city')->nullable();
            $table->text('address')->nullable();
            $table->foreignId('parent_id')->nullable()->constrained('inst_universities')->nullOnDelete();
            $table->boolean('is_active')->default(true)->index();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'code']);
        });

        Schema::create('inst_campuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('university_id')->constrained('inst_universities')->cascadeOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->foreignId('workspace_id')->nullable()->constrained('workspaces')->nullOnDelete();
            $table->string('name');
            $table->string('code')->index();
            $table->string('location_type')->default('main');
            $table->text('address')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('country')->nullable();
            $table->foreignId('parent_id')->nullable()->constrained('inst_campuses')->nullOnDelete();
            $table->boolean('is_active')->default(true)->index();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['university_id', 'code']);
        });

        Schema::create('inst_faculties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campus_id')->constrained('inst_campuses')->cascadeOnDelete();
            $table->foreignId('university_id')->constrained('inst_universities')->cascadeOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->foreignId('workspace_id')->nullable()->constrained('workspaces')->nullOnDelete();
            $table->string('name');
            $table->string('code')->index();
            $table->string('dean_name')->nullable();
            $table->string('dean_email')->nullable();
            $table->foreignId('parent_id')->nullable()->constrained('inst_faculties')->nullOnDelete();
            $table->boolean('is_active')->default(true)->index();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['campus_id', 'code']);
        });

        Schema::create('inst_departments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('faculty_id')->constrained('inst_faculties')->cascadeOnDelete();
            $table->foreignId('campus_id')->constrained('inst_campuses')->cascadeOnDelete();
            $table->foreignId('university_id')->constrained('inst_universities')->cascadeOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->foreignId('workspace_id')->nullable()->constrained('workspaces')->nullOnDelete();
            $table->string('name');
            $table->string('code')->index();
            $table->string('head_of_department')->nullable();
            $table->string('hod_email')->nullable();
            $table->foreignId('parent_id')->nullable()->constrained('inst_departments')->nullOnDelete();
            $table->boolean('is_active')->default(true)->index();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['faculty_id', 'code']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inst_departments');
        Schema::dropIfExists('inst_faculties');
        Schema::dropIfExists('inst_campuses');
        Schema::dropIfExists('inst_universities');
    }
};
