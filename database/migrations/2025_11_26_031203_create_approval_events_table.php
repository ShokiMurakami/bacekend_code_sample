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
        Schema::create('approval_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')
                    ->constrained('approval_requests')
                    ->onDelete('cascade');
            $table->foreignId('actor_id')
                    ->constrained('users')
                    ->onDelete('cascade');
            $table->enum('action', ['submitted', 'approved', 'rejected', 'cancelled', 'edited']);
            $table->text('comment')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('request_id');
            $table->index(['request_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('approval_events');
    }
};
