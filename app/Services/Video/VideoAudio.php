<?php

namespace App\Services\Video;

use App\Ai\ProviderCredentials;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Laravel\Ai\Enums\Lab;

/**
 * The voice and the music of a video, from ElevenLabs, when the instance has
 * a key for it (App Settings, or `ELEVENLABS_API_KEY`). Without one, the
 * videos stay with their type and bundled sounds: a voice over is a bonus,
 * never a requirement.
 *
 * Uses ElevenLabs' `/with-timestamps` endpoint directly so every spoken line:
 * - receives an explicit `language_code` (avoiding English-accented French or
 *   other non-English reads),
 * - carries tuned per-narrator `voice_settings` (stability, style, speed),
 * - passes `previous_text` and `next_text` across consecutive scenes so the
 *   narrator's prosody flows naturally instead of sounding stitched together,
 * - returns word-level timestamps used to render frame-accurate kinetic
 *   captions in `resources/video/runtime.js`.
 */
class VideoAudio
{
    /**
     * Multilingual, so a voice line reads in whatever language the site is in.
     */
    private const VOICE_MODEL = 'eleven_multilingual_v2';

    /**
     * The narrators a video can pick from, ElevenLabs' own premade voices,
     * there on every account. Each video picks its own, to fit the brand and
     * not to sound like the last one. A project can pin a voice ID of its own
     * in `video_preferences.voice_id` instead.
     *
     * @var array<string, array{id: string, sound: string, stability: float, similarity_boost: float, style: float, speed: float}>
     */
    public const NARRATORS = [
        'Sarah' => ['id' => 'EXAVITQu4vr4xnSDxMaL', 'sound' => 'female, warm, natural and confident (great in French, English, Spanish)', 'stability' => 0.45, 'similarity_boost' => 0.78, 'style' => 0.30, 'speed' => 1.04],
        'Charlotte' => ['id' => 'XB0fDUnXU5powFXDhCwa', 'sound' => 'female, poised, editorial European tone (great in French, English, German)', 'stability' => 0.48, 'similarity_boost' => 0.78, 'style' => 0.28, 'speed' => 1.02],
        'Aria' => ['id' => '9BWtsMINqrJLrRacOk9x', 'sound' => 'female, modern, expressive and dynamic storyteller', 'stability' => 0.40, 'similarity_boost' => 0.78, 'style' => 0.42, 'speed' => 1.06],
        'Matilda' => ['id' => 'XrExE9yKIg1WjnnlVkGX', 'sound' => 'female, upbeat, clear and professional', 'stability' => 0.44, 'similarity_boost' => 0.78, 'style' => 0.35, 'speed' => 1.05],
        'Jessica' => ['id' => 'cgSgspJ2msm6clMCkdW9', 'sound' => 'female, young, bright and social-native', 'stability' => 0.40, 'similarity_boost' => 0.76, 'style' => 0.40, 'speed' => 1.07],
        'Alice' => ['id' => 'Xb7hH8MSUJpSbSDYk0k2', 'sound' => 'female, crisp, articulate British editorial', 'stability' => 0.48, 'similarity_boost' => 0.78, 'style' => 0.25, 'speed' => 1.03],
        'Lily' => ['id' => 'pFZP5JQG7iQjIQuC4Bku', 'sound' => 'female, velvety, calm documentary narrative', 'stability' => 0.50, 'similarity_boost' => 0.78, 'style' => 0.22, 'speed' => 1.00],
        'Eric' => ['id' => 'cjVigY5qzO86Huf0OWal', 'sound' => 'male, smooth, friendly and trustworthy (great in French and English)', 'stability' => 0.46, 'similarity_boost' => 0.78, 'style' => 0.30, 'speed' => 1.04],
        'Brian' => ['id' => 'nPczCjzI2devNBz1zQrb', 'sound' => 'male, deep, resonant and authoritative', 'stability' => 0.50, 'similarity_boost' => 0.80, 'style' => 0.26, 'speed' => 1.01],
        'Liam' => ['id' => 'TX3LPaxmHKxFdv7VOQHJ', 'sound' => 'male, young, punchy and energetic (great for Reels and product launches)', 'stability' => 0.40, 'similarity_boost' => 0.78, 'style' => 0.40, 'speed' => 1.07],
        'Daniel' => ['id' => 'onwK4e9ZLuTAKqWW03F9', 'sound' => 'male, steady broadcast presenter', 'stability' => 0.52, 'similarity_boost' => 0.80, 'style' => 0.22, 'speed' => 1.02],
        'George' => ['id' => 'JBFqnCBsd6RMkjVDRZzb', 'sound' => 'male, warm editorial storyteller', 'stability' => 0.48, 'similarity_boost' => 0.78, 'style' => 0.28, 'speed' => 1.01],
        'River' => ['id' => 'SAz9YHcvj6GT2YYXdXww', 'sound' => 'neutral, calm and contemporary', 'stability' => 0.48, 'similarity_boost' => 0.76, 'style' => 0.25, 'speed' => 1.02],
    ];

    /**
     * ISO 639-1 language codes accepted by ElevenLabs multilingual_v2.
     *
     * @var array<int, string>
     */
    private const SUPPORTED_LANGUAGES = [
        'ar', 'bg', 'cs', 'da', 'de', 'el', 'en', 'es', 'fi', 'fil', 'fr', 'hi',
        'hr', 'id', 'it', 'ja', 'ko', 'ms', 'nl', 'pl', 'pt', 'ro', 'ru', 'sk',
        'sv', 'ta', 'tr', 'uk', 'zh',
    ];

    private const TRIES = 3;

    public function __construct(private ProviderCredentials $credentials) {}

    public function available(): bool
    {
        return $this->credentials->isConfigured(Lab::ElevenLabs->value);
    }

    /**
     * Generates one spoken line with word-level alignment timestamps and exact
     * duration. `$narrator` may be either a catalog name from `NARRATORS` or a
     * raw custom ElevenLabs voice ID configured on the project.
     *
     * @return array{bytes: string, seconds: float, words: array<int, array{word: string, start: float, end: float}>}
     */
    public function speakWithTimestamps(
        string $text,
        string $narrator,
        ?string $language = null,
        ?string $previousText = null,
        ?string $nextText = null,
    ): array {
        $this->credentials->apply();

        $profile = self::NARRATORS[$narrator] ?? null;
        $voiceId = $profile['id'] ?? (preg_match('/^[A-Za-z0-9_-]{12,}$/', $narrator) === 1
            ? $narrator
            : self::NARRATORS[array_rand(self::NARRATORS)]['id']);

        $payload = [
            'text' => $text,
            'model_id' => self::VOICE_MODEL,
            'voice_settings' => [
                'stability' => $profile['stability'] ?? 0.46,
                'similarity_boost' => $profile['similarity_boost'] ?? 0.78,
                'style' => $profile['style'] ?? 0.30,
                'use_speaker_boost' => true,
                'speed' => $profile['speed'] ?? 1.04,
            ],
        ];

        $lang = $this->normalizeLanguage($language);
        if ($lang !== null) {
            $payload['language_code'] = $lang;
        }
        if ($previousText !== null && trim($previousText) !== '') {
            $payload['previous_text'] = trim($previousText);
        }
        if ($nextText !== null && trim($nextText) !== '') {
            $payload['next_text'] = trim($nextText);
        }

        // Straight to ElevenLabs rather than through `laravel/ai`, which
        // returns the audio alone: the word timings come with this endpoint.
        // Tried again on a hiccup: several videos made at once run into
        // ElevenLabs' limit on requests in flight.
        $response = Http::withHeaders(['xi-api-key' => (string) config('ai.providers.eleven.key')])
            ->timeout(60)
            ->retry(self::TRIES, fn (int $attempt): int => $attempt * 2000, throw: false)
            ->post("https://api.elevenlabs.io/v1/text-to-speech/{$voiceId}/with-timestamps?output_format=mp3_44100_128", $payload);

        if (! $response->successful()) {
            throw new VideoRenderFailed("ElevenLabs could not speak the line: HTTP {$response->status()} {$response->body()}");
        }

        $json = $response->json();
        $bytes = base64_decode((string) ($json['audio_base64'] ?? ''), true);

        if (! is_string($bytes) || $bytes === '') {
            throw new VideoRenderFailed('ElevenLabs returned an empty audio payload.');
        }

        $words = $this->extractWordTimings(is_array($json['alignment'] ?? null) ? $json['alignment'] : []);
        $seconds = $this->measureSeconds($bytes, $words);

        return [
            'bytes' => $bytes,
            'seconds' => $seconds,
            'words' => $words,
        ];
    }

    /**
     * An instrumental track of about `$seconds`, as MP3 bytes. Not through
     * `laravel/ai`, which has no music: ElevenLabs' own endpoint.
     */
    public function compose(string $prompt, float $seconds): string
    {
        $this->credentials->apply();

        $response = Http::withHeaders(['xi-api-key' => (string) config('ai.providers.eleven.key')])
            ->timeout(180)
            ->retry(self::TRIES, fn (int $attempt): int => $attempt * 2000, throw: false)
            ->post('https://api.elevenlabs.io/v1/music', [
                'prompt' => "{$prompt}. Instrumental only, no vocals, clean modern mix.",
                // Its shortest track is 10 seconds; the renderer trims and fades it.
                'music_length_ms' => (int) round(max(10, $seconds + 1.5) * 1000),
            ]);

        if (! $response->successful()) {
            throw new VideoRenderFailed("ElevenLabs could not make the music: HTTP {$response->status()} {$response->body()}");
        }

        return $response->body();
    }

    /**
     * Converts ElevenLabs' character-level alignment arrays into clean
     * word-level timing cues for kinetic karaoke subtitles.
     *
     * @param  array<string, mixed>  $alignment
     * @return array<int, array{word: string, start: float, end: float}>
     */
    public function extractWordTimings(array $alignment): array
    {
        $chars = $alignment['characters'] ?? null;
        $starts = $alignment['character_start_times_seconds'] ?? null;
        $ends = $alignment['character_end_times_seconds'] ?? null;

        if (! is_array($chars) || ! is_array($starts) || ! is_array($ends)) {
            return [];
        }

        $words = [];
        $current = '';
        $wordStart = null;
        $wordEnd = 0.0;

        $count = min(count($chars), count($starts), count($ends));

        for ($i = 0; $i < $count; $i++) {
            $ch = (string) $chars[$i];
            $start = (float) $starts[$i];
            $end = (float) $ends[$i];

            if (preg_match('/^\s$/u', $ch) === 1) {
                if ($current !== '' && $wordStart !== null) {
                    $words[] = ['word' => $current, 'start' => round($wordStart, 3), 'end' => round($wordEnd, 3)];
                    $current = '';
                    $wordStart = null;
                }

                continue;
            }

            if ($wordStart === null) {
                $wordStart = $start;
            }
            $current .= $ch;
            $wordEnd = max($wordEnd, $end);
        }

        if ($current !== '' && $wordStart !== null) {
            $words[] = ['word' => $current, 'start' => round($wordStart, 3), 'end' => round($wordEnd, 3)];
        }

        return $words;
    }

    /**
     * Measures the real duration of an MP3 clip: prefers `ffprobe`, then the
     * alignment tail, and finally falls back to byte-rate estimation.
     *
     * @param  array<int, array{word: string, start: float, end: float}>  $words
     */
    public function measureSeconds(string $mp3Bytes, array $words = []): float
    {
        $tmp = tempnam(sys_get_temp_dir(), 'eveil-audio-');

        if ($tmp !== false) {
            try {
                file_put_contents($tmp, $mp3Bytes);
                // ffprobe ships beside ffmpeg in every package of it.
                $ffmpeg = (string) config('eveil.video.ffmpeg', 'ffmpeg');
                $ffprobe = str_contains($ffmpeg, '/') ? dirname($ffmpeg).'/ffprobe' : 'ffprobe';
                $result = Process::timeout(10)->run([
                    $ffprobe, '-v', 'error', '-show_entries', 'format=duration', '-of', 'default=noprint_wrappers=1:nokey=1', $tmp,
                ]);

                if ($result->successful()) {
                    $measured = (float) trim($result->output());
                    if ($measured > 0.05 && $measured < 300) {
                        return round($measured, 2);
                    }
                }
            } finally {
                @unlink($tmp);
            }
        }

        if ($words !== []) {
            $last = $words[array_key_last($words)];
            if ($last['end'] > 0.05) {
                return round($last['end'] + 0.12, 2);
            }
        }

        // ElevenLabs answers in MP3 at a constant 128 kbit/s, 16 000 bytes a second.
        return round(strlen($mp3Bytes) / 16000, 2);
    }

    private function normalizeLanguage(?string $language): ?string
    {
        if ($language === null) {
            return null;
        }

        $code = strtolower(trim(explode('-', str_replace('_', '-', $language))[0]));

        return in_array($code, self::SUPPORTED_LANGUAGES, true) ? $code : null;
    }
}
