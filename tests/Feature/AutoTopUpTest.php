<?php

use App\Cloud\Actions\AutoTopUp;
use App\Cloud\Models\CreditTransaction;
use App\Models\Organization;
use Illuminate\Support\Facades\Log;
use Laravel\Cashier\Invoice;

/**
 * The Stripe calls themselves need a real test-mode key to exercise end to
 * end (same gap as checkout - tracked as a GitHub issue), so they are mocked
 * here. What is verified is everything AutoTopUp decides around them: a wrong
 * guard means either an off-session charge nobody asked for, or a recharge
 * that silently never fires.
 */
it('never attempts a charge when auto top-up is not configured', function () {
    $organization = Organization::factory()->create();
    $organization->forceFill(['credits_balance' => 10])->save();

    app(AutoTopUp::class)->maybeTrigger($organization->fresh());

    expect($organization->fresh()->auto_topup_locked_until)->toBeNull();
});

it('never attempts a charge while the balance is still above the threshold', function () {
    $organization = Organization::factory()->create([
        'auto_topup_threshold' => 100,
        'auto_topup_amount_cents' => 2000,
    ]);
    $organization->forceFill(['pm_type' => 'card', 'credits_balance' => 500])->save();

    app(AutoTopUp::class)->maybeTrigger($organization->fresh());

    expect($organization->fresh()->auto_topup_locked_until)->toBeNull();
});

it('never attempts a charge with no payment method on file', function () {
    $organization = Organization::factory()->create([
        'auto_topup_threshold' => 100,
        'auto_topup_amount_cents' => 2000,
    ]);
    $organization->forceFill(['credits_balance' => 10])->save();

    app(AutoTopUp::class)->maybeTrigger($organization->fresh());

    expect($organization->fresh()->auto_topup_locked_until)->toBeNull();
});

it('claims the auto top-up lock atomically, and refuses a second claim during the cooldown', function () {
    $organization = Organization::factory()->create();

    expect($organization->claimAutoTopUpLock())->toBeTrue()
        ->and($organization->fresh()->auto_topup_locked_until)->not->toBeNull()
        ->and($organization->claimAutoTopUpLock())->toBeFalse();
});

it('claims the lock again once the cooldown has passed', function () {
    $organization = Organization::factory()->create();
    $organization->forceFill(['auto_topup_locked_until' => now()->subMinute()])->save();

    expect($organization->claimAutoTopUpLock())->toBeTrue();
});

it('never attempts a charge that would exceed the monthly cap', function () {
    $organization = Organization::factory()->create([
        'auto_topup_threshold' => 100,
        'auto_topup_amount_cents' => 2000,
    ]);
    $organization->forceFill([
        'pm_type' => 'card',
        'credits_balance' => 10,
        'auto_topup_monthly_cap_cents' => 1000,
    ])->save();

    app(AutoTopUp::class)->maybeTrigger($organization->fresh());

    expect($organization->fresh()->auto_topup_locked_until)->toBeNull();
});

it('allows a charge that stays within the monthly cap', function () {
    $organization = Organization::factory()->create();
    $organization->forceFill(['auto_topup_monthly_cap_cents' => 2000])->save();

    expect($organization->autoTopUpCapExceededBy(2000))->toBeFalse()
        ->and($organization->autoTopUpCapExceededBy(2001))->toBeTrue();
});

it('resets the monthly auto top-up spend counter in a new calendar month', function () {
    $organization = Organization::factory()->create();
    $organization->forceFill([
        'auto_topup_monthly_cap_cents' => 1000,
        'auto_topup_spent_cents' => 900,
        'auto_topup_spent_month' => now()->subMonthNoOverflow()->startOfMonth()->toDateString(),
    ])->save();

    expect($organization->autoTopUpCapExceededBy(500))->toBeFalse();

    $organization->recordAutoTopUpSpend(500);

    expect($organization->fresh()->auto_topup_spent_cents)->toBe(500)
        ->and($organization->fresh()->auto_topup_spent_month)->toBe(now()->startOfMonth()->toDateString());
});

function organizationDueForTopUp(Invoice $invoice): Organization
{
    $stored = Organization::factory()->create([
        'auto_topup_threshold' => 100,
        'auto_topup_amount_cents' => 2000,
    ]);
    $stored->forceFill(['credits_balance' => 10])->save();

    $organization = Mockery::mock(Organization::class)->makePartial();
    $organization->setTable('organizations')->setRawAttributes($stored->fresh()->getAttributes(), true);
    $organization->exists = true;
    $organization->shouldReceive('hasDefaultPaymentMethod')->andReturnTrue();
    $organization->shouldReceive('defaultPaymentMethod')->andReturn((object) ['id' => 'pm_1']);
    $organization->shouldReceive('createInvoice')->once()->andReturn($invoice);
    $organization->shouldReceive('tab')->once();

    return $organization;
}

function invoiceMock(): Invoice
{
    $invoice = Mockery::mock(Invoice::class);
    $invoice->shouldReceive('asStripeInvoice')->andReturn(Stripe\Invoice::constructFrom(['id' => 'in_1']));

    return $invoice;
}

it('tops up through a paid Stripe invoice', function () {
    $invoice = invoiceMock();
    $invoice->shouldReceive('pay')->once()->with(['off_session' => true, 'payment_method' => 'pm_1']);
    $organization = organizationDueForTopUp($invoice);

    app(AutoTopUp::class)->maybeTrigger($organization);

    expect(Organization::find($organization->id)->credits_balance)->toBeGreaterThan(10)
        ->and(CreditTransaction::sole()->stripe_event_id)->toBe('in_1');
});

it('voids the invoice and grants nothing when the card is declined', function () {
    $invoice = invoiceMock();
    $invoice->shouldReceive('pay')->andThrow(new RuntimeException('card_declined'));
    $invoice->shouldReceive('refresh')->once();
    $invoice->shouldReceive('isDraft')->andReturnFalse();
    $invoice->shouldReceive('void')->once();
    $organization = organizationDueForTopUp($invoice);

    app(AutoTopUp::class)->maybeTrigger($organization);

    expect(Organization::find($organization->id)->credits_balance)->toBe(10)
        ->and(CreditTransaction::count())->toBe(0);
});

it('treats a balance above the threshold but below the price of the call as needing a top-up', function () {
    $organization = Organization::factory()->create([
        'auto_topup_threshold' => 500,
        'auto_topup_amount_cents' => 2000,
    ]);
    // The cap is exceeded on purpose: reaching that check proves the balance
    // guard did not return early, without needing Stripe.
    $organization->forceFill([
        'pm_type' => 'card',
        'credits_balance' => 580,
        'auto_topup_monthly_cap_cents' => 1000,
    ])->save();

    $reachedCapCheck = false;
    Log::shouldReceive('info')->once()->withArgs(function (string $message) use (&$reachedCapCheck): bool {
        return $reachedCapCheck = str_contains($message, 'monthly cap');
    });

    app(AutoTopUp::class)->maybeTrigger($organization->fresh(), 1100);

    expect($reachedCapCheck)->toBeTrue();
});
