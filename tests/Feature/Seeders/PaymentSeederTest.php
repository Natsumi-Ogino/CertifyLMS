<?php

declare(strict_types=1);

namespace Tests\Feature\Seeders;

use App\Enums\MeetingPackStatus;
use App\Enums\MeetingQuotaTransactionType;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\MeetingPack;
use App\Models\MeetingQuotaTransaction;
use App\Models\Payment;
use App\Models\User;
use Database\Seeders\PaymentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_all_payment_states_for_fixed_student_without_duplicates(): void
    {
        $student = User::factory()->create([
            'email' => 'student@certify-lms.test',
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $pack = MeetingPack::factory()->create([
            'status' => MeetingPackStatus::Published,
            'name' => '証跡用パック',
            'meeting_count' => 5,
            'price' => 12000,
            'sort_order' => 10,
        ]);

        $this->seed(PaymentSeeder::class);
        $this->seed(PaymentSeeder::class);

        $payments = Payment::query()->where('user_id', $student->id)->get();

        $this->assertCount(4, $payments);
        $this->assertEqualsCanonicalizing(PaymentStatus::cases(), $payments->pluck('status')->all());
        $this->assertTrue($payments->every(fn (Payment $payment): bool => $payment->meeting_pack_id === $pack->id
            && $payment->meeting_pack_name === '証跡用パック'
            && $payment->quantity === 5
            && $payment->amount === 12000
            && $payment->currency === 'jpy'
        ));

        $succeeded = $payments->firstWhere('status', PaymentStatus::Succeeded);
        $this->assertNotNull($succeeded);
        $this->assertDatabaseCount('meeting_quota_transactions', 1);
        $this->assertDatabaseHas('meeting_quota_transactions', [
            'user_id' => $student->id,
            'type' => MeetingQuotaTransactionType::Purchased->value,
            'amount' => 5,
            'related_payment_id' => $succeeded->id,
        ]);
        $this->assertSame(
            1,
            MeetingQuotaTransaction::query()
                ->whereNotNull('related_payment_id')
                ->count(),
        );
    }
}
