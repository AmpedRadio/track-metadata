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
- Keep `theAudioDbKey` out of your code repository.
