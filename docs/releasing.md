# Releasing

How a change gets from a branch to production, and how releases are tagged.

Production is the `payup` web service on Render, deployed from `main` with the database on Neon's `production` branch. Every merge to `main` deploys, so `main` is always what's live. Tags record which version that was.

## Versions

Releases are tagged `vMAJOR.MINOR.PATCH` on `main`:

| Bump | When | Example |
| --- | --- | --- |
| PATCH | Fixes only; nothing new for people using Payup | `v0.1.0` → `v0.1.1` |
| MINOR | New features or anything people will notice | `v0.1.1` → `v0.2.0` |
| MAJOR | A breaking change for API v1 clients, such as the Expo app | `v1.4.0` → `v2.0.0` |

The first tagged release is `v0.1.0`: the MVP batch (#110). While the version is `0.x`, a breaking change bumps MINOR instead of MAJOR. Move to `v1.0.0` when Payup opens beyond its first users.

## How a change ships

1. **Branch from `main`** and open a PR into `main`. For work spread over several PRs, see [Batches](#batches) below.
2. **CI must pass.** The `tests` workflow's `ci` job runs Larastan, Pint and Pest with at least 80% coverage. The `audit` job fails on known vulnerabilities in `composer.lock` or `package-lock.json`.
3. **Check the [release checklist](#before-merging) if the PR changes configuration, migrations or dependencies.**
4. **If this merge is a release, bump `VERSION`** in the PR (e.g. `0.1.0` → `0.2.0`), so the deploy reports the new version to Sentry before you tag it. Merges you won't tag leave `VERSION` alone.
5. **Merge.** Render builds the Docker image and deploys it. Migrations run when the container starts.
6. **Check it's live:**
   - `https://payup.devcorestudios.com/up` returns 200;
   - the changed feature works in production;
   - Sentry shows no new issues.
7. **Tag it**, as below.

## Tagging a release

In Claude Code, `/tag-release` does all of this. It reads the version and commit production is serving, checks `/up` and Sentry, then tags, pushes and writes the release notes. The skill lives in `.ai/skills/tag-release/`; run `php artisan boost:update` after editing it, so every agent's copy matches.

To do it by hand, tag the commit that's live, which is the head of `main` once the deploy finishes:

```sh
git switch main && git pull
git tag -a v0.2.0 -m "v0.2.0"
git push origin v0.2.0
gh release create v0.2.0 --verify-tag --generate-notes
```

`--generate-notes` builds the release notes from the PRs merged since the last tag. Edit them on GitHub to put user-facing changes first.

If more PRs merged before you got to tagging, tag the commit Render deployed instead: `git tag -a v0.2.0 <sha> -m "v0.2.0"`. The service page in Render shows the deployed commit.

The tag must match `VERSION`: tag `v0.2.0` only on a commit whose `VERSION` says `0.2.0`.

## Releases in Sentry

Every server and browser event carries the release `payup@<VERSION>+<short commit>`, e.g. `payup@0.2.0+56a47f2`. The server builds it from `VERSION` and Render's `RENDER_GIT_COMMIT` (`App\Support\ReleaseName`) and puts it in each page, so browser events use the same name. Sentry reads it as a semantic version with build metadata:

- Filter issues by `release.version:0.2.0` to see everything from a version, across all of its deploys.
- Filter by `release:payup@0.2.0+56a47f2` to see one deploy.
- An issue that first appears in a new release usually came from that release's changes.

Untagged merges keep the previous version with a new commit, which is accurate: they're that version plus commits. To override the whole name, set `SENTRY_RELEASE`.

## Before merging

Check these whenever a PR touches them:

- **New environment variables:** add them to `render.yaml`, with `sync: false` for secrets, and set them in the Render dashboard **before** merging. The deploy starts as soon as the PR merges.
- **Migrations:** keep each release's migrations additive (new tables, new nullable columns). Rolling back a deploy doesn't undo migrations, so the previous release has to keep working against the new schema. Drop or rename a column in a later release, once nothing uses it.
- **Dependencies or the Dockerfile:** CI doesn't build the production image for PRs. If either changed, build it locally first (`docker build .`).

## Hotfixes

Same path, smaller: branch from `main`, fix, PR, merge, check, then tag a PATCH release.

## Rolling back

Either:

- **In Render:** the service's **Events** tab → an earlier successful deploy → **Rollback**. It's the fastest option, but it isn't recorded in Git. Follow up with a revert on `main`.
- **In Git:** `git revert` the merge commit, then PR and merge it. The revert deploys like any other change.

Neither undoes migrations; see [Before merging](#before-merging). Don't delete the bad version's tag. Release the fix as the next PATCH.

## Batches

For a feature spread over several PRs, work on an `integration/<name>` branch:

1. Target the feature PRs at `integration/<name>` instead of `main`.
2. Before releasing, merge `main` into it and resolve any conflicts there.
3. Open one PR from `integration/<name>` into `main`. Merging it is the release.
4. Delete the branch after it merges.
