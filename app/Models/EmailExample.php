<?php

namespace App\Models;

use App\Enums\EmailExampleSource;
use Database\Factories\EmailExampleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A subject/body pair used for sequence drafting. Promoted templates remain
 * attributable to the originating project, whose own come first. Proven
 * templates from other projects fill the rest, so a new project does not
 * start from zero, then operator-curated ones. What is stored is a step's
 * template, written before any lead exists, so there is no name or company
 * in it; the writer is told to take only structure from it.
 *
 * @property int $id
 * @property string $subject
 * @property string $body
 * @property EmailExampleSource $source
 * @property int|null $step_variant_id
 * @property int|null $added_by_user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['subject', 'body', 'source', 'step_variant_id', 'added_by_user_id'])]
class EmailExample extends Model
{
    /** @use HasFactory<EmailExampleFactory> */
    use HasFactory;

    private const SAMPLE_SIZE = 5;

    /**
     * @return BelongsTo<StepVariant, $this>
     */
    public function stepVariant(): BelongsTo
    {
        return $this->belongsTo(StepVariant::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by_user_id');
    }

    public static function promptDigest(Project $project): string
    {
        $ownProject = fn (Builder $campaign) => $campaign->where('project_id', $project->id);
        $tiers = [
            static::query()->where('source', EmailExampleSource::Campaign)->whereHas('stepVariant.step.campaign', $ownProject)->latest('id'),
            static::query()->where('source', EmailExampleSource::Campaign)->whereDoesntHave('stepVariant.step.campaign', $ownProject)->inRandomOrder(),
            static::query()->where('source', EmailExampleSource::Manual)->latest('id'),
        ];

        $examples = new Collection;

        foreach ($tiers as $tier) {
            if ($examples->count() >= self::SAMPLE_SIZE) {
                break;
            }

            $examples = $examples->concat($tier->limit(self::SAMPLE_SIZE - $examples->count())->get(['subject', 'body']));
        }

        if ($examples->isEmpty()) {
            return '';
        }

        $sections = $examples->map(fn (self $example): string => "Subject: {$example->subject}\n\n{$example->body}");

        return "## Examples of successful emails\n\n".$sections->implode("\n\n---\n\n");
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => EmailExampleSource::class,
        ];
    }
}
