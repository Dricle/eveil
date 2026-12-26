<?php

namespace App\Http\Controllers;

use App\Actions\DraftLaunchCopy;
use App\Models\LaunchItem;
use Illuminate\Http\RedirectResponse;

/**
 * "Write copy" on one checklist row, for a venue with rules of its own. The
 * others share the listing kit (`LaunchKitController`).
 */
class LaunchDraftController extends Controller
{
    public function store(int $launchItem, DraftLaunchCopy $draft): RedirectResponse
    {
        $draft->request(LaunchItem::query()->findOrFail($launchItem));

        return back();
    }
}
