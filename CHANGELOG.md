# Changelog — luany/lphp

All notable changes to this package are documented here.
Format follows [Keep a Changelog](https://keepachangelog.com/en/1.0.0/).
Versioning follows [Semantic Versioning](https://semver.org/).

---

## [0.1.0] — 2026-12-04

### Added
- First release, **experimental** ("Luany em Português", layer L4 — teaching mode):
  - `Compiler`: `.lphp` → PHP at token level (`token_get_all`); Portuguese keywords become PHP keywords, everything else is untouched; lines never move; case and accents do not matter; context rules (never after `->` `?->` `::` `como`, never before `::` except `estatico::`, never as a declared name or a named argument); `__construtor` → `__construct`; a warning for unknown `__magic` names; compile errors name the Portuguese word.
  - `Builder`: the `.php` next to each `.lphp` (atomic writes, cache by source hash and compiler/vocabulary versions, refuses to overwrite a hand-written `.php`, regenerates an empty one, skips `vendor/`, `node_modules/`, `storage/`); `stale()` for checks; `toBuild()` + `Autoloader` for a build directory with a classmap.
  - `Errors`: exceptions from generated code point to the `.lphp` (same line).
  - `Hook`: git pre-commit that refuses commits with an outdated, empty or missing generated `.php`; keeps an existing hook; warns and lets the commit through when `php` is not on the PATH.
  - `bin/lphp`: `compile`, `compile --check`, `watch`, `stdin` (for editors), `hook`.
