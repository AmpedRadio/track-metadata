<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Audio;

/**
 * The audio formats this package reads.
 *
 * This is the format of the audio itself, found by looking inside the file. The file's extension is not used.
 */
enum AudioFormat: string
{
    case Mp3 = 'mp3';
    case Mp2 = 'mp2';
    case Flac = 'flac';
    case M4a = 'm4a';
    /** Only when the file is a plain AAC stream. AAC in an MP4 file is M4a. */
    case Aac = 'aac';

    /** Includes RF64 and BW64, the kinds that can be over 4 GB. */
    case Wav = 'wav';

    case Aiff = 'aiff';
    case OggVorbis = 'ogg-vorbis';
    case OggFlac = 'ogg-flac';
    case Opus = 'opus';
    case Wma = 'wma';
}
