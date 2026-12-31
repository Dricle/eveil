<?php

namespace App\Actions;

use App\Enums\ArticleStatus;
use App\Jobs\FetchPublishedArticle;
use App\Models\Article;

/**
 * "I published it": the URL is what the next draft reads to avoid writing the
 * same article again, and it is fetched into the shared page cache in the
 * background. Running it again on a live article corrects a mistyped URL and
 * keeps the original publication date.
 */
class MarkArticlePublished
{
    public function handle(Article $article, string $url): void
    {
        $article->update([
            'status' => ArticleStatus::Published,
            'published_url' => $url,
            'published_at' => $article->published_at ?? now(),
        ]);

        FetchPublishedArticle::dispatch($url);
    }
}
