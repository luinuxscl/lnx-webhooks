<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('source_id')->constrained('webhook_sources')->cascadeOnDelete();
            $table->string('message_id');
            $table->string('type', 100);
            $table->json('payload');
            $table->string('status', 20)->default('received');
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['source_id', 'message_id'], 'webhook_receipts_source_message_unique');
            $table->index(['source_id', 'created_at'], 'webhook_receipts_source_created_at_index');
            $table->index('status', 'webhook_receipts_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_receipts');
    }
};
