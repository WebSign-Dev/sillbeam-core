# Staged CI and manual releases

Development branch → `dev` → `main` → manually created release tag.

The [CI workflow](https://github.com/WebSign-Dev/sillbeam-core/blob/main/.github/workflows/ci.yml)
uses the target branch for pull requests (`pull_request.base.ref`), not the synthetic
`refs/pull/.../merge` ref. Use a `vMAJOR.MINOR.x` development branch, such as `v0.4.x`.
PR events include `edited` so changing
the target branch reruns stage selection and all required checks. No workflow
changes repository settings, switches branches, merges, creates tags/releases or publishes packages.

## Stages and existing checks

| Stage | Compatibility cells | Checks |
| --- | --- | --- |
| Development preflight | PHP 8.4 / Symfony 7.4 | Strict Composer validation before/after resolution, platform requirements, complete PHPUnit suite (unit, Symfony integration and lifecycle), PHPStan, Deptrac, coding standards |
| `dev` integration | PHP 8.4 and 8.5 × Symfony 7.4, 8.1 and 8.2 (six cells) | Preflight checks in every cell; resolved dependency audit; all five Flex runs (normal, fresh, existing route, Doctrine, fresh+Doctrine); independent consumer scenarios with/without Doctrine and both kernels |
| `main` release gate | Same six cells, freshly tested | Full integration checks again, plus real ZIP/production installation tests in every cell, version/metadata checks and successful dev push CI evidence for the integration SHA |

Both full stages also run a **single** locked-dependency/documentation job: install
from the committed root lock without updating, validate/platform-check/audit it,
validate and audit the separate `apps/test-app/app` lock, and build phpDocumentor.
Documentation rendering and committed-lock audits are not redundantly repeated
in every matrix cell. Compatibility resolution writes a lock with `--no-install
--no-plugins`; a separate install uses that same lock with plugins disabled.
Every compatibility cell reinstalls its resolved phpDocumentor shim with the
plugin enabled before PHPUnit: the existing PHPDoc JSON integration tests require
the real PHAR. The documentation job also provisions the locked shim for its HTML
build. Confirmation of successful
PHAR signature verification is mandatory. Resolved matrix audits test different dependency sets.
Release ZIP acceptance runs in all six compatibility cells in the main stage.
`docs:export-json` remains a manual export command; it was not a CI acceptance check.

`CI / Windows Doctor` runs the focused `doctor-paths` group under native PHP 8.4
on `windows-2025` using the committed root lock. It covers discovery overlap,
repair guidance and service exclusions, including absolute paths from real
drive-letter directories. The suite fails on empty selection, skipped tests or
incomplete tests. On PRs to `dev`, the Linux matrix stays at one preflight cell.

`composer test` uses the existing complete `phpunit.xml.dist` suite. It includes
Symfony integration, lifecycle/cache/production guards and Doctrine integration;
no replacement suite or reduced test selection is introduced.

Metadata checks derive the candidate version from the first version heading in
`CHANGELOG.md`. They compare the README install command, phpDocumentor title and version,
branch aliases, package identity, license, source URL and release and migration
documents. Prepare stable phpDocumentor metadata in `phpdoc.dist.xml` for the
release candidate. The current candidate export identifies itself as `0.4.1`;
previous development exports retain `0.4.x-dev`.
Composer checks the package schema and lock consistency. Local consumer and ZIP
tests install the development version. A separate Flex test mode retains
the published `0.3.0` comparison.

## Trigger and job matrix

`S` = stage selection and offline CI-policy regression tests, `C` = compatibility,
`W` = Windows Doctor, `D` = locked dependencies and documentation,
`P` = dev provenance, `G` = aggregate gate.

| Scenario | Trigger | Stage | S | C | W | D | P | G |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| A. Any feature PR → `dev` | `pull_request` targeting `dev` | preflight | run | 1 cell | run | expected skip | expected skip | run |
| B. Push to `dev` | `push`, branch `dev` | dev | run | 6 cells | run | run | expected skip | run |
| C. Same-repository PR `dev` → `main` | `pull_request` targeting `main` | main | run | 6 cells + ZIP | run | run + metadata | run | run |
| D. Push to `main` | `push`, branch `main` | main | run | 6 cells + ZIP | run | run + metadata | run | run |
| E. Required job fails/cancels/is unexpectedly skipped | any above | selected stage | as applicable | as applicable | as applicable | as applicable | as applicable | **fails** |
| F. Manually created release tag | none (push trigger has only branch filters) | none | — | — | — | — | — | — |
| Push to any development branch | none | none | — | — | — | — | — | — |
| PR to any other branch | none | none | — | — | — | — | — | — |
| Non-dev or foreign-fork PR → `main` | `pull_request` targeting `main` | rejected | fails | skipped | skipped | skipped | skipped | **fails** |
| Manual dispatch on `dev` or `main` | `workflow_dispatch` | dev or main | run | as above | run | as above | as above | run |
| Manual dispatch on another branch | `workflow_dispatch` | preflight | run | 1 cell | expected skip | expected skip | expected skip | run |
| Manual dispatch on a tag | dispatch may be requested through API | rejected | fails | skipped | skipped | skipped | skipped | **fails** |

The stable required check is **`CI / Gate`** on both branches. Other stable job names:
`CI / Stage`, `CI / PHP <php> / Symfony <constraint>`, `CI / Windows Doctor`,
`CI / Locked dependencies and documentation`, `CI / Dev integration evidence`.

The gate has `if: always()` and directly needs all other jobs. It accepts only exact
`success` results for every required job. The expected skips are documentation
and provenance in preflight, Windows Doctor in manual preflight, and provenance
in dev. Missing stage/results, failures, cancellations or unexpected skips fail.
A failed stage cannot yield a green gate.
A cancelled whole workflow is not release acceptance either. There are no path
filters, draft filters, `continue-on-error` exceptions or allowed matrix failures.

Matrix `fail-fast: false` collects every compatibility result. At most two matrix
cells run concurrently; Composer downloads at most four HTTP requests per process. PR/dev runs supersede
older runs for the same event/ref. Main branch runs have unique concurrency groups
and are retained individually. Dispatch and push groups are separate so a manual
run cannot cancel dev push evidence. Each job has a timeout.

All jobs have `contents: read`; only provenance additionally has `actions: read`.
Checkout does not persist credentials. Actions use commit SHAs. Linux jobs use Ubuntu 24.04.
Composer is 2.11.3. PHP 8.4/8.5 and Symfony minor constraints intentionally follow
patch updates. Fresh compatibility resolution and fresh consumer installs need
network services and can change over time; this is not a hermetic dependency build.
For exact reproduction preserve the run's selected versions and generated lockfiles;
use the committed lock for the separate locked-dependency check.

`tools/ci/install-dependencies.sh` retries installation/provisioning at most three
times, waiting 15 and 30 seconds, only for recognized HTTP 429/500/502/503/504/618
or transient curl transport errors. It never reruns dependency resolution or tests.
Each failed attempt remains visible in the log. Exhausted retries preserve the
nonzero Composer exit code; dependency and signature errors remain blocking.
The phpDocumentor step repeats `composer reinstall phpdocumentor/shim`, ensuring
the plugin download/signature hook runs even after a partially completed install.
No vendor directories or unverified PHARs are reused between jobs.

No dependency
cache is shared across matrix cells and no lockfiles are committed by CI.

## Dev provenance on main

PRs to main must come from this repository's `dev` branch. Provenance requires a
completed successful **push** run of `ci.yml` on `dev` for that exact head SHA,
including a successful `CI / Gate` job in its latest attempt. A green PR or manual
dispatch is not accepted. The newest run for the candidate SHA must be successful;
an older green run does not override a newer red run. API/network errors fail closed.

For a main push, the same SHA (fast-forward) or the second parent of a normal
merge commit must have that dev evidence. Squash/rebase/cherry-pick promotion without
a matching dev-tested SHA fails. Octopus merges are rejected. The complete main CI
still tests the resulting main tree, including any merge resolution.

Wait for dev push CI to finish before main promotion. After initial rollout, run
the new workflow successfully on dev first: old CI runs without `CI / Gate` are
intentionally insufficient. A diagnostic dispatch on main also checks provenance,
but it does not replace the required main push run for a release.

## Manually configure repository protection

Observed 2026-12-01 via read-only REST API: the active repository ruleset
[`Locked`](https://github.com/WebSign-Dev/sillbeam-core/rules/26315618) (ID 26315618)
only targets `dev-v0.1.0` and `dev-v0.2.0`, preventing updates, deletions and force pushes.
`GET /repos/WebSign-Dev/sillbeam-core/rules/branches/dev` and `/main` returned `[]`.
Classic `/branches/dev/protection` and `/branches/main/protection` returned 401
without authenticated API access, so classic protection is **not verified**.
No settings were changed. Repository files do not activate GitHub rulesets.

A maintainer must perform these steps after the new checks have run:

1. Open **Settings → Rules → Rulesets**. Inspect repository and inherited organization
   rules; also inspect **Settings → Branches** for classic protection. Keep `Locked`
   intact. Reconcile conflicting existing requirements before activating new ones.
2. Choose **New ruleset → New branch ruleset**, name `dev-integration`, set
   **Enforcement status: Active**. Target **Include by pattern → `dev`** only.
   Leave exclusions and the bypass list empty, including administrators and apps.
3. Enable **Require a pull request before merging**, at least **1 approval**,
   **Dismiss stale pull request approvals when new commits are pushed**, and
   **Require approval of the most recent reviewable push**. Enable
   **Require conversation resolution before merging**.
4. Enable **Require status checks to pass**. Add the exact status **`CI / Gate`**,
   choosing **GitHub Actions** as the expected source. Enable
   **Require branches to be up to date before merging**. Do not enable
   **Do not require status checks on creation**. Do not select conditional jobs.
5. Enable **Restrict deletions** and **Block force pushes**. Save the ruleset.
   Do not enable **Restrict updates** (it would also block ordinary PR merges),
   **Require linear history** (main needs merge provenance), or merge queue
   (this workflow does not handle `merge_group`).
6. Repeat with ruleset `main-release-gate`, target pattern **`main`** only, and the
   same PR/review/status/update/deletion/force-push settings. In the PR rule,
   where available, select **Merge** as the allowed merge method; exclude squash
   and rebase for main. Do not independently change repository-wide merge settings
   unless separately authorized. The provenance check rejects incompatible merges.
7. Under **Settings → Actions → General → Workflow permissions**, verify the
   read-only default and leave **Allow GitHub Actions to create and approve pull
   requests** disabled. Review existing settings rather than granting extra rights.
8. Confirm protection using a controlled failed-check PR and a successful PR.
   Verify direct pushes and bypass merges are rejected. Check an up-to-date
   `dev` → `main` PR runs all release checks and requires dev push evidence.

Rule availability depends on the repository plan and UI. Administrators can edit
rulesets; a bypass-free ruleset prevents ordinary direct writes, not an administrator
changing the protection itself. Protect changes to `.github/workflows/` and `tools/ci/`
through maintainer review; configure valid maintainer CODEOWNERS and required owner
review if those are maintained for this repository. A status name alone cannot
protect against an approved change that weakens its own workflow implementation.

GitHub considers skipped checks potentially acceptable, so the aggregate gate must
remain unconditional and explicitly reject unexpected dependency results. See
[workflow job dependencies](https://docs.github.com/en/actions/reference/workflows-and-actions/workflow-syntax#jobsjob_idneeds)
and [ruleset settings](https://docs.github.com/en/repositories/configuring-branches-and-merges-in-your-repository/managing-rulesets/available-rules-for-rulesets).

## Manual release checklist

1. Before integration, align the intended version in changelog, README, phpDocumentor,
   branch aliases, release notes and migration guide. Do not add a Composer `version`;
   stable package versions come from Git tags. Resolve every security audit failure.
2. Finish dev push CI, then the approved `dev` → `main` PR with `CI / Gate` successful.
   Preserve the tested dev SHA through a normal merge; no automated merge is supplied.
3. After main integration, open **Actions → CI** and select the **push to main** run
   for the exact release commit SHA. Verify the whole run and `CI / Gate` succeeded,
   all six matrix cells passed (including ZIP tests), audits/docs/metadata passed,
   and provenance identifies the successful dev run. Record the SHA and run URL.
   A green PR, dev run, dispatch or earlier main commit is insufficient.
4. With separate explicit release/tag authorization, create the intended version tag
   **manually at that exact tested main SHA**, using an explicit SHA rather than a
   moving branch name. Verify the tag is absent beforehand; never move an existing tag.
   Publishing the tag requires its own authorized push; this document is not permission.
5. Verify the tag resolves to the recorded commit. Tag push starts no workflow and
   creates no GitHub Release. Any release description/publication is a separate manual
   action; external Packagist hooks may react to a published tag and must be reviewed.

These instructions and the workflow provide no release authorization. No scheduled
or automatic tagging, publishing, branch changes or automatic merging is configured.
