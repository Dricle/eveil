<?php

use App\Ai\Tools\DismissArticleIdea;
use App\Ai\Tools\DraftArticle;
use App\Ai\Tools\GetArticle;
use App\Ai\Tools\ListArticleIdeas;
use App\Ai\Tools\MarkArticlePublished;
use App\Ai\Tools\UpdateArticle;
use App\Enums\ArticleStatus;
use App\Enums\InsightStatus;
use App\Jobs\FetchPublishedArticle;
use App\Jobs\GenerateArticle;
use App\Models\Article;
use App\Models\Insight;
use App\Models\Project;
use Illuminate\Support\Facades\Queue;
use Laravel\Ai\Tools\Request;

it('queues an article from the user\'s brief rather than writing it in the chat', function () {
    Queue::fake();
    $project = Project::factory()->create();

    (new DraftArticle($project))->handle(new Request(['brief' => 'We just shipped dark mode.']));

    Queue::assertPushed(GenerateArticle::class, fn (GenerateArticle $job): bool => $job->project->is($project) && $job->brief === 'We just shipped dark mode.');
});

it('rewrites only what the user asked to change on a draft', function () {
    $project = Project::factory()->create();
    $article = Article::factory()->create(['project_id' => $project->id, 'title' => 'Old title']);

    (new UpdateArticle($project))->handle(new Request(['article_id' => $article->id, 'body' => 'Rewritten body']));

    expect($article->fresh())
        ->title->toBe('Old title')
        ->body->toBe('Rewritten body');
});

it('refuses to rewrite an article already live', function () {
    $project = Project::factory()->create();
    $article = Article::factory()->published()->create(['project_id' => $project->id, 'body' => 'Live body']);

    $result = (new UpdateArticle($project))->handle(new Request(['article_id' => $article->id, 'body' => 'Rewritten']));

    expect((string) $result)->toContain('published')
        ->and($article->fresh()->body)->toBe('Live body');
});

it('marks an article published with the URL it went live at', function () {
    Queue::fake();
    $project = Project::factory()->create();
    $article = Article::factory()->create(['project_id' => $project->id]);

    (new MarkArticlePublished($project))->handle(new Request(['article_id' => $article->id, 'published_url' => 'https://acme.test/blog/widgets']));

    expect($article->fresh())
        ->status->toBe(ArticleStatus::Published)
        ->published_url->toBe('https://acme.test/blog/widgets')
        ->published_at->not->toBeNull();
    Queue::assertPushed(FetchPublishedArticle::class, fn (FetchPublishedArticle $job): bool => $job->url === 'https://acme.test/blog/widgets');
});

it('does not mark an article published without a real URL', function () {
    Queue::fake();
    $project = Project::factory()->create();
    $article = Article::factory()->create(['project_id' => $project->id]);

    $result = (new MarkArticlePublished($project))->handle(new Request(['article_id' => $article->id, 'published_url' => '/blog/widgets']));

    expect((string) $result)->toStartWith('Not marked as published')
        ->and($article->fresh()->status)->toBe(ArticleStatus::Draft);
    Queue::assertNothingPushed();
});

it('never marks another project\'s article published', function () {
    Queue::fake();
    $project = Project::factory()->create();
    $foreign = Article::factory()->create();

    $result = (new MarkArticlePublished($project))->handle(new Request(['article_id' => $foreign->id, 'published_url' => 'https://acme.test/blog/widgets']));

    expect((string) $result)->toContain('No article')
        ->and($foreign->fresh()->status)->toBe(ArticleStatus::Draft);
    Queue::assertNothingPushed();
});

it('never reads another project\'s article', function () {
    $project = Project::factory()->create();
    $foreign = Article::factory()->create();

    $result = (new GetArticle($project))->handle(new Request(['article_id' => $foreign->id]));

    expect((string) $result)->toContain('No article');
});

it('lists only this project\'s open article ideas', function () {
    $project = Project::factory()->create();
    Insight::factory()->create(['project_id' => $project->id, 'angle' => 'Open angle']);
    Insight::factory()->create(['project_id' => $project->id, 'angle' => 'Dismissed angle', 'status' => InsightStatus::Dismissed]);
    Insight::factory()->create(['angle' => 'Foreign angle']);

    $result = (string) (new ListArticleIdeas($project))->handle(new Request([]));

    expect($result)->toContain('Open angle')
        ->not->toContain('Dismissed angle')
        ->not->toContain('Foreign angle');
});

it('writes an open idea when given its id', function () {
    Queue::fake();
    $project = Project::factory()->create();
    $idea = Insight::factory()->create(['project_id' => $project->id]);

    (new DraftArticle($project))->handle(new Request(['idea_id' => $idea->id]));

    Queue::assertPushed(GenerateArticle::class, fn (GenerateArticle $job): bool => $job->ideaId === $idea->id && $job->brief === null);
});

it('refuses to write another project\'s idea', function () {
    Queue::fake();
    $project = Project::factory()->create();
    $foreign = Insight::factory()->create();

    $result = (new DraftArticle($project))->handle(new Request(['idea_id' => $foreign->id]));

    expect((string) $result)->toContain('No open article idea');
    Queue::assertNothingPushed();
});

it('dismisses an idea for good', function () {
    $project = Project::factory()->create();
    $idea = Insight::factory()->create(['project_id' => $project->id]);

    (new DismissArticleIdea($project))->handle(new Request(['idea_id' => $idea->id]));

    expect($idea->fresh()->status)->toBe(InsightStatus::Dismissed);
});
