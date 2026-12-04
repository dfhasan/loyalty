<?php

namespace Tests\Feature\Wallet;

use App\Enums\RewardStatus;
use App\Events\CardDesignChanged;
use App\Jobs\SyncWalletPasses;
use App\Models\Employee;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\WalletPass;
use App\Notifications\RewardEarnedNotification;
use App\Services\Loyalty\StampService;
use App\Services\Wallet\Apple\AppleWalletPlatform;
use App\Services\Wallet\Google\GoogleWalletPlatform;
use App\Services\Wallet\WalletPlatform;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class SyncWalletPassesTest extends TestCase
{
    use RefreshDatabase;

    /** A recording stand-in for a wallet platform. */
    private function fakePlatform(string $key, ?\Throwable $throws = null): WalletPlatform
    {
        return new class($key, $throws) implements WalletPlatform
        {
            public array $calls = [];

            public function __construct(private string $key, private ?\Throwable $throws) {}

            public function key(): string
            {
                return $this->key;
            }

            public function isConfigured(): bool
            {
                return true;
            }

            public function sync(LoyaltyCard $card, bool $notifyReward = false): void
            {
                $this->calls[] = [$card->id, $notifyReward];
                if ($this->throws) {
                    throw $this->throws;
                }
            }
        };
    }

    private function stampableCard(int $required = 4, int $stamps = 0): array
    {
        $employee = Employee::factory()->owner()->create();
        $program = LoyaltyProgram::factory()->noCooldown()->for($employee->business)->create(['stamps_required' => $required]);
        $card = LoyaltyCard::factory()->for($employee->business)->for($program, 'program')->create(['stamps_count' => $stamps]);

        return [$employee, $card];
    }

    public function test_stamp_queues_sync_on_wallet_queue(): void
    {
        Queue::fake();
        [$employee, $card] = $this->stampableCard();

        app(StampService::class)->addStamp($employee, $card->qrToken(), (string) Str::uuid());

        Queue::assertPushedOn('wallet', SyncWalletPasses::class, fn (SyncWalletPasses $job) => $job->cardId === $card->id && $job->notifyReward === false);
    }

    public function test_reward_earned_passes_notify_flag_and_mails_customer(): void
    {
        Queue::fake();
        Notification::fake();
        [$employee, $card] = $this->stampableCard(required: 2, stamps: 1);
        $card->customer->update(['locale' => 'ar', 'email' => 'sara@example.com']);

        app(StampService::class)->addStamp($employee, $card->qrToken(), (string) Str::uuid());

        Queue::assertPushedOn('wallet', SyncWalletPasses::class, fn (SyncWalletPasses $job) => $job->cardId === $card->id && $job->notifyReward === true);
        Notification::assertSentTo($card->customer, RewardEarnedNotification::class, function ($notification, $channels, $notifiable) {
            return $channels === ['mail'] && $notifiable->preferredLocale() === 'ar';
        });
    }

    public function test_reward_mail_is_rendered_in_customer_locale(): void
    {
        [, $card] = $this->stampableCard();
        $card->customer->update(['locale' => 'ar']);
        $reward = LoyaltyReward::create([
            'business_id' => $card->business_id, 'card_id' => $card->id, 'program_id' => $card->program_id,
            'title' => ['en' => 'Free blow-dry', 'ar' => 'تجفيف مجاني'], 'status' => RewardStatus::Available,
        ]);

        $mail = (new RewardEarnedNotification($card, $reward))->toMail($card->customer->fresh());

        $this->assertStringContainsString('تجفيف مجاني', implode(' ', $mail->introLines));
        $this->assertSame(__('Your reward at :business is ready', ['business' => $card->business->name], 'ar'), $mail->subject);
    }

    public function test_customer_without_email_is_not_mailed(): void
    {
        Queue::fake();
        Notification::fake();
        [$employee, $card] = $this->stampableCard(required: 2, stamps: 1);
        $card->customer->update(['email' => null, 'phone' => '+15550001111']);

        app(StampService::class)->addStamp($employee, $card->qrToken(), (string) Str::uuid());

        Notification::assertNothingSent();
    }

    public function test_platform_failure_recorded_and_other_platform_still_runs(): void
    {
        [, $card] = $this->stampableCard();
        $apple = $this->fakePlatform('apple', new RuntimeException('APNs certificate rejected'));
        $google = $this->fakePlatform('google');
        $this->app->instance(AppleWalletPlatform::class, $apple);
        $this->app->instance(GoogleWalletPlatform::class, $google);
        WalletPass::create(['card_id' => $card->id, 'platform' => 'apple']);
        WalletPass::create(['card_id' => $card->id, 'platform' => 'google']);

        try {
            (new SyncWalletPasses($card->id, true))->handle();
            $this->fail('expected the platform failure to be rethrown for a retry');
        } catch (RuntimeException $e) {
            $this->assertSame('APNs certificate rejected', $e->getMessage());
        }

        $this->assertSame([[$card->id, true]], $google->calls);
        $this->assertSame('APNs certificate rejected', WalletPass::where('platform', 'apple')->value('last_error'));
        $this->assertNull(WalletPass::where('platform', 'google')->value('last_error'));
        $this->assertNotNull(WalletPass::where('platform', 'google')->value('last_synced_at'));
    }

    public function test_skips_platforms_without_wallet_pass_row(): void
    {
        [, $card] = $this->stampableCard();
        $apple = $this->fakePlatform('apple');
        $google = $this->fakePlatform('google');
        $this->app->instance(AppleWalletPlatform::class, $apple);
        $this->app->instance(GoogleWalletPlatform::class, $google);
        WalletPass::create(['card_id' => $card->id, 'platform' => 'google']);

        (new SyncWalletPasses($card->id))->handle();

        $this->assertSame([], $apple->calls);
        $this->assertCount(1, $google->calls);
    }

    public function test_job_contract(): void
    {
        $job = new SyncWalletPasses(42, true);

        $this->assertSame('wallet', $job->queue);
        $this->assertSame(5, $job->tries);
        $this->assertSame([10, 30, 60, 120, 300], $job->backoff());
        $this->assertSame(10, $job->uniqueFor);
        $this->assertStringStartsWith('42', $job->uniqueId());
    }

    public function test_design_change_queues_all_program_cards(): void
    {
        Queue::fake();
        [, $card] = $this->stampableCard();
        $sibling = LoyaltyCard::factory()->for($card->business)->for($card->program, 'program')->create();
        $otherProgram = LoyaltyCard::factory()->for($card->business)->create();
        foreach ([$card, $sibling, $otherProgram] as $c) {
            WalletPass::create(['card_id' => $c->id, 'platform' => 'apple']);
        }
        $notInWallet = LoyaltyCard::factory()->for($card->business)->for($card->program, 'program')->create();

        CardDesignChanged::dispatch($card->business_id, $card->program_id);

        Queue::assertPushed(SyncWalletPasses::class, 2);
        Queue::assertPushed(SyncWalletPasses::class, fn ($job) => $job->cardId === $sibling->id);
        Queue::assertNotPushed(SyncWalletPasses::class, fn ($job) => in_array($job->cardId, [$otherProgram->id, $notInWallet->id], true));
    }

    public function test_business_design_change_queues_every_program(): void
    {
        Queue::fake();
        [, $card] = $this->stampableCard();
        $other = LoyaltyCard::factory()->for($card->business)->create();
        WalletPass::create(['card_id' => $card->id, 'platform' => 'apple']);
        WalletPass::create(['card_id' => $other->id, 'platform' => 'google']);

        CardDesignChanged::dispatch($card->business_id);

        Queue::assertPushed(SyncWalletPasses::class, 2);
    }

    public function test_expired_rewards_queue_a_sync(): void
    {
        Queue::fake();
        [, $card] = $this->stampableCard();
        $card->update(['rewards_available' => 1]);
        LoyaltyReward::create([
            'business_id' => $card->business_id, 'card_id' => $card->id, 'program_id' => $card->program_id,
            'title' => ['en' => 'Free'], 'status' => RewardStatus::Available, 'expires_at' => now()->subMinute(),
        ]);

        $this->artisan('loyalty:expire-rewards')->assertSuccessful();

        Queue::assertPushedOn('wallet', SyncWalletPasses::class, fn ($job) => $job->cardId === $card->id);
    }
}
