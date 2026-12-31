<?php

namespace App\Ai\Tools;

use App\Actions\MarkArticlePublished as MarkArticlePublishedAction;
use App\Models\Article;
use App\Models\Project;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * The SEO page's "Mark as published": records where an article went live.
 * It publishes nothing itself, the article is already on the user's site.
 */
class MarkArticlePublished implements Tool
{
    public function __construct(private Project $project) {}

    public function description(): Stringable|string
    {
        return <<<'TEXT'
        Marks an SEO article as published, with the URL it is live at. It does
        not publish anything: call it only once the article is on the user's
        site, with the real address, never a guessed one. Calling it again on a
        published article corrects its URL.
        TEXT;
    }

    public function handle(Request $request): Stringable|string
    {
        $article = Article::query()
            ->where('project_id', $this->project->id)
            ->find($request->integer('article_id'));

        if ($article === null) {
            return 'No article with that id exists on this project. Call ListArticles first.';
        }

        $validator = Validator::make($request->all(), [
            'published_url' => ['required', 'string', 'url:http,https', 'max:2048'],
        ]);

        if ($validator->fails()) {
            return 'Not marked as published: '.implode(' ', $validator->errors()->all());
        }

        $url = $validator->validated()['published_url'];

        app(MarkArticlePublishedAction::class)->handle($article, $url);

        return "Article #{$article->id} marked as published at {$url}.";
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'article_id' => $schema->integer()->description('The article that went live, from ListArticles.')->required(),
            'published_url' => $schema->string()->description('The full address the article is live at.')->required(),
        ];
    }
}
