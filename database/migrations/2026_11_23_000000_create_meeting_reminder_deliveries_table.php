<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meeting_reminder_deliveries', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('meeting_id')->constrained('meetings')->cascadeOnDelete();
            $table->foreignUlid('recipient_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('window', 30);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['meeting_id', 'recipient_user_id', 'window'],
                'meeting_reminder_delivery_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_reminder_deliveries');
    }
};
