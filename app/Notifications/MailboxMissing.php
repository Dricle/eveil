<?php

namespace App\Notifications;

use App\Models\Company;
use App\Models\Lead;
use App\Models\Project;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The day after the first emails were written for a project that still has
 * nowhere to send them from.
 *
 * Every project that never connected a mailbox sent nothing, so this is the one
 * reminder worth sending. Queued with a delay, and the figures are read when it
 * goes out rather than when it was queued: a day of searching is what makes the
 * mail worth opening. Connecting a mailbox in the meantime cancels it.
 */
class MailboxMissing extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $projectId) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        $project = Project::query()->find($this->projectId);

        return $project !== null && $project->email_enabled && ! $project->emailAccounts()->exists();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $project = Project::query()->findOrFail($this->projectId);

        // Explicit project filters: no current project is set on a queued
        // notification, so the project scope would not narrow these.
        $companies = Company::query()->where('project_id', $project->id)->count();
        $contacts = Lead::query()->where('project_id', $project->id)->contactable()->withSendableEmail()->count();

        $found = $contacts > 0
            ? "Eveil found **{$companies}** ".str('company')->plural($companies)." and **{$contacts}** ".str('person')->plural($contacts).' to write to'
            : "Eveil found **{$companies}** ".str('company')->plural($companies).' so far';

        return (new MailMessage)
            ->subject("Your first emails for {$project->name} are written")
            ->line("{$found} for **{$project->name}**, and the emails they would receive are written.")
            ->line('Nothing can go out yet: emails leave from your own mailbox, and none is connected.')
            ->action('See the email and connect a mailbox', route('onboarding', ['project' => $project->slug]))
            ->line('Searching resumes once a mailbox is connected.');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return ['project_id' => $this->projectId];
    }
}
