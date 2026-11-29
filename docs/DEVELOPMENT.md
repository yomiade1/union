# Development: environments, sessions and handover

The build is done in sessions. Some sessions run in a cloud workspace. Some run on a local Windows computer in VS Code. They take turns on the same repo. This file makes sure either kind of session can pick up where the other stopped, with the same results.

## 1. The rule

**Git is the only thing the two environments share.** Code, plans, progress and notes all travel through the remote. Anything that is not committed and pushed is lost when a cloud workspace closes, and is invisible to the next session wherever it runs.

So:
- Commit and push after every slice.
- Never leave a session with uncommitted work.
- Never keep notes, plans or state outside the repo.
- Only one session works on the repo at a time.

## 2. Two environments, one set of commands

| | Local (Windows, VS Code) | Cloud workspace (Linux) |
|---|---|---|
| How services run | Docker Desktop: `postgres`, `valkey`, `mailpit` and an `app` tools container from `docker-compose.yml` | Installed in the workspace by `scripts/setup-env.sh` (no Docker needed) |
| Where PHP, Composer and Node run | Inside the `app` container | Directly in the workspace |
| How long it lasts | Until you remove the containers and volumes | Until the session ends. Set up again each session. |
| Database host | `postgres` (set by the container environment) | `127.0.0.1` |
| Git, hooks, `scripts/check-terms.sh` | On Windows (Git Bash) | In the workspace |

PHP on Windows has no `pcntl`, which Horizon needs. That is why local sessions run PHP in a Linux container and never use a PHP installed on Windows.

Three scripts hide the difference. They are created in M1 S1.01.

| Script | What it does |
|---|---|
| `bash scripts/setup-env.sh` | Gets this environment ready. Safe to run any number of times. Turns on the git hooks. Starts or installs services. Creates the `app` and `app_test` databases. Copies `.env.example` to `.env` and `.env.testing.example` to `.env.testing` if they are missing, with a new app key each. Fills an empty `HASH_KEY` in `.env` with a random one (never replaces a value). Runs the doctor. |
| `scripts/run.sh <command>` | Runs a command where PHP lives: in the `app` container when Docker is in use, directly otherwise. Example: `scripts/run.sh composer check`. |
| `bash scripts/doctor.sh` | Checks versions, extensions and services. Prints one pass or fail line per check. |

`scripts/setup-env.sh` picks a mode like this: if `docker compose` works, use containers; otherwise install natively with `apt`. Set `ENV_MODE=docker` or `ENV_MODE=native` to force one.

Rules that keep the two the same:
- Same versions everywhere: PHP 8.4, PostgreSQL 17, Valkey 8 (Redis 7 is accepted where Valkey has no package), Node 22. The doctor fails on anything older.
- Tests never touch the network. Every provider has a fake driver. No session needs real keys.
- `.env` is never committed. It is made from `.env.example` and holds no secrets during the build. Never paste a real key into a cloud workspace.
- Line endings are LF everywhere (`.gitattributes`). Do not change `core.autocrlf` handling in the repo.
- Lock files (`composer.lock`, `package-lock.json`) are committed. Install with `composer install` and `npm ci`, never `update`, unless the slice says so.
- Record anything unusual about an environment in [milestones/PROGRESS.md](milestones/PROGRESS.md) under "Environment notes", in the column for that environment.

### Local notes (Windows)

- Install Docker Desktop and Git for Windows. Nothing else is needed on Windows itself.
- Start Docker Desktop before a session. `scripts/setup-env.sh` stops with a clear message if it is not running; it never falls back to a PHP installed on Windows.
- Run shell commands in Git Bash (the VS Code terminal can use it).
- The repo can live on a Windows drive. If file access feels slow, clone it inside WSL instead and open that folder in VS Code; the same scripts work there.
- Ports used: 8000 (app), 5173 (Vite), 5432 (Postgres), 6379 (Valkey), 8025 (Mailpit inbox).

### Cloud notes

- A new workspace starts from a fresh clone. Run `bash scripts/setup-env.sh` first, every time. It takes a few minutes the first time in a workspace.
- If the workspace cannot reach a package source (apt, Packagist, npm), stop and report it as a blocker. Do not work around it by changing versions or skipping tools.
- Push before the session ends. Check `git status` and `git log origin/<branch>..HEAD` are both empty.

## 3. Starting a session

Do these in order, every time, in either environment:

1. `git config core.hooksPath .githooks` (the setup script also does this).
2. `git fetch --all --prune`, then check out the branch named in PROGRESS.md under "Handover" (for milestone work, `milestone/mN`). `git pull --ff-only`.
3. `git status`. If the tree is not clean or there are local commits that are not on the remote, deal with them first: finish and push, or report. Never discard work you did not make in this session without asking.
4. `bash scripts/setup-env.sh`.
5. Read [AGENTS.md](../AGENTS.md), [milestones/README.md](milestones/README.md), the milestone plan, and [milestones/PROGRESS.md](milestones/PROGRESS.md), including the Handover note.
6. `scripts/run.sh composer check` (from S1.03 onwards). It must be green before you change anything.

Before S1.01 is done there are no scripts yet. In that case do steps 1 to 3 and 5, then start S1.01.

## 4. Ending a session

1. Finish the current slice, or stop at a clean point and write down exactly where you are.
2. Update PROGRESS.md: slice status, test count, and the Handover note (see below). Commit it with the slice.
3. `git push`. Confirm the remote has every commit.
4. `git status` shows a clean tree.

The **Handover note** in PROGRESS.md is short and always current:

```
Branch: milestone/m1
Next: S1.06 Core value objects and log masking
State: clean, gate green (212 tests)
Notes: none
```

If you had to stop in the middle of a slice, commit the work in progress with the prefix `wip:` on the milestone branch, push it, set the slice to `in_progress` or `blocked`, and say in the Handover note what is done, what is left and what you tried. The next session finishes the slice and makes the slice's own commit on top. Never squash, amend or force-push commits that are already on the remote.

## 5. The gate, and hosted CI

- **The gate is local:** `scripts/run.sh composer check`. A slice is done when it is green. It gives the same result in both environments, because both use the same versions and the same database engine.
- **Hosted CI is a second check, used sparingly** (ADR-019). The private repo has a limited number of free CI minutes. The workflow runs when a milestone pull request targets `main`, when a milestone tag is pushed, or when started by hand. It does not run on every push.
- If CI cannot run (no minutes left, or the repository variable `CI_ENABLED` is `false`), the milestone close uses a fresh-clone gate instead and records "CI not run" in PROGRESS.md. M10 has a slice that runs the full pipeline and fixes anything it finds before the pilot.
- The owner may switch CI to every push at any time by setting the repository variable `CI_EVERY_PUSH` to `true` (for example, if the repo is made public). Nothing in the code changes.

## 6. Rule 1 in practice

The repo must carry no trace of the tools used to build it (AGENTS.md §1). In practice:

- The git hooks check every commit and commit message. `scripts/run.sh composer check` runs the same check over the whole repo.
- Commit messages: conventional format, written in plain words about the change. No trailers of any kind.
- The commit author must be the repository owner. Before the first commit of a session, run `git config user.name` and `git config user.email`. If either is empty or names a tool or service, set them for this repo only: `user.name` to the owner name in the remote URL (`git remote get-url origin`), and `user.email` to `<owner>@users.noreply.github.com`. Say so in your report. The pre-commit hook blocks a commit whose author or committer name contains a restricted term.
- No tool folders, settings files, rules files or prompt files in the repo.
- Pull request text follows the same rule. So do branch names and tags.
