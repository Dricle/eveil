<?php

namespace App\Enums;

/**
 * Distinct motion-design archetypes for social videos. Each style drives both
 * `VideoDirector`'s visual language and `resources/video/runtime.js`'s layout,
 * surface geometry, camera drift, film grain, typography and transition physics,
 * so consecutive videos genuinely look like different productions rather than
 * variations of the same slide deck.
 */
enum VideoStyle: string
{
    case Kinetic = 'kinetic';
    case Product3D = 'product_3d';
    case Editorial = 'editorial';
    case SplitStory = 'split_story';
    case SwissPoster = 'swiss_poster';
    case SocialNative = 'social_native';
    case DataStory = 'data_story';

    public function label(): string
    {
        return match ($this) {
            self::Kinetic => 'Kinetic typography',
            self::Product3D => '3D product showcase',
            self::Editorial => 'Editorial film',
            self::SplitStory => 'Split-screen & before/after',
            self::SwissPoster => 'Swiss motion poster',
            self::SocialNative => 'Native chat & story',
            self::DataStory => 'Data & metrics story',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Kinetic => 'High-energy full-bleed color blocking, oversized masked typography, beat-synced whip cuts and zero cards.',
            self::Product3D => '3D-tilted browser and phone mockups, live cursor interactions, continuous subtle camera drift and crisp UI highlights.',
            self::Editorial => 'Magazine grid with hairline rules, expressive serif headlines, full-bleed Ken Burns visuals, pull-quotes and film grain.',
            self::SplitStory => 'True vertical or horizontal split screens, before/after reveal sliders, bento comparisons and shutter transitions.',
            self::SwissPoster => 'Strict typographic grid, flush-left grotesque headlines, bold geometric blocks, stamps and hard cuts without gradients.',
            self::SocialNative => 'Native mobile feel with animated chat threads, stacked OS notifications, frosted overlays and prominent karaoke captions.',
            self::DataStory => 'Animated SVG line and bar charts, big comparison counters, metric bars and clean analytical typography.',
        };
    }

    /**
     * Whether this archetype is strongest as a music-and-SFX driven piece when
     * the user leaves voice mode on Auto. Narrative styles speak; pure graphic
     * / poster styles stay punchy and silent-friendly without forced narration.
     */
    public function prefersMusicOnly(): bool
    {
        return match ($this) {
            self::Kinetic, self::SwissPoster => true,
            default => false,
        };
    }

    /**
     * Whether this archetype benefits strongly from an AI-generated editorial
     * photo or artwork (`s.broll()`) when the instance has an image provider.
     */
    public function welcomesBroll(): bool
    {
        return match ($this) {
            self::Editorial, self::SplitStory, self::SocialNative, self::Kinetic => true,
            default => false,
        };
    }

    /**
     * Concrete visual, motion and structural contract fed into `VideoDirector`
     * with explicit allowed/forbidden bricks so different archetypes never
     * converge on the same notifications -> compare -> split -> outro formula.
     */
    public function direction(): string
    {
        return match ($this) {
            self::Kinetic => <<<'TEXT'
                ARCHETYPE: KINETIC TYPOGRAPHY REEL (`v.style('kinetic')`)
                - High-energy Apple "Don't Blink" / Linear launch reel pacing: 5 to 7 crisp scenes (1.6s to 3.0s each).
                - PRIMARY BRICKS: `s.kinetic(...)` (mask/flip/snap), `s.ticker(...)` (3-row angled poster wall), `s.spotlight(...)`, `s.pulseWord(...)`, `s.slam(...)` (max once), `s.stamp(...)`, `s.counter(...)`.
                - FORBIDDEN in this archetype: `s.notifications`, `s.chat`, `s.list`, `s.cards`, `s.compare`, `s.bento`, `s.quote`. Zero UI cards or notification stacks!
                - THEME SETTINGS: `chrome: 'none'`, `camera: 'zoom-in'`, `emphasis: 'color'` or `'outline'` or `'pill'`.
                - Alternate bold full-frame backgrounds on EVERY scene (`background`, `accent`, `ink`, `accent2`) with rapid transitions (`cut`, `whip-left`, `whip-up`, `zoom-through`, `curtain`).
                - End on `s.pulseWord(productName, { sub: url })` or a bold kinetic lockup rather than a generic outro card. Display font: Syne, Archivo, Bricolage Grotesque, or Unbounded.
                TEXT,
            self::Product3D => <<<'TEXT'
                ARCHETYPE: 3D PRODUCT SHOWCASE (`v.style('product_3d')`)
                - Sleek Stripe / Vercel / Arc product film with continuous 3D camera motion (`camera: 'drift'`), `grain: true`, `chrome: 'none'`, `emphasis: 'gradient'` or `'color'`.
                - PRIMARY BRICKS: `s.spotlight(...)` (hook), `s.device(asset, { frame: 'browser'|'phone', url, tilt, shots, callouts })`, `s.field(...)` (live prompt/URL typing), `s.timeline(...)` (live product workflow), `s.cardStack(...)` (3D dealing deck), and `s.outro(...)`.
                - FORBIDDEN in this archetype: `s.notifications`, `s.chat`, `s.quote`, `s.ticker`, `s.slam`.
                - Use smooth `zoom-through`, `rise`, `push`, and `blur` transitions. Pair `s.device()` with 1 or 2 crisp floating `callouts` pointing to real UI elements visible in the screenshot. Display font: Manrope, Outfit, Sora, or Space Grotesk.
                TEXT,
            self::Editorial => <<<'TEXT'
                ARCHETYPE: EDITORIAL / MAGAZINE FILM (`v.style('editorial')`)
                - Refined Kinfolk / NYT documentary brand film: 4 to 5 unhurried scenes with generous negative space, `chrome: 'editorial'`, `camera: 'zoom-in'`, `grain: true`, `emphasis: 'marker'` or `'italic/underline'`, and serif display typography (`Fraunces`, `Playfair Display`, or `Lora`).
                - PRIMARY BRICKS: `s.broll(...)` (full-bleed Ken Burns photo/artwork with scrim), `s.quote(...)`, flush-left `s.kinetic(..., { align: 'left', reveal: 'mask' })`, `s.split(...)` (photo + calm serif text), and one bespoke minimalist line-art SVG illustration (`s.draw` + `s.animate` with `strokeDashoffset`).
                - FORBIDDEN in this archetype: `s.notifications`, `s.chat`, `s.bento`, `s.slam`, `s.compare({ style: 'cards' })`, `s.cards`, `s.list`. Never put mobile notification banners in an editorial film!
                - Transitions: `curtain`, `wipe`, `iris`, `shutter`. Alternate warm light paper fields with deep ink scenes.
                TEXT,
            self::SplitStory => <<<'TEXT'
                ARCHETYPE: SPLIT-SCREEN & BEFORE/AFTER (`v.style('split_story')`)
                - High-converting visual contrast story: 4 to 5 sharp scenes, `chrome: 'none'`, `camera: 'static'`, `emphasis: 'highlight'` or `'pill'`.
                - PRIMARY BRICKS: `s.split(...)`, `s.compare({ before, after, style: 'slider' })` (animated wiping reveal curtain!), `s.cardStack(...)` (3D deck), `s.bento(...)`, and `s.pulseWord(...)` or `s.field(...)` closing.
                - FORBIDDEN in this archetype: `s.notifications`, `s.chat`, `s.quote`, `s.list`.
                - Transitions: `shutter`, `diagonal`, `push`, `whip-left`. Keep copy ultra-concise (3 to 6 words per half). Display font: Space Grotesk, Outfit, Archivo, or Bricolage Grotesque.
                TEXT,
            self::SwissPoster => <<<'TEXT'
                ARCHETYPE: SWISS / BRUTALIST MOTION POSTER (`v.style('swiss_poster')`)
                - Contemporary European design studio poster in motion: strict flush-left layout, ZERO gradients, ZERO blur, sharp 0px edges, `chrome: 'editorial'`, `camera: 'static'`, `grain: false`, `emphasis: 'highlight'` or `'outline'`.
                - PRIMARY BRICKS: `s.kinetic(..., { align: 'left', reveal: 'mask' })`, `s.stamp(...)`, `s.ticker(...)`, `s.split(...)` with bold flat colour blocks, `s.timeline(...)`, and bold geometric SVG poster art (`s.draw` + `s.animate`).
                - FORBIDDEN in this archetype: `s.notifications`, `s.chat`, `s.cards`, `s.list`, `s.quote`, `s.compare`.
                - Transitions: `cut`, `push`, `shutter`, `curtain`. Alternate stark flat colour fields (`background`, `accent`, `ink`). Display font: Archivo, Space Grotesk, or Syne.
                TEXT,
            self::SocialNative => <<<'TEXT'
                ARCHETYPE: NATIVE CHAT & STORY (`v.style('social_native')`)
                - Organic mobile-feed storytelling (Instagram Reels / LinkedIn / Bluesky): `chrome: 'story-bars'`, `camera: 'drift'`, `emphasis: 'pill'` or `'color'`, snappy human rhythm.
                - PRIMARY BRICKS: `s.chat(...)` (animated realistic message thread), `s.notifications(...)` (OS notification banners — this is the ONLY archetype that regularly uses notifications!), `s.device(..., { frame: 'phone' })`, `s.broll(...)` with kinetic overlay, and `s.field(...)` or `s.outro(...)`.
                - FORBIDDEN in this archetype: `s.chart`, `s.bento`, `s.ticker`, `s.timeline`, `s.quote`.
                - Transitions: `rise`, `whip-up`, `cut`, `push`. Display font: Outfit, Manrope, Bricolage Grotesque, or Nunito.
                TEXT,
            self::DataStory => <<<'TEXT'
                ARCHETYPE: DATA & METRICS STORY (`v.style('data_story')`)
                - Spotify Wrapped / Vox / Financial Times analytical storytelling: `grid: true`, `chrome: 'editorial'`, `camera: 'zoom-in'`, `emphasis: 'color'` or `'highlight'`, crisp tabular numbers.
                - PRIMARY BRICKS: `s.chart({ type: 'line'|'bar', ... })`, `s.counter(...)`, `s.bento(...)` metric tiles, `s.timeline(...)`, and `s.spotlight(...)` or `s.pulseWord(...)` closing.
                - FORBIDDEN in this archetype: `s.notifications`, `s.chat`, `s.quote`, `s.slam`, `s.ticker`.
                - Only show real numbers from the product portrait or realistic illustrative workflow comparisons explicitly framed as examples (never fabricated customer claims).
                - Transitions: `wipe`, `curtain`, `push`, `shutter`. Display font: Space Grotesk, Sora, Archivo, or Manrope.
                TEXT,
        };
    }

    /**
     * Picks the best next style for a project while avoiding styles used in
     * recent videos, and weighting choices toward what assets actually exist
     * (e.g. Product3D when real screenshots exist).
     *
     * @param  array<int, self>  $allowed  empty means every style is allowed
     * @param  array<int, string>  $recentStyles  newest first
     */
    public static function pickNext(array $allowed = [], array $recentStyles = [], bool $hasScreenshots = false): self
    {
        $pool = $allowed === [] ? self::cases() : array_values(array_unique($allowed, SORT_REGULAR));

        // Prefer styles that haven't been used in the last N videos.
        $recentWindow = array_slice($recentStyles, 0, max(1, count($pool) - 1));
        $fresh = array_values(array_filter(
            $pool,
            fn (self $style): bool => ! in_array($style->value, $recentWindow, true),
        ));

        $candidates = $fresh !== [] ? $fresh : $pool;

        // Without screenshots, avoid picking Product3D if other fresh candidates exist.
        if (! $hasScreenshots && count($candidates) > 1) {
            $withoutProduct = array_values(array_filter(
                $candidates,
                fn (self $style): bool => $style !== self::Product3D,
            ));

            if ($withoutProduct !== []) {
                $candidates = $withoutProduct;
            }
        }

        return $candidates[array_rand($candidates)];
    }

    /**
     * Frontend-friendly option list for VideoEditor and project settings.
     *
     * @return array<int, array{value: string, label: string, description: string, prefers_music_only: bool}>
     */
    public static function options(): array
    {
        return array_map(fn (self $style): array => [
            'value' => $style->value,
            'label' => $style->label(),
            'description' => $style->description(),
            'prefers_music_only' => $style->prefersMusicOnly(),
        ], self::cases());
    }
}
