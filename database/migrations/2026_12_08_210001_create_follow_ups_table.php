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
        Schema::create('follow_ups', function (Blueprint $table) {
            $table->id();

            $table->foreignId('follow_up_batch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->string('company_name');
            $table->string('phone');
            $table->unsignedSmallInteger('step');
            $table->date('due_on');
            $table->text('content');
            $table->string('status')->default('pending');
            $table->string('error_code')->nullable();
            $table->timestamp('sent_at')->nullable();

            $table->timestamps();

            $table->index(['follow_up_batch_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('follow_ups');
    }
};
