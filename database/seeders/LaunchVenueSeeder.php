<?php

namespace Database\Seeders;

use App\Models\LaunchVenue;
use Illuminate\Database\Seeder;

/**
 * Syncs the launch venue catalog from `database/data/launch-venues.php`, so a
 * new or edited venue reaches every install on its next boot. An upsert on
 * (project_id, key): running it again is a no-op.
 */
class LaunchVenueSeeder extends Seeder
{
    public function run(): void
    {
        /** @var list<array{key: string, name: string, url: string, kind: string, tags?: list<string>, is_paid?: bool, price_note?: string, cooldown_days?: int, rules?: string}> $catalog */
        $catalog = require database_path('data/launch-venues.php');
        $now = now();

        $rows = array_map(fn (array $venue, int $position): array => [
            'project_id' => null,
            'key' => $venue['key'],
            'origin' => 'catalog',
            'name' => $venue['name'],
            'url' => $venue['url'],
            'kind' => $venue['kind'],
            'tags' => json_encode($venue['tags'] ?? []),
            'is_paid' => $venue['is_paid'] ?? false,
            'price_note' => $venue['price_note'] ?? null,
            'rules' => $venue['rules'] ?? null,
            'cooldown_days' => $venue['cooldown_days'] ?? null,
            'position' => $position,
            'created_at' => $now,
            'updated_at' => $now,
        ], $catalog, array_keys($catalog));

        foreach (array_chunk($rows, 500) as $chunk) {
            LaunchVenue::query()->upsert(
                $chunk,
                uniqueBy: ['project_id', 'key'],
                update: ['name', 'url', 'kind', 'tags', 'is_paid', 'price_note', 'rules', 'cooldown_days', 'position', 'updated_at'],
            );
        }
    }
}
