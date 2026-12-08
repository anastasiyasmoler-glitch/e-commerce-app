# PHP `strict_types` policy (TOOL-16 / TOOL-21)

Full-repo `declare(strict_types=1);` on every legacy file is **out of scope** until a dedicated migration (see `REVIEW_REMAINING_CHECKLIST.md`).

## Required for new and touched PHP

- Add `declare(strict_types=1);` immediately after `<?php` on any **new** file or any file you **meaningfully edit** in a remediation PR.
- Shared packages under `packages/` already follow this; extend the same rule to Laravel `app/`, `database/`, and `routes/` when those files change.

## Static analysis (today)

- **PHPStan** (Larastan) level 5 per service: `<service>/phpstan.neon.dist`. CI runs `composer phpstan` where wired.
- **Pint** (`laravel/pint`) enforces PSR-12; it does **not** auto-insert `strict_types` yet.

## Future mass migration (TOOL-16)

When enabling strict types repo-wide, prefer in order:

1. Opt-in PHPStan `ergebnis.strict` or custom rule reporting files missing `declare(strict_types=1)`.
2. Scripted insertion service-by-service with a green PHPUnit run per service.
3. Optional Pint custom fixer or Rector rule — only after team agrees on blast radius.

Do not run blind bulk insertion across all six Laravel apps in a single PR.