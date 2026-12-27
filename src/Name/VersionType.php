<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Name;

/**
 * The kinds of version that a title can name.
 *
 * They are used to choose which labels are displayed, and to keep a lookup from matching a live recording
 * to a studio one.
 */
enum VersionType: string
{
    case RadioEdit = 'radio-edit';
    case Live = 'live';
    case Acoustic = 'acoustic';
    case Instrumental = 'instrumental';
    case Karaoke = 'karaoke';
    case Demo = 'demo';
    case Extended = 'extended';
    case Remix = 'remix';
    case Remaster = 'remaster';

    /**
     * Cases are checked in order, so "Live / Remastered" counts as live.
     */
    public static function fromLabel(string $label): ?self
    {
        return array_find(self::cases(), static fn(self $type): bool => preg_match($type->pattern(), $label) === 1);
    }

    private function pattern(): string
    {
        return match ($this) {
            self::RadioEdit => '/\bradio (edit|version|mix)\b|^(single )?edit$/iu',
            self::Live => '/^live$|^live\s*[,\/]|^(recorded )?live (at|from|in|on|version|session|recording|\d{4})\b|\blive( version)?$/iu',
            self::Acoustic => '/\bacoustic\b/iu',
            self::Instrumental => '/\binstrumental\b/iu',
            self::Karaoke => '/\bkaraoke\b/iu',
            self::Demo => '/\bdemo\b/iu',
            self::Extended => '/\bextended\b/iu',
            self::Remix => '/\bremix(ed)?\b|\bmix$/iu',
            self::Remaster => '/\bre-?master(ed)?\b/iu',
        };
    }
}
