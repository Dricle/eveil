<?php

namespace App\Actions;

use App\Enums\EmailAccountStatus;
use App\Models\EmailAccount;
use App\Models\Project;
use Carbon\CarbonInterface;

/**
 * The mailbox behind a "Connect with Google" or "Connect with Microsoft" that
 * went through, owned by the organization and granted to the project it was
 * connected from.
 *
 * Connecting an address the organization already has switches that mailbox over
 * instead of making a second one, so its history, limits and ramp-up carry on.
 */
class ConnectOAuthMailbox
{
    /**
     * Microsoft's are never dialled, its mail goes over Graph: they are what
     * the mailbox falls back to if somebody ever gives it a password.
     */
    private const SERVERS = [
        'google' => ['smtp_host' => 'smtp.gmail.com', 'imap_host' => 'imap.gmail.com'],
        'microsoft' => ['smtp_host' => 'smtp.office365.com', 'imap_host' => 'outlook.office365.com'],
    ];

    /**
     * @param  'google'|'microsoft'  $provider
     * @param  array{email: string, name: string, refresh_token: string, access_token: string, expires_at: CarbonInterface}  $granted
     */
    public function handle(Project $project, string $provider, array $granted): EmailAccount
    {
        $mailbox = EmailAccount::query()->firstOrNew([
            'organization_id' => $project->organization_id,
            'from_email' => $granted['email'],
        ]);

        if (! $mailbox->exists) {
            $mailbox->fill([
                'name' => $granted['email'],
                'from_name' => $granted['name'],
                // Ramped from the day it is connected, like any new mailbox.
                'ramp_up_started_at' => now(),
            ]);
        }

        // An IMAP UID and a Graph date are not the same cursor: kept across
        // the switch, it would skip every reply from now on. Rereading is
        // safe, a reply already recorded is recognised by its Message-ID.
        if ($mailbox->usesMicrosoft() !== ($provider === 'microsoft')) {
            $mailbox->last_inbound_uid = null;
        }

        $mailbox->fill([
            ...self::SERVERS[$provider],
            'smtp_port' => 587,
            'smtp_encryption' => 'starttls',
            'smtp_username' => $granted['email'],
            'smtp_password' => null,
            'imap_port' => 993,
            'imap_encryption' => 'tls',
            'imap_username' => $granted['email'],
            'imap_password' => null,
            'oauth_provider' => $provider,
            'oauth_refresh_token' => $granted['refresh_token'],
            'oauth_access_token' => $granted['access_token'],
            'oauth_expires_at' => $granted['expires_at'],
        ]);

        // A mailbox stopped by a refused login is what reconnecting fixes. One
        // paused by the bounce breaker stays paused: a new token says nothing
        // about the addresses it was bouncing on.
        if ($mailbox->status === EmailAccountStatus::Error) {
            $mailbox->fill(['status' => EmailAccountStatus::Active, 'last_error' => null, 'imap_failures' => 0]);
        }

        $mailbox->save();
        $mailbox->projects()->syncWithoutDetaching([$project->id]);

        return $mailbox;
    }
}
