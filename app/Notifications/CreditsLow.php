<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The balance just dropped under the warning line, while there is still
 * enough left to act on it. `CreditsDepleted` only arrives once everything has
 * already stopped.
 */
class CreditsLow extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $organizationName, public string $projectSlug, public int $balance) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("{$this->organizationName} is running low on credits")
            ->line("**{$this->organizationName}** has {$this->balance} credits left.")
            ->line('When they run out, searches, qualifications and drafts pause until you top up. Turning on auto top-up keeps them running.')
            ->action('Buy credits', route('settings.organization.billing.edit', $this->projectSlug));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'organization_name' => $this->organizationName,
            'balance' => $this->balance,
        ];
    }
}
