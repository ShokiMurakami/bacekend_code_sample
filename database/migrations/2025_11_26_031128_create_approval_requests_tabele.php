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
        Schema::create('approval_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('applicant_id')
                    ->constrained('users')
                    ->onDelete('cascade');
            $table->string('title', 200);
            $table->text('content');
            $table->enum('status', ['draft', 'pending', 'approved', 'rejected', 'cancelled'])
                    ->default('draft');
            $table->timestamps();

            $table->index('status');
            $table->index(['applicant_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('approval_requests');
    }
};
