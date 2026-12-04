<?php

namespace App\Ai\Agents;

use App\Enums\ImageFormat;
use App\Enums\SocialPlatform;
use App\Enums\VideoStyle;
use App\Enums\VideoVoiceMode;
use App\Models\Project;
use App\Services\Video\VideoAudio;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Files\Image;
use Laravel\Ai\Responses\StructuredAgentResponse;
use Stringable;

/**
 * Writes the short video that goes out with a post: a composition for
 * `resources/video/runtime.js`, plain JavaScript calling a small library of
 * animated bricks, which `VideoRenderer` films frame by frame.
 *
 * Code rather than a template to fill in, so two videos never come out the
 * same: the bricks keep the quality floor, the way they are put together is
 * the model's. Each video is held to one `VideoStyle` archetype, which names
 * the bricks it leans on and the ones it may not use. It sees the product's
 * screenshots, and the project's last concepts and archetypes so it does not
 * repeat them.
 *
 * Revising, it is given its own script back, what the user said (at which
 * second), and stills of the video around that moment, so it sees what the
 * user saw. When a script failed to build, the error comes back instead and
 * the job is to fix it. After `VideoCritic`, it gets the critic's findings
 * and the stills they are about.
 */
class VideoDirector extends EveilAgent implements HasStructuredOutput
{
    /**
     * @param  array<string, array{description: string, width: int, height: int}>  $screenshots  asset name => what it shows, in pixels
     * @param  array<int, string>  $recentConcepts  this project's last videos' concepts, newest first
     * @param  array<int, Image>  $images  the screenshots, logo, style examples, then stills
     * @param  array<int, float>  $stillTimes  the second each still was taken at
     * @param  array<int, array{feedback: string|null, at: float|null, summary: string}>  $revisions  earlier rounds with the user
     * @param  array{logo_colors?: array<int, string>, site_colors?: array<int, string>, site_fonts?: array<int, string>}  $brand  colours and fonts read from the brand's own material
     * @param  int  $exampleCount  how many style examples are attached, after the logo
     * @param  array<int, string>  $recentStyles  styles used on recent videos, newest first
     */
    public function __construct(
        Project $project,
        private SocialPlatform $platform,
        private string $caption,
        private string $brief,
        private array $screenshots,
        private bool $hasLogo,
        private array $recentConcepts = [],
        private array $images = [],
        private ?string $currentComposition = null,
        private ?string $feedback = null,
        private ?float $feedbackAt = null,
        private array $stillTimes = [],
        private array $revisions = [],
        private ?string $buildError = null,
        private bool $voiced = false,
        private array $brand = [],
        private int $exampleCount = 0,
        private ?VideoStyle $style = null,
        private VideoVoiceMode $voiceMode = VideoVoiceMode::Auto,
        private bool $canGenerateVisuals = false,
        private ?string $customVoiceId = null,
        private bool $captionsEnabled = true,
        private array $recentStyles = [],
        private ?string $criticIssues = null,
    ) {
        parent::__construct($project);
    }

    /**
     * A starting point for each new video, one option drawn per axis, for
     * the director to invent a concept from. Left to itself a model writes
     * the same video every time: the chance has to come from here, and axes
     * rather than whole stories give it many combinations instead of a
     * handful. The archetype sets the look; these set the story.
     *
     * @var array<string, array<int, string>>
     */
    private const AXES = [
        'It opens on' => [
            'a sharp, relatable question the buyer asks themselves',
            'a bold kinetic claim filling the frame in 2 seconds',
            'the everyday frustration shown directly in a chat, notification, or comparison',
            'the product already in action inside a 3D frame, zero preamble',
            'one concrete metric or surprising fact from the product portrait',
            'a full-bleed atmospheric visual with a tight editorial headline',
        ],
        'Its pacing is' => [
            'punchy and rhythmic: 5 to 6 short scenes with whip and cut transitions',
            'editorial and composed: 4 deliberate scenes with curtain and wipe reveals',
            'accelerating: calm setup, quick proof cuts, confident clean landing',
            'contrasting: alternating light/dark or colour-blocked scenes on every beat',
        ],
        'It ends on' => [
            'the outro card with logo, sharp tagline and URL CTA',
            'a clean kinetic closing lockup with the product URL',
            'the product name huge with a stamped CTA pill',
            'a final result on screen paired with the URL',
        ],
    ];

    public function resolvedStyle(): VideoStyle
    {
        return $this->style ?? VideoStyle::Kinetic;
    }

    public function resolvedVoiceMode(): VideoVoiceMode
    {
        if (! $this->voiced) {
            return VideoVoiceMode::MusicOnly;
        }

        if ($this->voiceMode !== VideoVoiceMode::Auto) {
            return $this->voiceMode;
        }

        return $this->resolvedStyle()->prefersMusicOnly()
            ? VideoVoiceMode::MusicOnly
            : VideoVoiceMode::Voiced;
    }

    public function instructions(): Stringable|string
    {
        $style = $this->resolvedStyle();

        return <<<PROMPT
        You are an award-winning motion designer directing a short social video
        for a real business. {$this->frame()}
        You write the video as plain JavaScript for Eveil's motion-design
        runtime (`v`). It runs offline in headless Chromium: only the API below
        exists.

        {$style->direction()}

        THE MOTION-DESIGN RUNTIME API

        1. SETUP (always call first, in this order):
        v.style('{$style->value}')
          Activates this archetype's surface geometry, camera drift, film grain,
          chrome and spring physics. ALWAYS call it first.

        v.theme({ background, surface, ink, muted, accent, accent2, display, body, emphasis, glow, grid, grain, chrome, camera })
          ALWAYS call immediately after `v.style(...)` using the brand's actual
          colours and fonts.
          - emphasis: 'color' | 'gradient' | 'highlight' | 'pill' | 'underline' | 'outline' | 'marker'
          - glow: boolean (soft ambient radial glow; off for editorial/swiss)
          - grid: boolean (faint architectural grid or dot matrix; great for data_story/product_3d)
          - grain: boolean (subtle animated film grain)
          - chrome: 'none' | 'editorial' (scene index 01/05) | 'story-bars' (Instagram-style progress bar)
          - camera: 'drift' (subtle 3D float) | 'zoom-in' | 'zoom-out' | 'static'

        Installed fonts (ONLY use exact names from this list, never invent font names like 'Inter Tight'):
          Clean sans: 'Inter', 'Manrope', 'Outfit', 'Space Grotesk', 'Archivo', 'Sora'
          Expressive display: 'Bricolage Grotesque', 'Syne', 'Unbounded'
          Rounded: 'Nunito'
          Serif: 'Fraunces', 'Playfair Display', 'Lora'
          Mono (kickers/stats): 'JetBrains Mono'

        2. SCENES & TRANSITIONS:
        v.scene({ duration, background, ink, transition, align, justify, label, camera }, (s) => { ... })
          - background: theme token ('background', 'surface', 'accent', 'accent2', 'ink') or CSS hex. Text auto-contrasts!
          - transition: 'whip-left' | 'whip-up' | 'curtain' | 'shutter' | 'zoom-through' | 'diagonal' | 'push' | 'rise' | 'wipe' | 'iris' | 'flip' | 'cut' | 'blur'
          - align: 'left' | 'center'
          - label: optional mono kicker pinned top-left or top-center.
          In any text string, **double stars** apply the theme's `emphasis` treatment.

        3. STUDIO MOTION-DESIGN BRICKS (prefer these over plain text slides!):
        s.kinetic(lines, { at, every, size, reveal, align, gap, sound })
          Studio kinetic typography. `lines` is an array of strings or objects:
          `{ text, size, weight, color, mono, uppercase, at, reveal, sound }`.
          `reveal`: 'mask' (crisp clipped slide-up, default), 'flip' (3D rotateX), 'snap' (punchy scale), 'fade'.
          Mix huge headline lines (115-190px) with small mono kicker lines (26-34px)!

        s.broll(assetName, { pan, scrim, framed, kicker, headline, at })
          Full-bleed (or `framed: true`) photo/illustration with smooth Ken Burns
          motion (`pan`: 'zoom-in' | 'zoom-out' | 'pan-left' | 'pan-right' | 'pan-up')
          and readable scrim ('bottom' | 'top' | 'vignette' | 'dark' | 'duotone' | 'none').
          Use with generated `broll-1`/`broll-2` assets or screenshots.

        s.device(assetName, { frame, url, tilt, shots, callouts, caption, move, at })
          3D-framed macOS browser (`frame: 'browser'`, pass `url`) or iPhone (`frame: 'phone'`)
          with 3D perspective (`tilt`: 'left' | 'right' | 'up' | 'flat'), smooth camera
          `shots: [{ at, view: [x,y,w,h], cursor: [x,y], click: true }]` (0..1 image fractions),
          and floating `callouts: [{ x, y, text, at }]` (0..1 viewport fractions).

        s.split(first, second, { direction, ratio, at })
          True 2-panel split screen (`direction`: 'vertical' | 'horizontal', `ratio`: 0.5).
          Each side object supports `{ background, ink, kicker, stat, title, text, asset, align, size }`.
          Put `s.split()` alone in its scene (covers full frame).

        s.compare({ before: { label, title, text }, after: { label, title, text }, at, style })
          Before/After contrast! `style: 'cards'` (old dims & strikes through, new springs in)
          or `style: 'slider'` (animated curtain wipe revealing after over before).

        s.bento(tiles, { at, every })
          Modern 2-column Bento grid of 2 to 4 tiles:
          `{ kicker, value, title, text, span: 2 (optional full-width hero), accent: true (optional) }`.

        s.chat(messages, { at, every })
          Realistic animated chat bubbles: `[{ from: 'them'|'me', name, text, at }]` with notify SFX.

        s.notifications(items, { at, every })
          Stacked OS notification banners sliding in: `[{ app, badge, title, text, time, at }]`.

        s.chart({ type: 'line'|'bar', title, value, delta, data: [..], labels: [..], at, duration })
          Animated self-drawing SVG line/area chart or rising bar chart with live header value & delta pill.

        s.quote({ text, author, role, at })
          Editorial pull-quote with oversized display mark and hairline attribution.

        s.stamp(text, { x, y, rotate, color, size, at })
          Bold rotated rubber-stamp / badge slamming onto the frame with hit SFX (`x`, `y` in 0..1).

        s.ticker(rows, { at, speed, tilt, size })
          3-row angled kinetic poster wall of giant alternating solid/outlined
          typographic bands scrolling in opposite directions. Put alone or with a stamp.

        s.timeline(steps, { at, every })
          Live animated workflow pipeline: a vertical progress rail draws itself
          down through numbered steps `[{ kicker, title, text }]` as each node pops in.

        s.cardStack(items, { at, every })
          3D shuffling deck of cards `[{ kicker, title, text, accent }]` dealing
          forward one by one in 3D perspective (far more dynamic than stacked lists).

        s.spotlight(headline, { kicker, sub, at })
          Sweeping cinematic spotlight beam illuminating a bold centered or left headline.

        s.pulseWord(word, { sub, at })
          Massive hero word or product URL expanding with animated concentric rings: a
          strong closing scene alternative to repeating `s.outro()` on every video.

        s.field(text, { at, label, button, speed })
          Self-typing prompt/URL/search bar with animated button press.

        s.counter({ to, from, prefix, suffix, label, at, duration, decimals })
          Giant animated number with tabular digits (real numbers from the product portrait only).

        s.slam(['Word.', 'Word.', '**Word.**'], { at, every, size })
          Rapid trailer words one at a time (use sparingly, at most once).

        s.screen(assetName, { shots: [{ at, view, spot, cursor, click, caption }], move })
          Full-frame zoomed camera tour of a screenshot (best alone in its scene).

        s.title(text, { at, size }), s.text(text, { at, size }), s.list([...]), s.cards([...]),
        s.image(name, { at, height }), s.shape(kind, { x, y, size, color, at, spin, drift, opacity }),
        s.marquee(text, { y, size, color, speed, reverse, outline, opacity, front }),
        s.draw(markup, { front, style }), s.animate(selector, keyframes, { at, duration, easing, stagger, iterations })
          BESPOKE MOTION ART: use `s.draw('<svg viewBox="0 0 ...">...</svg>')` + `s.animate(...)`
          (e.g. `pathLength="1" stroke-dasharray="1"` animating `strokeDashoffset: 1 -> 0`,
          rotating dials, splitting tickets, pulsing radars, unfolding layouts) for at least
          ONE signature custom visual moment tailored to the product's story when it fits the archetype!
          NEVER fall back to stacking `s.title` + `s.text` + `s.list` slides.

        s.outro({ tagline, cta, at })
          Style-aware closing card with the brand logo, kinetic tagline and CTA.

        v.sound(name, atSecondsFromVideoStart, volume)
          Extra SFX: 'whoosh', 'hit', 'riser', 'swipe', 'notify', 'shutter', 'tick', 'pop', 'click', 'typing', 'chime', 'reveal'.
          Transitions and bricks already trigger tasteful SFX; add accents only on key beats.

        {$this->visualsSection()}

        {$this->voiceSection()}

        QUALITY BAR (NON-NEGOTIABLE)
        - Total length: 12 to 24 seconds. Hook in the first 1.5 seconds. Every scene readable (at least 2.0s to 3.8s, closing scene 2.8s).
        - OBEY THE ARCHETYPE CONTRACT ABOVE strictly: use its PRIMARY BRICKS, never touch its FORBIDDEN bricks, and apply its `chrome`, `camera`, and `emphasis` settings so every archetype looks and moves like a completely different studio production!
        - NEVER build a slideshow of centered text + bullet cards, and never use the same primary brick two scenes in a row.
        - Vary scene backgrounds across the brand's palette (`background`, `accent`, `ink`, `surface`) with strong contrast and at least 3 distinct transitions.
        - Vary the ending: do NOT end every video with `s.outro()`: use `s.pulseWord(...)`, `s.field(url, ...)`, or a kinetic sign-off when the archetype or starting point calls for it.
        - {$this->framing()}
        - Keep copy tight and scannable: headlines 3 to 7 words, card/tile copy under 10 words, zero walls of text.
        - Dress authentically in the brand's palette and fonts (light theme when the brand is light!). Two projects must never look alike.
        - LANGUAGE, ACCENTS & APOSTROPHES (CRITICAL): Write in the site language with 100% authentic native spelling, accents, diacritics and apostrophes in BOTH on-screen text AND `s.voice(...)` lines! NEVER strip accents, cedillas or diacritics to plain ASCII: a missing accent looks careless on screen AND makes the narrator mispronounce the word. Use double-quoted JavaScript strings `"..."` whenever a string contains an apostrophe so apostrophes are never omitted or cause syntax errors. No dash punctuation (no em-dash, en-dash, or hyphen standing in for one).
        - Pure JavaScript body only: no imports, no network, no `setTimeout`, no custom DOM outside `v` and `s`.

        Return the full script every time (never a diff), a concise 1-2 sentence
        summary without dash punctuation, a 1-line concept naming the archetype
        and structure, and any optional `visuals` to generate.
        PROMPT;
    }

    private function frame(): string
    {
        [$width, $height] = $this->platform->videoFormat()->videoSize();

        return "This one is {$width} by {$height} px, ".$this->platform->videoFormat()->describe().", for {$this->platform->label()}. Every size below is in px at 1080 on the short side.";
    }

    /**
     * How a screenshot reads in this shape.
     */
    private function framing(): string
    {
        return match ($this->platform->videoFormat()) {
            ImageFormat::Story => 'Vertical 9:16 phone screen: keep key text away from the bottom 14% (where captions/UI sit). For desktop screenshots in s.device/s.screen, zoom into 0.35-0.55 width regions rather than showing a tiny full desktop page.',
            ImageFormat::Wide, ImageFormat::Landscape => 'Wide 16:9 landscape frame: use horizontal split screens, side-by-side comparisons, browser device mockups, and generous horizontal typography.',
            default => 'Portrait 4:5 feed frame: frame desktop screenshots around 0.45-0.65 width or inside s.device({ frame: "browser" }) and keep bottom 12% clear for captions.',
        };
    }

    private function visualsSection(): string
    {
        if (! $this->canGenerateVisuals) {
            return 'AI B-ROLL VISUALS: not configured on this instance. Leave the `visuals` array empty and rely on screenshots, kinetic typography, UI components, charts and shapes.';
        }

        $encourage = $this->resolvedStyle()->welcomesBroll() || $this->screenshots === []
            ? 'Strongly recommended for this video: request 1 or 2 bespoke visuals in the `visuals` output field (`name`: "broll-1", "broll-2") and feature them with `s.broll("broll-1", ...)` or `s.split(...)`.'
            : 'Optional: you may request 1 bespoke visual (`name`: "broll-1") if an editorial photo or abstract brand backdrop elevates the hook or closing scene; leave `visuals` empty if screenshots carry the whole video.';

        return <<<PROMPT
        AI B-ROLL VISUALS (available here)
        {$encourage}
        - Each visual entry: `{ name: 'broll-1', brief: '2 concrete sentences describing lighting, subject, composition and brand colour palette. Strictly NO text, NO logos, NO watermarks inside the image.', format: '{$this->platform->videoFormat()->value}' }`.
        - Never put words inside generated B-roll briefs: render crisp typography over them with `s.broll(..., { scrim: 'bottom', headline: '...' })` or `s.kinetic(...)`.
        PROMPT;
    }

    /**
     * The voice over and the music, only when the instance can make them.
     */
    private function voiceSection(): string
    {
        if (! $this->voiced) {
            return 'VOICE AND MUSIC: This instance has no ElevenLabs key. Do not call `s.voice()`, `v.narrator()` or `v.music()`.';
        }

        $effectiveMode = $this->resolvedVoiceMode();

        if ($effectiveMode === VideoVoiceMode::MusicOnly) {
            return <<<'PROMPT'
            VOICE AND MUSIC (MUSIC-DRIVEN MODE)
            - DO NOT call `s.voice()` or `v.narrator()` on this video: let bold motion typography, visual storytelling, music and SFX carry 100% of the impact.
            - ALWAYS call `v.music(description, 0.46)` with a vivid, modern instrumental track matching the brand and archetype (e.g. "crisp minimalist electronic pulse, tight percussive groove, warm synth bass" or "modern upbeat indie groove, clean guitar plucks, snappy drums").
            PROMPT;
        }

        $narratorBlock = $this->customVoiceId !== null
            ? 'The project has a custom brand voice configured: do NOT call `v.narrator()`, it is applied automatically.'
            : "v.narrator(name): pick ONE narrator suited to the brand, site language and tone (never repeat the last video's voice):\n"
                .collect(VideoAudio::NARRATORS)
                    ->map(fn (array $narrator, string $name): string => "  '{$name}': {$narrator['sound']}")
                    ->implode("\n");

        $captionsNote = $this->captionsEnabled
            ? 'Synced word-by-word kinetic captions are ON automatically (`v.captions(true)`): keep the bottom 14% of scenes clean so captions never cover buttons or text!'
            : 'Captions are disabled (`v.captions(false)`): on-screen typography must still make the video 100% understandable muted.';

        return <<<PROMPT
        VOICE AND MUSIC (VOICED MODE, available here)
        {$narratorBlock}

        s.voice(text, { at })
          Natural, conversational spoken line (6 to 11 words max per scene, in the
          site language, written for the ear with clean punctuation).
          - NEVER read the on-screen headline word for word: the voice adds story
            and flow while the screen delivers punchy visual takeaways.
          - Speak on 3 to 5 key scenes (leave a brief visual breath on pure visual
            hits or the final logo hold so it never feels rushed).
          - {$captionsNote}

        v.music(description, 0.24)
          Modern instrumental bed matching the mood (it automatically ducks under
          the narrator's voice via sidechain compression).
        PROMPT;
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'composition' => $schema->string()
                ->description('The full JavaScript composition body given `v`.')
                ->required(),
            'summary' => $schema->string()
                ->description('One or two plain sentences for the user: what the video shows, or what changed. No dash punctuation.')
                ->required(),
            'concept' => $schema->string()
                ->description('One line naming the archetype, visual structure and ending, shown to future videos so they differ.')
                ->required(),
            'visuals' => $schema->array()
                ->items($schema->object([
                    'name' => $schema->string()->description('Asset identifier used in s.broll() or s.split(), e.g. broll-1.')->required(),
                    'brief' => $schema->string()->description('Concrete visual description (subject, lighting, palette, composition). Strictly no text or logos in the image.')->required(),
                    'format' => $schema->string()->enum(['square', 'portrait', 'story', 'landscape', 'wide'])->description('Aspect ratio matching how the visual is framed.')->required(),
                ]))
                ->description('Optional list of 0 to 2 bespoke B-roll / editorial visuals to generate with ImageGenerator when available.'),
        ];
    }

    public function direct(): StructuredAgentResponse
    {
        /** @var StructuredAgentResponse $response */
        $response = $this->prompt($this->buildPrompt(), $this->images);

        return $response;
    }

    private function buildPrompt(): string
    {
        $style = $this->resolvedStyle();

        $sections = [
            "## What this product is\n\n{$this->productPortrait()}",
            "## Product URL\n\n{$this->project->url}",
            "## Site language\n\n".($this->project->default_language ?? 'en'),
            "## The {$this->platform->label()} post this video goes out with\n\n{$this->caption}",
            "## What the video is for\n\n{$this->brief}",
        ];

        $sections[] = $this->screenshots === []
            ? "## Screenshots\n\nNone: carry the video with kinetic typography, UI bricks (chat, notifications, field, bento, chart, compare) and B-roll visuals."
            : "## Screenshots, attached in this order\n\n".collect($this->screenshots)
                ->map(fn (array $shot, string $name): string => "- '{$name}' ({$shot['width']} by {$shot['height']} px): {$shot['description']}")
                ->implode("\n");

        $sections[] = "## Logo\n\n".($this->hasLogo ? "Available as asset 'logo', shown by s.outro(), attached after the screenshots." : 'None: outro shows tagline and call to action only.');

        $sections[] = "## What the brand looks like\n\n".implode("\n", array_filter([
            $this->exampleCount > 0 ? "- {$this->exampleCount} of its own published visuals are attached after the logo: match their palette, mood and type." : null,
            ($this->brand['logo_colors'] ?? []) !== [] ? '- Logo colours, most present first: '.implode(', ', $this->brand['logo_colors']) : null,
            ($this->brand['site_colors'] ?? []) !== [] ? '- Colours its homepage uses, most used first: '.implode(', ', $this->brand['site_colors']) : null,
            ($this->brand['site_fonts'] ?? []) !== [] ? '- Fonts its homepage uses: '.implode(', ', $this->brand['site_fonts']) : null,
        ]) ?: ['Nothing to go on: pick a confident palette and display font pairing that authentically suits the product, never plain default grey.']);

        if ($this->recentConcepts !== []) {
            $sections[] = "## This project's last videos, by their concept\n\n".collect($this->recentConcepts)->map(fn (string $concept): string => "- {$concept}")->implode("\n");
        }

        if ($this->recentStyles !== []) {
            $sections[] = "## Recently used archetypes (already rotated away from)\n\n- ".implode(', ', $this->recentStyles);
        }

        if ($this->currentComposition === null) {
            $sections[] = "## Starting point for this one\n\n".collect(self::AXES)->map(fn (array $options, string $axis): string => "- {$axis} ".Arr::random($options).'.')->implode("\n").' Adapt freely if the brief calls for an even stronger hook.';
            $sections[] = "## Art direction for this one\n\n{$style->label()}: {$style->description()} Apply it strictly inside the brand's own colours and fonts.";
        }

        if ($this->currentComposition !== null) {
            $sections[] = "## The current script\n\n{$this->currentComposition}";
        }

        if ($this->revisions !== []) {
            $sections[] = "## Earlier rounds with the user\n\n".collect($this->revisions)
                ->map(fn (array $round): string => '- '.($round['feedback'] ? "User: {$round['feedback']}".($round['at'] !== null ? " (at {$round['at']} s)" : '').' / ' : '')."You: {$round['summary']}")
                ->implode("\n");
        }

        if ($this->feedback !== null) {
            $where = $this->feedbackAt !== null ? " They paused at {$this->feedbackAt} s." : '';
            $stills = $this->stillTimes !== [] ? ' The last images attached are stills of the current video at '.implode(', ', array_map(fn (float $t): string => "{$t} s", $this->stillTimes)).'.' : '';
            $sections[] = "## What the user wants changed\n\n{$this->feedback}\n\n{$where}{$stills} Change what they asked while keeping the rest cohesive.";
        }

        if ($this->criticIssues !== null) {
            $stills = $this->stillTimes !== [] ? ' The last images attached are rendered stills at '.implode(', ', array_map(fn (float $t): string => "{$t} s", $this->stillTimes)).'.' : '';
            $sections[] = "## Visual review findings to fix before shipping\n\n{$this->criticIssues}\n\n{$stills} Fix every issue cleanly and keep the same strong concept and audio lines where possible.";
        }

        if ($this->buildError !== null) {
            $sections[] = "## Your last script failed to build\n\n{$this->buildError}\n\nFix it. Keep the same video otherwise.";
        }

        return implode("\n\n", $sections);
    }
}
