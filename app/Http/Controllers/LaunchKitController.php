<?php

namespace App\Http\Controllers;

use App\Actions\DraftLaunchCopy;
use App\Support\CurrentProject;
use Illuminate\Http\RedirectResponse;

/**
 * "Write my listing" on the Launch page: the one listing pasted into every
 * venue with no rules of its own, in each length a form may ask for.
 */
class LaunchKitController extends Controller
{
    public function store(CurrentProject $currentProject, DraftLaunchCopy $draft): RedirectResponse
    {
        $draft->requestKit($currentProject->getOrFail());

        return back();
    }
}
