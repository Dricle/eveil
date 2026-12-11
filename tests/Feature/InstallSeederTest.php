<?php

use App\Enums\SuppressionLayer;
use App\Models\KnownHost;
use App\Models\LaunchVenue;
use App\Models\MailHost;
use App\Models\Suppression;
use App\Support\DisposableDomains;
use Database\Seeders\InstallSeeder;

it('seeds the known hosts, disposable domains and mail host refusers', function () {
    $this->seed(InstallSeeder::class);

    expect(KnownHost::query()->count())->toBeGreaterThan(0)
        ->and(MailHost::query()->where('host', 'google.com')->exists())->toBeTrue()
        ->and(Suppression::query()->where('layer', SuppressionLayer::Toxic)->count())->toBeGreaterThan(0)
        ->and(app(DisposableDomains::class)->includes('mailinator.com'))->toBeTrue();
});

it('is safe to run again, on every boot', function () {
    $this->seed(InstallSeeder::class);
    $before = KnownHost::query()->count();

    $this->seed(InstallSeeder::class);

    expect(KnownHost::query()->count())->toBe($before);
});

it('syncs the launch venue catalog from its data file, without duplicating it', function () {
    $catalogCount = count(require database_path('data/launch-venues.php'));
    LaunchVenue::query()->whereNull('project_id')->where('key', 'launchsaga.com')->forceDelete();
    LaunchVenue::query()->whereNull('project_id')->where('key', 'producthunt.com')->update(['name' => 'Stale']);

    $this->seed(InstallSeeder::class);
    $this->seed(InstallSeeder::class);

    expect(LaunchVenue::query()->whereNull('project_id')->count())->toBe($catalogCount)
        ->and(LaunchVenue::query()->whereNull('project_id')->where('key', 'launchsaga.com')->exists())->toBeTrue()
        ->and(LaunchVenue::query()->whereNull('project_id')->where('key', 'producthunt.com')->value('name'))->toBe('Product Hunt');
});
