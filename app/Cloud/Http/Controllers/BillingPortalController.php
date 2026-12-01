<?php

namespace App\Cloud\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\CurrentProject;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Billing details (address, VAT number) and invoice history, entirely
 * Stripe-hosted: the Billing Portal
 * lists every invoice a customer has (including one-time top-ups, since
 * `StartCheckout` turns each into a real Invoice via `invoice_creation`) and
 * serves the PDFs itself. Nothing here to list, store or render.
 */
class BillingPortalController extends Controller
{
    public function __construct(private CurrentProject $currentProject) {}

    public function create(): Response
    {
        $organization = $this->currentProject->organization();

        // The portal is also where the billing address and VAT number are
        // entered, which can come before any top-up: Stripe's `setup` mode
        // Checkout (adding a card) cannot collect tax IDs. The portal needs
        // a Stripe customer to open on, so make one if none exists yet.
        $organization->createOrGetStripeCustomer();

        // Same reasoning as `CheckoutController`: the link is marked
        // `external` in the template, but wrap it anyway in case an Inertia
        // visit ever reaches this route regardless.
        return Inertia::location(
            $organization->redirectToBillingPortal(route('settings.organization.billing.edit'))
        );
    }
}
