# MN — Title

**Status:** proposed | approved | done
**Goal:** one sentence.
**Covers:** PRD IDs.
**Dates:** start – end.
**Assumes:** decisions and earlier milestones this plan relies on.

Follow the execution protocol in [README.md](README.md) for every slice.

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

1. Fresh clone, install, `composer check` green.
2. `migrate:fresh --seed`, `platform:sync` twice.
3. Manual smoke list.
4. Docs updated (list them).
5. PROGRESS.md complete. Tag `mN`.

### Acceptance checks
| PRD ID | Check |
|---|---|
