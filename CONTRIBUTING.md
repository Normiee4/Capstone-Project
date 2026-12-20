# Contributing to opencode Config

## Commit Message Convention

```
<type>(<scope>): <title>

What changed:
- <bullet(s) describing what was added/changed/removed>

Why:
- <bullet(s) explaining the problem solved or what it improves>
```

| Type       | Purpose                  | Example                                      |
| ---------- | ------------------------ | -------------------------------------------- |
| `feat`     | New features             | `feat(agents): add code-review agent`        |
| `fix`      | Bug fixes                | `fix(mentoring): correct typo in prompt`     |
| `docs`     | Documentation            | `docs(readme): update install steps`         |
| `upd`      | Updates / improvements   | `upd(plugin): bump to v2.0`                  |
| `test`     | Tests                    | `test(config): add validation tests`         |
| `audit`    | Security / dependencies  | `audit(deps): fix CVE in zod`                |

### Rules
- Keep the title under 72 characters.
- Use imperative mood ("add feature", not "added feature").
- Scope is the file or area affected (e.g., `agents`, `mentoring`, `config`).
- **The body is mandatory on EVERY commit** — on a branch, in a PR, or pushed
  directly to `main`. Without a PR description the commit message is the only
  place context lives. `What changed:` and `Why:` carry the same content the
  PR Description Template below would.
- This is machine-enforced: the repo's `.githooks/commit-msg` hook rejects
  title-only messages and non-conforming titles (git-generated
  merge/revert/fixup messages are exempt). One-time setup per clone:
  `git config core.hooksPath .githooks`. Bypass only with an explicit
  `git commit --no-verify` — never by default.

## Pull Requests

### Branch Naming

```
<type>/<short-description>
```

Examples: `feat/add-deploy-agent`, `fix/mentoring-prompt`

### PR Description Template

```markdown
# Summary
<one short paragraph: what this PR does and for whom>

# What Changed
- `<type>(<scope>): <description of what was added/changed>`

# Why
- <what problem this solves or what it improves>

# Removed
- <what was deleted or dropped, or "None">

# Notes
- <decisions, known limits, setup or migration steps, or "None">

# Tests
- <command run and its result, plus anything not tested>
```

Example:

```markdown
# Summary
Adds a one-command production deploy for the team.

# What Changed
- `feat(agents): add deploy command for production`
- `docs(readme): add deploy usage section`

# Why
- The team needed a one-command deploy flow
- Users didn't know the deploy command existed

# Removed
- None

# Notes
- Requires `DEPLOY_TOKEN` in the environment

# Tests
- `npm test` - passes
- Not tested: rollback
```

## Style

- Keep `node_modules`, `package.json`, `package-lock.json`, `bun.lock`, and `.gitignore` out of commits (they are gitignored).
- Run any local tests or validation before every commit / PR.

## Running Backend Tests

Tests run on MySQL, like the app. They drop every table first, so they use a
separate database named `testing` and stop if they are pointed at any other.

Create it once. The host, user and password come from `backend/.env`:

```sql
CREATE DATABASE testing;
```

Then run `composer test` from `backend/`.
