<?php

namespace Tests\Feature\Admin;

use App\Enums\TransactionType;
use App\Jobs\SyncWalletPasses;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyTransaction;
use App\Models\LoyaltyReward;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CustomerAdminTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private Employee $owner;

    private LoyaltyProgram $program;

    protected function setUp(): void
    {
        parent::setUp();
        $this->business = Business::factory()->create();
        $this->owner = Employee::factory()->for($this->business)->owner()->create();
        $this->program = LoyaltyProgram::factory()->for($this->business)->create(['stamps_required' => 4]);
    }

    private function cardFor(array $customer, int $stamps = 0): LoyaltyCard
    {
        $c = Customer::factory()->create(['business_id' => $this->business->id, ...$customer]);

        return LoyaltyCard::factory()->for($this->program, 'program')->stamps($stamps)->create(['customer_id' => $c->id]);
    }

    private function names($response): array
    {
        return collect($response->viewData('page')['props']['customers']['data'])->pluck('name')->all();
    }

    public function test_search_by_display_code(): void
    {
        $card = $this->cardFor(['name' => 'Layla Hassan']);
        $this->cardFor(['name' => 'Omar Said']);
        $sloppy = strtolower(str_replace('-', ' ', $card->display_code)); // "lc 7q4k2m"

        $response = $this->actingAs($this->owner->user)->get('/customers?search='.urlencode($sloppy))->assertOk();

        $this->assertSame(['Layla Hassan'], $this->names($response));
    }

    public function test_search_by_phone_in_other_format(): void
    {
        $this->cardFor(['name' => 'Layla Hassan', 'phone' => '+96599991234']);
        $this->cardFor(['name' => 'Omar Said', 'phone' => '+96555550000']);

        $response = $this->actingAs($this->owner->user)->get('/customers?search='.urlencode('00965 9999-1234'))->assertOk();
        $this->assertSame(['Layla Hassan'], $this->names($response));

        $arabicDigits = $this->actingAs($this->owner->user)->get('/customers?search='.urlencode('٩٩٩٩١٢٣٤'))->assertOk();
        $this->assertSame(['Layla Hassan'], $this->names($arabicDigits));
    }

    public function test_index_is_tenant_scoped_and_filters_by_card_status(): void
    {
        $this->cardFor(['name' => 'Layla Hassan']);
        $this->cardFor(['name' => 'Omar Said'])->update(['status' => 'suspended']);
        LoyaltyCard::factory()->create(); // another business

        $all = $this->actingAs($this->owner->user)->get('/customers')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Customers/Index')->where('customers.total', 2));
        $this->assertCount(2, $this->names($all));

        $suspended = $this->actingAs($this->owner->user)->get('/customers?status=suspended');
        $this->assertSame(['Omar Said'], $this->names($suspended));
    }

    public function test_show_page_has_card_preview_qr_and_history(): void
    {
        $card = $this->cardFor(['name' => 'Layla Hassan'], stamps: 2);
        LoyaltyTransaction::create(['business_id' => $this->business->id, 'card_id' => $card->id, 'employee_id' => $this->owner->id, 'type' => 'stamp', 'quantity' => 1]);

        $this->actingAs($this->owner->user)->get("/customers/{$card->customer_id}")->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Customers/Show')
                ->where('cards.0.stamps_count', 2)
                ->where('cards.0.stamps_required', 4)
                ->where('cards.0.qr_svg', fn ($svg) => str_starts_with($svg, '<svg'))
                ->where('cards.0.card_url', url('/c/'.$card->publicToken()))
                ->has('timeline', 1)
                ->has('enrollable', 0));
    }

    public function test_staff_cannot_open_customers(): void
    {
        $staff = Employee::factory()->for($this->business)->staff()->create();
        $this->actingAs($staff->user)->get('/customers')->assertForbidden();
    }

    public function test_foreign_customer_is_404(): void
    {
        $foreign = Customer::factory()->create();
        $this->actingAs($this->owner->user)->get("/customers/{$foreign->id}")->assertNotFound();
    }

    public function test_create_customer_with_card(): void
    {
        $this->actingAs($this->owner->user)->post('/customers', [
            'name' => 'Noura Ali',
            'phone' => '9999 1234',
            'email' => 'Noura@Example.test',
            'locale' => 'ar',
            'marketing_consent' => false,
            'program_id' => $this->program->id,
        ])->assertRedirect();

        $customer = Customer::where('name', 'Noura Ali')->firstOrFail();
        $this->assertSame('noura@example.test', $customer->email);
        $this->assertSame(1, $customer->cards()->count());
        $this->assertTrue(AuditLog::where('action', 'customer.created')->exists());
    }

    public function test_manual_adjustment_requires_note_and_audits(): void
    {
        Queue::fake();
        $card = $this->cardFor(['name' => 'Layla Hassan'], stamps: 3);

        $this->actingAs($this->owner->user)
            ->post("/cards/{$card->id}/adjust", ['quantity' => 2])
            ->assertSessionHasErrors('note');
        $this->assertSame(3, $card->fresh()->stamps_count);

        $this->actingAs($this->owner->user)
            ->post("/cards/{$card->id}/adjust", ['quantity' => 2, 'note' => 'Missed stamp last week'])
            ->assertRedirect()->assertSessionHas('success');

        // 3 + 2 = 5 with a target of 4: one reward issued, one stamp carried over.
        $card->refresh();
        $this->assertSame(1, $card->stamps_count);
        $this->assertSame(1, $card->rewards_available);
        $this->assertSame(5, $card->lifetime_stamps);
        $this->assertSame(1, LoyaltyReward::where('card_id', $card->id)->count());

        $adjustment = LoyaltyTransaction::where('card_id', $card->id)->where('type', TransactionType::Adjustment)->sole();
        $this->assertSame(2, $adjustment->quantity);
        $this->assertSame('Missed stamp last week', $adjustment->note);
        $this->assertSame($this->owner->id, $adjustment->employee_id);

        $log = AuditLog::where('action', 'card.adjusted')->sole();
        $this->assertSame('Missed stamp last week', $log->changes['note']);
        Queue::assertPushed(SyncWalletPasses::class, fn ($job) => $job->cardId === $card->id);
    }

    public function test_negative_adjustment_never_goes_below_zero(): void
    {
        Queue::fake();
        $card = $this->cardFor(['name' => 'Layla Hassan'], stamps: 2);

        $this->actingAs($this->owner->user)
            ->post("/cards/{$card->id}/adjust", ['quantity' => -5, 'note' => 'Stamped by mistake'])
            ->assertRedirect();

        $this->assertSame(0, $card->fresh()->stamps_count);
        $this->assertSame(-2, LoyaltyTransaction::where('type', TransactionType::Adjustment)->sole()->quantity);
    }

    public function test_rotate_qr_changes_token_and_queues_sync(): void
    {
        Queue::fake();
        $card = $this->cardFor(['name' => 'Layla Hassan']);
        $old = $card->qrToken();

        $this->actingAs($this->owner->user)->post("/cards/{$card->id}/rotate-qr")->assertRedirect();

        $card->refresh();
        $this->assertNotSame($old, $card->qrToken());
        $this->assertNull(LoyaltyCard::findByQrToken($old));
        $this->assertSame($card->id, LoyaltyCard::findByQrToken($card->qrToken())->id);
        $this->assertTrue(AuditLog::where('action', 'card.qr_rotated')->exists());
        $this->assertStringNotContainsString($old, json_encode(AuditLog::where('action', 'card.qr_rotated')->sole()->changes));
        Queue::assertPushed(SyncWalletPasses::class, fn ($job) => $job->cardId === $card->id);
    }

    public function test_suspend_and_reactivate_card(): void
    {
        Queue::fake();
        $card = $this->cardFor(['name' => 'Layla Hassan']);

        $this->actingAs($this->owner->user)->patch("/cards/{$card->id}/status", ['status' => 'suspended'])->assertRedirect();
        $this->assertSame('suspended', $card->fresh()->status->value);
        $this->actingAs($this->owner->user)->patch("/cards/{$card->id}/status", ['status' => 'active'])->assertRedirect();
        $this->assertSame('active', $card->fresh()->status->value);
        $this->assertSame(2, AuditLog::where('action', 'card.status_changed')->count());
    }

    public function test_staff_sees_only_own_transactions(): void
    {
        $staff = Employee::factory()->for($this->business)->staff()->create();
        $card = $this->cardFor(['name' => 'Layla Hassan']);
        foreach ([$staff, $this->owner, $this->owner] as $employee) {
            LoyaltyTransaction::create(['business_id' => $this->business->id, 'card_id' => $card->id, 'employee_id' => $employee->id, 'type' => 'stamp', 'quantity' => 1]);
        }

        $this->actingAs($staff->user)->get('/transactions')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Transactions/Index')->where('transactions.total', 1)->where('canExport', false));
        // Trying to look at someone else's rows is ignored, not honoured.
        $this->actingAs($staff->user)->get("/transactions?employee={$this->owner->id}")
            ->assertInertia(fn (Assert $p) => $p->where('transactions.total', 1));
        $this->actingAs($this->owner->user)->get('/transactions')
            ->assertInertia(fn (Assert $p) => $p->where('transactions.total', 3)->where('canExport', true));
        $this->actingAs($staff->user)->get('/transactions/export')->assertForbidden();
    }

    public function test_csv_export_streams_rows(): void
    {
        $card = $this->cardFor(['name' => 'Layla Hassan']);
        LoyaltyTransaction::create(['business_id' => $this->business->id, 'card_id' => $card->id, 'employee_id' => $this->owner->id, 'type' => 'stamp', 'quantity' => 1]);
        LoyaltyTransaction::create(['business_id' => $this->business->id, 'card_id' => $card->id, 'employee_id' => $this->owner->id, 'type' => 'adjustment', 'quantity' => -1, 'note' => '=HYPERLINK("x")']);
        $other = LoyaltyCard::factory()->create();
        LoyaltyTransaction::create(['business_id' => $other->business_id, 'card_id' => $other->id, 'type' => 'stamp', 'quantity' => 1]);

        $response = $this->actingAs($this->owner->user)->get('/transactions/export?type=adjustment')->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));

        $lines = array_values(array_filter(explode("\n", $response->streamedContent())));
        $this->assertCount(2, $lines); // header + the one adjustment row
        $this->assertStringContainsString('adjustment', $lines[1]);
        $this->assertStringContainsString($card->display_code, $lines[1]);
        $this->assertStringContainsString("'=HYPERLINK", $lines[1]); // formula injection neutralised
    }

    public function test_audit_log_is_owner_only(): void
    {
        $manager = Employee::factory()->for($this->business)->manager()->create();
        $this->actingAs($manager->user)->get('/audit')->assertForbidden();
        $this->actingAs($this->owner->user)->get('/audit')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Audit/Index'));
    }
}
