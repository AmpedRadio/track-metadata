#!/bin/sh
# Regenerates the audio fixtures: a short tone with made-up tags. Needs ffmpeg.
set -eu
cd "$(dirname "$0")"

make() {
    output="$1"
    shift
    ffmpeg -v error -y -f lavfi -i "sine=frequency=440:duration=0.2" -ac 2 \
        -metadata title="Señal (Remastered 2011)" -metadata artist="Björk Test" \
        -metadata album="Test Album" -metadata date="1999" -metadata track="3/12" \
        "$@" "$output"
}

make tone.mp3 -metadata TSRC=USABC9912345
make tone.mp2
make tone.aac -write_id3v2 1
make tone.oga -c:a flac
make tone.flac -metadata ISRC=US-ABC-99-12345
make tone.m4a
make tone.wav
make tone.aiff -write_id3v2 1
make tone.ogg -strict -2 -c:a vorbis
make tone.opus -c:a libopus
make tone.wma -c:a wmav2 -metadata WM/ISRC=USABC9912345 \
    -metadata "MusicBrainz/Track Id=11111111-1111-4111-8111-111111111111"

ffmpeg -v error -y -f lavfi -i "color=red:s=16x16" -frames:v 1 cover.png
ffmpeg -v error -y -i tone.flac -i cover.png -map 0:a -map 1:v -c copy -disposition:v attached_pic cover.flac
ffmpeg -v error -y -i tone.m4a -i cover.png -map 0:a -map 1:v -c copy -disposition:v attached_pic cover.m4a
rm cover.png
ffmpeg -v error -y -f lavfi -i "testsrc=duration=0.2:size=32x32" -f lavfi -i "sine=duration=0.2" -c:v mpeg4 -c:a aac video.mp4
ffmpeg -v error -y -f lavfi -i "testsrc=duration=0.2:size=32x32" -f lavfi -i "sine=duration=0.2" -c:v wmv2 -c:a wmav2 video.wmv
