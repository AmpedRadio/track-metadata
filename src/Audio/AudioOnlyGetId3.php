<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Audio;

use getID3;
use Override;

/**
 * Keeps getID3 to the formats this package supports, and limits how much it reads at once.
 *
 * getID3 recognizes more than 70 formats, including video, archives and disk images. It chooses one by the first
 * bytes of a file, whatever the file is called. A damaged or harmful file could use a mistake in any of them, so
 * the others are refused before their code runs.
 *
 * @internal
 */
final class AudioOnlyGetId3 extends getID3
{
    private const array MODULES = ['mp3', 'aac', 'flac', 'ogg', 'riff', 'quicktime'];

    /** Covers can be large, but a file can also claim a size that would use up all memory. */
    private const int MOST_BYTES_AT_ONCE = 32 * 1024 * 1024;

    /** getID3 copies what it reads, so one read may only use this part of the memory PHP allows. */
    private const int MEMORY_SHARE = 4;

    /**
     * @param bool $isCheckedWma Allows Windows Media, for a header made by WmaHeaderReader only.
     */
    public function __construct(
        private readonly bool $isCheckedWma = false,
    ) {
        parent::__construct();

        $this->option_tags_html = false;
        $this->memory_limit = $this->memory_limit > 0
            ? min(self::MOST_BYTES_AT_ONCE, (int) ($this->memory_limit / self::MEMORY_SHARE))
            : self::MOST_BYTES_AT_ONCE;
    }

    /**
     * @param string $filedata
     * @param string $filename
     *
     * @return array<mixed>|false
     */
    #[Override]
    public function GetFileFormat(&$filedata, $filename = ''): array|false
    {
        $format = parent::GetFileFormat($filedata, $filename);
        $module = is_array($format) ? $format['module'] ?? null : null;

        if (! is_array($format) || ! is_string($module)) {
            return false;
        }

        if (in_array($module, self::MODULES, true) || ($module === 'asf' && $this->isCheckedWma)) {
            return $format;
        }

        // Lets the reader say which format it was.
        $this->info['fileformat'] = $module;

        return false;
    }
}
