<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stud_student_guardians', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_id')->index();
            $table->unsignedBigInteger('guardian_id')->index();
            $table->string('relationship_type', 50)->default('GUARDIAN');
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_emergency_contact')->default(false);
            $table->boolean('can_receive_academic_updates')->default(true);
            $table->boolean('can_receive_financial_updates')->default(true);
            $table->string('portal_invitation_status', 30)->default('NOT_INVITED');
            $table->timestamps();

            $table->foreign('student_id')
                ->references('id')
                ->on('stud_students')
                ->cascadeOnDelete();

            $table->foreign('guardian_id')
                ->references('id')
                ->on('stud_guardians')
                ->cascadeOnDelete();

            $table->unique(['student_id', 'guardian_id'], 'stud_student_guardian_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stud_student_guardians');
    }
};
