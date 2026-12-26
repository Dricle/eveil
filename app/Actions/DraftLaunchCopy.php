<?php

namespace App\Actions;

use App\Ai\Agents\LaunchCopywriter;
use App\Enums\AgentRunStatus;
use App\Jobs\DraftLaunchCopy as DraftLaunchCopyJob;
use App\Jobs\DraftLaunchKit;
use App\Models\AgentRun;
use App\Models\LaunchItem;
use App\Models\LaunchVenue;
use App\Models\Project;

/**
 * Writes the copy for one venue on the checklist and keeps it on the item,
 * replacing the previous draft: asking again means the last one did not do.
 *
 * A model does not count characters, and a venue's form cuts or refuses a
 * field over its limit. So the copy comes back field by field with each
 * limit, and a draft with a field over it goes back once to be shortened.
 * ponytail: one shortening pass; a field still over after it is kept and
 * left for the user to trim.
 *
 * Most of the catalog has no rules of its own and asks for the same fields:
 * those venues share the project's listing kit, one listing with the
 * description in several lengths, kept on the project and never on a row.
 */
class DraftLaunchCopy
{
    /**
     * "Write copy" on a row, from the page or Evie: queues the copywriter,
     * with its run row opened now so the row shows a spinner. A venue with no
     * rules uses the listing kit, written now if there is none yet.
     *
     * @return bool whether the copy is already there, as the kit
     */
    public function request(LaunchItem $item): bool
    {
        if ($item->venue->rules === null) {
            if ($item->project->launch_kit !== null) {
                return true;
            }

            $this->requestKit($item->project);

            return false;
        }

        if ($item->agentRun?->isInFlight()) {
            return false;
        }

        $run = $this->openRun($item->project);
        $item->update(['agent_run_id' => $run->id]);
        DraftLaunchCopyJob::dispatch($item, $run);

        return false;
    }

    /**
     * Queues the listing kit, replacing the current one once written.
     */
    public function requestKit(Project $project): void
    {
        if ($project->launchKitRun?->isInFlight()) {
            return;
        }

        $run = $this->openRun($project);
        $project->update(['launch_kit_run_id' => $run->id]);
        DraftLaunchKit::dispatch($project, $run);
    }

    public function handle(LaunchItem $item, ?AgentRun $run = null): void
    {
        $item->update(['draft' => self::asText($this->write($item->project, $item->venue, $run))]);
    }

    public function handleKit(Project $project, ?AgentRun $run = null): void
    {
        $project->update(['launch_kit' => $this->write($project, null, $run) ?: $project->launch_kit]);
    }

    /**
     * @param  list<array{name: string, text: string, max_characters: int}>  $fields
     */
    public static function asText(array $fields): string
    {
        return collect($fields)
            ->map(fn (array $field): string => "{$field['name']}:\n{$field['text']}")
            ->implode("\n\n");
    }

    private function openRun(Project $project): AgentRun
    {
        return AgentRun::create([
            'project_id' => $project->id,
            'agent' => LaunchCopywriter::slug(),
            'status' => AgentRunStatus::Pending,
        ]);
    }

    /**
     * @return list<array{name: string, text: string, max_characters: int}>
     */
    private function write(Project $project, ?LaunchVenue $venue, ?AgentRun $run): array
    {
        $agent = new LaunchCopywriter($project, $venue);

        if ($run !== null) {
            $agent->recordInto($run);
        }

        $fields = $this->fields($agent, $venue);

        if (array_filter($fields, $this->isTooLong(...)) !== []) {
            $fields = $this->fields(new LaunchCopywriter($project, $venue, $fields), $venue) ?: $fields;
        }

        return $fields;
    }

    /**
     * The kit's limits are ours, so they win over the ones the model reports.
     *
     * @return list<array{name: string, text: string, max_characters: int}>
     */
    private function fields(LaunchCopywriter $agent, ?LaunchVenue $venue): array
    {
        /** @var list<array{name: string, text: string, max_characters: int}> $fields */
        $fields = $agent->write()->structured['fields'] ?? [];

        return array_map(fn (array $field): array => [
            'name' => $field['name'],
            'text' => trim($field['text']),
            'max_characters' => $venue === null
                ? LaunchCopywriter::KIT_FIELDS[$field['name']] ?? $field['max_characters']
                : $field['max_characters'],
        ], $fields);
    }

    /**
     * @param  array{name: string, text: string, max_characters: int}  $field
     */
    private function isTooLong(array $field): bool
    {
        return $field['max_characters'] > 0 && mb_strlen($field['text']) > $field['max_characters'];
    }
}
