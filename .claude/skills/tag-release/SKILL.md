---
name: tag-release
description: "Tag the version that is live in production and publish its GitHub release, following docs/releasing.md. Reads VERSION, confirms production at payup.devcorestudios.com is serving that version from a commit on main, checks /up and Sentry, then creates the annotated vX.Y.Z tag on the deployed commit, pushes it, and creates the GitHub release with user-facing notes first. Use only when the user asks to tag, cut, or publish a release (e.g. \"tag the release\", \"tag v0.2.0\", /tag-release). Do not use to bump VERSION, merge PRs, or deploy."
disable-model-invocation: true
---

# Tag a release

Tags what production is running, as `docs/releasing.md` describes. Production deploys from `main` on every merge, so the tag records which commit a version was. Read `docs/releasing.md` if anything here seems out of date; it is the source of truth.

The user invoking this skill is the go-ahead to push the tag and create the release. Stop and report, without tagging, whenever a check below fails. Never move, delete, or force-push an existing tag.

## 1. Find the version to tag

```sh
git fetch origin --tags --prune
git switch main && git pull --ff-only
cat VERSION
```

The tag is `v` + the contents of `VERSION` (e.g. `0.2.0` → `v0.2.0`). If the user named a version, it must match `VERSION` on `main`; if not, stop and say so.

If `git tag --list vX.Y.Z` (or `git ls-remote --tags origin vX.Y.Z`) already shows the tag, stop: that version is already tagged. A new release needs a PR that bumps `VERSION` first.

Stop if the working tree has uncommitted changes that `git switch` would carry over, rather than stashing or discarding them.

## 2. Find the commit production is running

Every page carries the release name `payup@<VERSION>+<short commit>` (see `App\Support\ReleaseName`):

```sh
curl -s https://payup.devcorestudios.com/ | grep -o '<meta name="sentry-release" content="[^"]*"'
curl -s -o /dev/null -w "%{http_code}\n" https://payup.devcorestudios.com/up
```

- `/up` must return `200`.
- The version in the release name must equal `VERSION`. If it is older, the deploy is probably still running: check again every minute or so for up to 10 minutes, then stop and report.
- Resolve the short commit with `git rev-parse <short>^{commit}`. It must be on `main` (`git merge-base --is-ancestor <sha> origin/main`) and `git show <sha>:VERSION` must equal `VERSION`. Tag this commit, not necessarily the head of `main`, since more PRs may have merged since the deploy.
- If the meta tag is missing (for example `SENTRY_RELEASE` overrides it), ask the user for the deployed commit from the Render service page instead of guessing.

## 3. Check Sentry

If the Sentry MCP tools are available, look for unresolved issues first seen in this release: search issues with `firstRelease:payup@<VERSION>+<short commit>`, or with `release.version:<VERSION>` if that returns nothing. If any exist, list them and ask whether to tag anyway. If the tools aren't available, say the check was skipped.

## 4. Tag and push

```sh
git tag -a vX.Y.Z <sha> -m "vX.Y.Z"
git push origin vX.Y.Z
```

## 5. Create the GitHub release

```sh
gh release create vX.Y.Z --verify-tag --generate-notes --title "vX.Y.Z"
gh release view vX.Y.Z --json body --jq .body
```

`--generate-notes` lists the PRs merged since the previous tag. Rewrite the body so user-facing changes come first, then edit it with `gh release edit vX.Y.Z --notes-file <file>` (write the file to a temp or scratch directory, not the repo):

```markdown
## What's new
- One plain-language line per change someone using PayUp would notice.

## Fixes
- Only if there are any.

## Under the hood
- Infrastructure, docs, tooling, tests.

<the generated "What's Changed" PR list and "Full Changelog" link, unchanged>
```

Base the lines on the PR titles and descriptions (`gh pr view <number>`), not on guesses. Add no AI attribution to the notes.

## 6. Report

Tell the user the tag, the commit it points to and whether that is the head of `main`, the release URL, and the result of each check (`/up`, version match, Sentry).
