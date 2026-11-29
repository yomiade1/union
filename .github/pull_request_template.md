## What

<!-- The change in one or two sentences. -->

## Why

<!-- PRD ID (for example MEM-03) and slice ID (for example S1.05). -->

## How tested

<!-- Commands you ran and their results, one per line. -->

- `scripts/run.sh composer check`:

## Screenshots

<!-- For UI changes: 360 px wide, 200% text and the dark theme. Delete for non-UI changes. -->

## Migration notes

<!-- New or changed migrations, data backfills, settings to sync, or "None". -->

## Checklist

- [ ] Meets the acceptance criteria for its PRD ID
- [ ] `composer check` passes, budgets pass
- [ ] Feature tests cover the happy path, the main failure path and permissions
- [ ] Copy uses lang keys and follows ui-copy.md. `en` complete, other locales stubbed.
- [ ] No brand name in code, views or lang files. `:brand` and `brand()` only.
- [ ] Settings registered, no magic values
- [ ] Help key on every new screen
- [ ] Audit log entries for admin and config changes
- [ ] Matches the reference prototype. Works at 360 px, with keyboard, in the dark theme, with JavaScript slow or off where the screen allows
- [ ] No N+1 queries (checked by the test helper `assertQueryCountBelow`)
- [ ] Docs updated if behaviour, data or settings changed
- [ ] Committed and pushed. PROGRESS.md updated in the same commit.
