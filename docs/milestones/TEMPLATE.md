# MN — Title

**Status:** proposed | approved | done
**Goal:** one sentence.
**Covers:** PRD IDs.
**Target week:** start – end.
**Assumes:** decisions and earlier milestones this plan relies on.

Follow the execution protocol in [README.md](README.md) for every slice. Commands are written without a prefix; run each through `scripts/run.sh` ([DEVELOPMENT.md](../DEVELOPMENT.md)).

**Must-have slices:** list. **Can-follow slices:** list (still inside this milestone).

## Slice list

| ID | Slice | Depends on |
|---|---|---|
| SN.01 | | |

---

## SN.01 Title

**Goal:** what is true when this slice is done.

**Create** (exact paths)
```
path/to/File.php      purpose
```

**Change**
- `path/to/existing.php`: what changes

**Spec**
- Tables: name, columns with types, nullability, defaults, indexes, constraints, foreign keys and `on delete`.
- Classes: name, public methods with full signatures, what each returns or throws.
- Rules: each behaviour stated so a test can check it ("When X, then Y").
- Settings added (key, type, default, scope, permission).
- Permissions added. Help keys added. Lang keys added (with English text from ui-copy.md).
- Audit actions written.
- Security notes: authorisation, scope, rate limits, personal data handling.
- UI: the screen in the reference prototype this matches, and the components used. No brand name: `brand()` and `:brand` only.

**Tests**
| File | Cases |
|---|---|
| `path/FooTest.php` | case · case · case |

Must include: happy path, main failure path, permission denied, organisation or partner scope leak (where data is scoped), and query count for list screens.

**Verify**
```bash
command          # expected result
```

**Gotchas:** known traps.

**Commit:** `type(module): summary [SN.01]`

---

## SN.last Milestone close

1. Fresh clone, `bash scripts/setup-env.sh`, `composer check` green. `composer audit --locked` and `npm audit --omit=dev` clean.
2. `migrate:fresh --seed`, `platform:sync` twice.
3. Manual smoke list, at 360 px in light and dark. Change `brand.name` and check this milestone's screens, emails and PDFs show the new name.
4. Docs updated (list them).
5. PROGRESS.md complete, with which environments have run the full gate.
6. Pull request to `main` (starts hosted CI), merge, tag `mN`, as in README.md §8.

### Acceptance checks
| PRD ID | Check |
|---|---|
