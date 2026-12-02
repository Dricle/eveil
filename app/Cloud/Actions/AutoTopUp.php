<?php

namespace App\Cloud\Actions;

use App\Cloud\Models\CreditTransaction;
use App\Models\Organization;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Cashier\PaymentMethod;
use Throwable;

/**
 * Checked after every debit (`CreditSpendGuard::charge()`): the pay-as-you-go
 * answer to a subscription's auto-renewal, an off-session charge against the
 * card already on file rather than a redirect the customer has to complete.
 *
 * Never called from inside `Organization::debit()`'s transaction: the Stripe
 * call is a network round-trip and must never hold a DB lock while it runs.
 */
class AutoTopUp
{
    public function __construct(private Settings $settings) {}

    public function maybeTrigger(Organization $organization, int $needed = 0): void
    {
        if ($organization->auto_topup_threshold === null || $organization->auto_topup_amount_cents === null) {
            return;
        }

        if ($organization->credits_balance > $organization->auto_topup_threshold && $organization->credits_balance >= $needed) {
            return;
        }

        if (! $organization->hasDefaultPaymentMethod()) {
            return;
        }

        $amountCents = $organization->auto_topup_amount_cents;

        if ($organization->autoTopUpCapExceededBy($amountCents)) {
            Log::info('Auto top-up skipped: monthly cap reached.', ['organization_id' => $organization->id]);

            return;
        }

        // The atomic claim, not a prior SELECT: two agent calls can cross
        // the threshold within moments of each other, and only one may
        // reach for the card.
        if (! $organization->claimAutoTopUpLock()) {
            return;
        }

        $credits = intdiv($amountCents * $this->settings->int('billing.credits_per_dollar'), 100);

        // `defaultPaymentMethod()` returns `Cashier\PaymentMethod|Stripe\Card
        // |Stripe\BankAccount` - only Cashier's own wrapper lacks a declared
        // `id` (it proxies to Stripe via `__get`), so it is the one branch
        // that needs unwrapping to the raw Stripe object first.
        $paymentMethod = $organization->defaultPaymentMethod();
        $paymentMethodId = $paymentMethod instanceof PaymentMethod
            ? $paymentMethod->asStripePaymentMethod()->id
            : $paymentMethod->id;

        // An Invoice, not a bare `charge()`: a PaymentIntent on its own
        // never shows up in the Billing Portal's invoice history.
        $invoice = null;

        try {
            // `exclude`: only the line added below, never a stray pending item.
            $invoice = $organization->createInvoice([
                'pending_invoice_items_behavior' => 'exclude',
                'auto_advance' => false,
            ]);
            $organization->tab('Eveil Credits top-up', $amountCents, ['invoice' => $invoice->asStripeInvoice()->id]);
            $invoice->pay(['off_session' => true, 'payment_method' => $paymentMethodId]);
        } catch (Throwable $e) {
            // A card decline here is routine, not exceptional: the customer
            // finds out from a low balance, same as any other failed
            // recharge. The lock's cooldown is what stops this from retrying
            // on every single debit until the card is fixed.
            Log::warning('Auto top-up charge failed.', ['organization_id' => $organization->id, 'error' => $e->getMessage()]);

            // An unpaid invoice left open could be paid later from the
            // portal, and nothing would grant credits for it.
            if ($invoice !== null) {
                rescue(function () use ($invoice): void {
                    $invoice->refresh();
                    $invoice->isDraft() ? $invoice->delete() : $invoice->void();
                });
            }

            return;
        }

        $stripeInvoiceId = $invoice->asStripeInvoice()->id;

        DB::transaction(function () use ($organization, $credits, $amountCents, $stripeInvoiceId): void {
            $organization->increment('credits_balance', $credits, ['out_of_credit_notified_at' => null]);
            $organization->recordAutoTopUpSpend($amountCents);

            CreditTransaction::create([
                'organization_id' => $organization->id,
                'type' => 'grant_purchase',
                'credits' => $credits,
                'stripe_event_id' => $stripeInvoiceId,
            ]);
        });
    }
}
