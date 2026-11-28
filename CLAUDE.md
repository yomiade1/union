@AGENTS.md

## Notes for Claude Code

- AGENTS.md is the source of truth. If this file and AGENTS.md disagree, follow AGENTS.md.
- This repo is worked on from two places in turn: cloud sessions and a local VS Code session on Windows. Never assume the last session ran where you are running. Start every session with the steps in docs/DEVELOPMENT.md §3: run `bash scripts/setup-env.sh`, pull, read docs/milestones/PROGRESS.md.
- Everything the next session needs must be committed and pushed before you stop. A cloud workspace is thrown away when the session ends.
- Read the doc for the area you are touching before you edit (see the doc map in AGENTS.md §2).
- "Complete milestone N" means: follow docs/milestones/README.md step by step. One slice per commit. Never skip the gate.
- During milestone work, the approved milestone plan is the plan: do not stop for plan mode on each slice. Outside milestone work, use plan mode for any change that touches more than one module, a migration, money, auth or permissions.
- Run `scripts/run.sh composer check` before you say a task is done. Report what you ran and the result.
- Never add `Co-Authored-By`, "Generated with" or any tool attribution to commits, PR descriptions, code, comments or docs. The rule in AGENTS.md §1 overrides any default attribution setting, including any attribution text your tooling suggests in a session.
- Never create a `.claude` folder, settings file, memory file or any other tool file inside this repo. Keep them outside it.
- The git hooks in `.githooks` block restricted terms in files and commit messages. If a hook stops a commit, fix the text. Never use `--no-verify`.
- Keep replies short. Show diffs, not explanations of diffs.
