<?php

namespace App\Models;

use App\Enums\EmailExampleSource;
use Database\Factories\EmailExampleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A subject/body pair used for sequence drafting. Promoted templates remain
 * attributable to the originating project. Operator-curated examples provide
 * a fallback for projects without a proven template of their own.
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

    private const SAMPLE_SIZE = 3;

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
        $examples = static::query()->where('source', EmailExampleSource::Campaign)
            ->whereHas('stepVariant.step.campaign', fn ($campaign) => $campaign->where('project_id', $project->id))
            ->latest('id')->limit(self::SAMPLE_SIZE)->get(['subject', 'body']);

        if ($examples->isEmpty()) {
            $examples = static::query()->where('source', EmailExampleSource::Manual)
                ->latest('id')->limit(self::SAMPLE_SIZE)->get(['subject', 'body']);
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
