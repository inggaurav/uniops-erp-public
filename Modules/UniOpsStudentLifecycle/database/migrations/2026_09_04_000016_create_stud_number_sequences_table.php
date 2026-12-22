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
        Schema::create('stud_number_sequences', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->index();
            $table->string('sequence_type', 32);
            $table->string('scope_key', 64)->default('');
            $table->integer('sequence_year')->default(0);
            $table->unsignedBigInteger('current_value')->default(0);
            $table->timestamps();

            $table->unique(
                ['organization_id', 'sequence_type', 'scope_key', 'sequence_year'],
                'stud_number_seq_unique'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stud_number_sequences');
    }
};
