<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Audio;

enum AudioFormat: string
{
    case Mp3 = 'mp3';
    case Flac = 'flac';
    case M4a = 'm4a';
    case Wav = 'wav';
    case Aiff = 'aiff';
    case OggVorbis = 'ogg-vorbis';
    case Opus = 'opus';
}
