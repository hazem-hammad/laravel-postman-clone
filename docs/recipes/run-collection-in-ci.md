# Run a Postman collection in CI

Catch breaking API changes before they ship by running your Postman
collection on every pull request. `php artisan postman-clone:run` is the
Newman-equivalent entry point — same collection JSON, same environment
JSON, but executed inside your Laravel app's container so the requests
hit the real wired services (database, queue, mail fake, etc.) instead
of a remote staging URL.

This recipe walks through the GitHub Actions workflow shipped at
[`docs/ci/github-actions.yml`](../ci/github-actions.yml). The GitLab
([`gitlab-ci.yml`](../ci/gitlab-ci.yml)) and Bitbucket
([`bitbucket-pipelines.yml`](../ci/bitbucket-pipelines.yml)) recipes
follow the same shape — read this once, then crib the right file for
your platform.

## Why run the collection in CI?

- **Catch breaking changes before merge.** A renamed route, a removed
  query param, or a changed response shape fails the pipeline the same
  way a failing PHPUnit test does — no manual "did anyone test this?"
  step.
- **One source of truth.** The same collection your devs use locally
  in `/postman` runs in CI. No duplicate `tests/Feature/*` rewrites
  of the same flows.
- **JUnit reports** plug into every major CI platform's native test-
  summary UI (GitHub Actions, GitLab MR widget, Bitbucket pipeline
  results) so failures are visible without digging through logs.

## Requirements

- PHP ^8.2, Laravel ^11.0 || ^12.0.
- `hazem-hammad/postman-clone` installed (`composer require`).
- A committed Postman v2.1 collection JSON file.
- A `ci` environment defined in `config/postman-clone.php` whose secret
  values read from environment variables — never hard-code tokens.
- `POSTMAN_CLONE_STORAGE_DRIVER=memory` set in the CI job so run
  history is held in-process instead of written to SQLite. The
  default (`database`) is the right call locally but pure noise in
  ephemeral CI containers.

## Walk-through: GitHub Actions

The full file is in [`docs/ci/github-actions.yml`](../ci/github-actions.yml).
Key sections:

### 1. Trigger

```yaml
on:
  push:
    branches: [main]
  pull_request:
```

Runs on every push to `main` (post-merge sanity check) and every PR
(blocking check before merge).

### 2. PHP setup + composer install

```yaml
- uses: shivammathur/setup-php@v2
  with:
    php-version: '8.3'
    tools: composer:v2

- run: composer install --no-progress --no-interaction --prefer-dist
```

`shivammathur/setup-php@v2` is the de-facto standard PHP setup action.
PHP 8.3 is the recommended floor — the package supports `^8.2`, but
new Laravel apps default to 8.3+.

### 3. Run the collection

```yaml
env:
  POSTMAN_CLONE_STORAGE_DRIVER: memory

- run: |
    php artisan postman-clone:run \
      collections/api.postman_collection.json \
      --env=ci \
      --report=junit:report.xml \
      --bail
```

What each flag does:
- `collections/api.postman_collection.json` — path to the collection
  (or a registry id like `cfg:0` if the path is in
  `config/postman-clone.php`).
- `--env=ci` — load the `ci` environment from
  `config/postman-clone.php`. Required if any request uses
  `{{var}}` substitution.
- `--report=junit:report.xml` — emit a JUnit XML report at that path.
  The flag is repeatable: `--report=junit:report.xml --report=json:report.json`
  writes both formats.
- `--bail` — stop on the first failed request. Drop this if you want
  the whole collection to run and aggregate every failure (slower but
  more useful when triaging).

### 4. Publish the report

```yaml
- uses: actions/upload-artifact@v4
  with:
    name: postman-clone-report
    path: report.xml

- uses: dorny/test-reporter@v1
  with:
    path: report.xml
    reporter: java-junit
```

The artifact is the raw XML (downloadable from the run page).
`dorny/test-reporter` parses the same file and surfaces each request
as a checkbox in the PR "Checks" tab — green for pass, red with the
assertion message for fail.

Both steps use `if: always()` so the report still publishes when the
collection failed (which is the case you most need it).

## Tips

### Exit codes

`postman-clone:run` follows a strict three-state contract:

| Exit | Meaning |
|---|---|
| `0` | Every request passed every assertion. |
| `1` | One or more requests failed (or asserted false). |
| `2` | Infrastructure error — bad collection path, malformed `--report` flag, missing `--data` file, etc. |

CI platforms treat any non-zero exit as a failed job, but the
distinction matters when scripting: `exit 1` is "your API changed",
`exit 2` is "your pipeline configuration is wrong".

### Multiple report formats

Stack `--report` flags to emit both human-readable JSON (for
post-mortems) and the JUnit XML the platform wants:

```bash
php artisan postman-clone:run collections/api.postman_collection.json \
  --env=ci \
  --report=junit:report.xml \
  --report=json:report.json
```

### Filtering

Run a subset of the collection by name substring:

```bash
php artisan postman-clone:run collections/api.postman_collection.json \
  --env=ci \
  --filter=name:Auth \
  --report=junit:report.xml
```

Tag-based filtering (`--filter=tag:smoke`) is reserved for the v0.4.7
follow-up — wire it once the backlog item lands.

### Parameterised runs (data files)

For the same request body permuted across N input rows, point
`--data` at a CSV or JSON file. Each row drives one iteration with
its columns injected as transient variables. See `postman-clone:run --help`
for the full flag list.

### Persisting CI runs locally

`--persist` opts back into the configured database driver. Useful for
local debugging where you want the SPA at `/postman` to show the CLI
run afterwards. **Don't** set it in CI — every pipeline tick would
grow the history table.
