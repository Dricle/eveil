<?php

namespace App\Enums;

/**
 * Controls whether a generated video includes a spoken voiceover or stays
 * purely music, SFX and kinetic visuals.
 */
enum VideoVoiceMode: string
{
    case Auto = 'auto';
    case Voiced = 'voiced';
    case MusicOnly = 'music_only';

    public function label(): string
    {
        return match ($this) {
            self::Auto => 'Auto (matches style)',
            self::Voiced => 'Voiceover + music',
            self::MusicOnly => 'Music & SFX only',
        };
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $mode): array => [
            'value' => $mode->value,
            'label' => $mode->label(),
        ], self::cases());
    }
}
