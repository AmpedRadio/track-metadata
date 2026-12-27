# Security policy

## Reporting a vulnerability

Please do not open a public issue for a security problem.

Use **Report a vulnerability** on this repository's [Security tab](https://github.com/AmpedRadio/track-metadata/security). Only the maintainers can see the report. Include what you did, what happened, and which version you used.

## Supported versions

Only the newest release gets security fixes.

## What is checked

Every change, and the code every day, is checked for known vulnerabilities in the packages this one depends on. That includes the oldest versions it allows, not only the newest.

## Using it safely

- Only list hosts you trust in `allowedHosts`. No host is allowed by default.
- Do not list `localhost` or internal hosts when visitors can submit URLs.
- Names, links and tags come from files and online services. Escape them before you show them on a page.
- Links and picture addresses from the included sources are always ordinary `http` or `https` addresses. If you write your own source, check its addresses yourself, because escaping does not make a `javascript:` link safe.
- Keep `theAudioDbKey` and `auddToken` out of your code repository, and do not print or log the `ProfilerConfig` or `TrackProfiler` that holds them.
- `recognize()` sends part of a file, or all of a small one, to AudD. Do not use it for audio that must stay private. When visitors can start it, limit how often, because every request costs money.

### Files from people you do not trust

Read these in a separate process, such as a queue worker, with its own limits on memory and time. Do not read them while a visitor waits for a page.

Files are checked before they are read, but the tags are read by getID3, which can need more than 100 times their size in memory. A file made to abuse this can still end the PHP process, and PHP cannot catch that.
