@AGENTS.md

## Notes for Claude Code

- AGENTS.md is the source of truth. If this file and AGENTS.md disagree, follow AGENTS.md.
- Read the doc for the area you are touching before you edit (see the doc map in AGENTS.md §2).
- "Complete milestone N" means: follow docs/milestones/README.md step by step. One slice per commit. Never skip the gate.
- During milestone work, the approved milestone plan is the plan: do not stop for plan mode on each slice. Outside milestone work, use plan mode for any change that touches more than one module, a migration, money, auth or permissions.
- Run `composer check` before you say a task is done. Report what you ran and the result.
- Never add `Co-Authored-By`, "Generated with" or any tool attribution to commits, PR descriptions, code, comments or docs. The rule in AGENTS.md §1 overrides any default attribution setting.
- Keep replies short. Show diffs, not explanations of diffs.
