<?php

namespace App\Http\Controllers;

use App\Actions\RunDiscovery;
use App\Actions\WriteMissingCampaigns;
use App\Models\TargetProfile;
use App\Support\CurrentProject;
use Illuminate\Http\RedirectResponse;

/**
 * "These are the right people": the last confirmation of the first run, and the
 * one that starts the searching.
 *
 * One run per active profile, because that is what the user just agreed to: a
 * profile they left switched on is one they want looked for. Each run carries
 * its own budget, so this cannot become an unbounded fan-out.
 *
 * The emails are written in the same click rather than on the hourly tick:
 * they come from the portrait, not from the leads, so nothing needs to be found
 * first, and the end of the onboarding shows one of them written for a company
 * the search turned up. That mail is what makes connecting a mailbox worth it.
 */
class OnboardingSearchController extends Controller
{
    public function store(RunDiscovery $discover, WriteMissingCampaigns $write, CurrentProject $currentProject): RedirectResponse
    {
        // The screen never asks with email switched off. A stale tab still
        // could, and the search is the one thing the switch promised to stop.
        $project = $currentProject->getOrFail();

        if (! $project->email_enabled) {
            return back();
        }

        TargetProfile::query()
            ->where('is_active', true)
            ->whereDoesntHave('discoveryRuns')
            ->orderBy('id')
            ->get()
            ->each(fn (TargetProfile $profile) => $discover->handle($profile));

        $write->handle($project);

        return back();
    }
}
