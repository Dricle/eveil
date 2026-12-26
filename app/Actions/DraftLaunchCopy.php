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
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use RuntimeException;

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

        $run = $this->claim($item, 'agent_run_id');

        if ($run !== null) {
            DraftLaunchCopyJob::dispatch($item, $run);
        }

        return false;
    }

    /**
     * Queues the listing kit, replacing the current one once written.
     */
    public function requestKit(Project $project): void
    {
        $run = $this->claim($project, 'launch_kit_run_id');

        if ($run !== null) {
            DraftLaunchKit::dispatch($project, $run);
        }
    }

    public function handle(LaunchItem $item, ?AgentRun $run = null): void
    {
        $fields = $this->write($item, 'agent_run_id', $item->project, $item->venue, $run);

        $item->update(['draft' => self::asText($fields), 'agent_run_id' => null]);
    }

    public function handleKit(Project $project, ?AgentRun $run = null): void
    {
        $fields = $this->write($project, 'launch_kit_run_id', $project, null, $run);

        $project->update(['launch_kit' => $fields, 'launch_kit_run_id' => null]);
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

    /**
     * Opens the run and points the row at it, unless one is already being
     * written. Under a lock: two people asking at once must not pay twice.
     */
    private function claim(LaunchItem|Project $owner, string $column): ?AgentRun
    {
        return DB::transaction(function () use ($owner, $column): ?AgentRun {
            $owner->newQueryWithoutScopes()->whereKey($owner->getKey())->lockForUpdate()->first();
            $owner->refresh();

            if (AgentRun::query()->whereKey($owner->getAttribute($column))->first()?->isAwaitingResult()) {
                return null;
            }

            return $this->openRun($owner, $column);
        });
    }

    private function openRun(LaunchItem|Project $owner, string $column): AgentRun
    {
        $run = AgentRun::create([
            'project_id' => $owner instanceof Project ? $owner->id : $owner->project_id,
            'agent' => LaunchCopywriter::slug(),
            'status' => AgentRunStatus::Pending,
        ]);

        $owner->update([$column => $run->id]);

        return $run;
    }

    /**
     * The row points at the run of the call being made, and the caller clears
     * it in the same write as the result: until then the page keeps polling.
     *
     * @return list<array{name: string, text: string, max_characters: int}>
     */
    private function write(LaunchItem|Project $owner, string $column, Project $project, ?LaunchVenue $venue, ?AgentRun $run): array
    {
        if ($run !== null) {
            // A retry of the job starts over from its first run.
            $owner->update([$column => $run->id]);
        }

        $fields = $this->fields(new LaunchCopywriter($project, $venue), $run ?? $this->openRun($owner, $column), $venue);

        if (array_filter($fields, $this->isTooLong(...)) !== []) {
            $fields = $this->fields(new LaunchCopywriter($project, $venue, $fields), $this->openRun($owner, $column), $venue);
        }

        return $fields;
    }

    /**
     * An answer with nothing in it, or a kit with a field missing, throws: it
     * must not replace copy that was complete.
     *
     * @return list<array{name: string, text: string, max_characters: int}>
     */
    private function fields(LaunchCopywriter $agent, AgentRun $run, ?LaunchVenue $venue): array
    {
        $answer = $agent->recordInto($run)->write()->structured;

        /** @var list<array{name: string, text: string, max_characters: int}> $fields */
        $fields = $venue === null
            ? array_values(Arr::map(LaunchCopywriter::KIT_FIELDS, fn (array $field, string $key): array => [...$field, 'text' => $answer[$key] ?? '']))
            : $answer['fields'] ?? [];

        $fields = array_map(fn (array $field): array => [...$field, 'text' => trim($field['text'])], $fields);

        if ($fields === [] || ($venue === null && in_array('', array_column($fields, 'text'), true))) {
            throw new RuntimeException('The model left part of the copy out. Try again.');
        }

        return $fields;
    }

    /**
     * @param  array{name: string, text: string, max_characters: int}  $field
     */
    private function isTooLong(array $field): bool
    {
        return $field['max_characters'] > 0 && mb_strlen($field['text']) > $field['max_characters'];
    }
}
