<?php

namespace App\Notifications;

use App\Models\OutreachDecision;
use App\Models\Project;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

/**
 * One mail per outreach review that leaves something waiting for approval.
 */
class OutreachDecisionsAwaiting extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<int, string>  $decisions  one line per waiting decision
     */
    public function __construct(public string $projectName, public string $projectSlug, public array $decisions) {}

    /**
     * @param  Collection<int, OutreachDecision>  $decisions
     */
    public static function for(Project $project, Collection $decisions): self
    {
        return new self(
            $project->name,
            $project->slug,
            $decisions->map(fn (OutreachDecision $decision): string => "{$decision->type->label()}: {$decision->subject()}")->values()->all(),
        );
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $count = count($this->decisions);
        $mail = (new MailMessage)
            ->subject("{$count} outreach ".str('change')->plural($count)." waiting for your approval on {$this->projectName}")
            ->line("Eveil's weekly review of **{$this->projectName}** left these waiting for you:");

        foreach ($this->decisions as $decision) {
            $mail->line("- {$decision}");
        }

        return $mail
            ->action('Review them', route('campaigns.index', $this->projectSlug))
            ->line('Nothing changes until you approve.');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return ['project_name' => $this->projectName, 'decisions' => $this->decisions];
    }
}
