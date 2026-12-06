<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_chat_messages', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('ai_chat_conversation_id')
                ->constrained('ai_chat_conversations')
                ->cascadeOnDelete();
            $table->string('role', 20);
            $table->string('status', 20);
            $table->text('content');
            $table->string('model', 100)->nullable();
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->unsignedInteger('total_tokens')->nullable();
            $table->unsignedInteger('response_time_ms')->nullable();
            $table->string('provider_interaction_id', 255)->nullable();
            $table->json('provider_steps')->nullable();
            $table->unsignedSmallInteger('upstream_status')->nullable();
            $table->string('error_code', 100)->nullable();
            $table->string('error_detail', 255)->nullable();
            $table->timestamps();

            $table->index(['ai_chat_conversation_id', 'created_at'], 'ai_chat_messages_conversation_created_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_chat_messages');
    }
};
