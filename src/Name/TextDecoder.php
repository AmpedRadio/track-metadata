<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Name;

/**
 * Turns text of unknown encoding into valid UTF-8.
 *
 * Broken text would lose its accents, and could not be stored as JSON. Text that is already valid is returned
 * as it is.
 */
final readonly class TextDecoder
{
    /** At least one complete character that only UTF-8 writes this way. */
    private const string MULTIBYTE_CHARACTER = '/[\xC2-\xDF][\x80-\xBF]|[\xE0-\xEF][\x80-\xBF]{2}|[\xF0-\xF4][\x80-\xBF]{3}/';

    /**
     * Older radio software often writes Windows-1252. UTF-8 that was cut off halfway through a character is repaired.
     */
    public function decode(string $bytes): string
    {
        return match (true) {
            mb_check_encoding($bytes, 'UTF-8') => $bytes,
            preg_match(self::MULTIBYTE_CHARACTER, $bytes) === 1 => mb_scrub($bytes, 'UTF-8'),
            default => mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252'),
        };
    }
}
