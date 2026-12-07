# Repository guidance

## Project structure

- This repository is a PHP WordPress plugin. Runtime code is under `o3po/`, with shared classes in `o3po/includes/`; tests are under `tests/`.
- Follow the existing class and file organization. Include dependent PHP classes with `require_once` where the surrounding code does so, and keep reusable domain logic separate from presentation-specific shortcode code.
- Preserve WordPress behavior and conventions when changing routes, post metadata, hooks, templates, or transients. Check all relevant lifecycle paths when changing cached data.

## Validation

- Run `make lint` for PHP syntax checks and `make test` for the PHPUnit suite.
- For focused coverage, run PHPUnit with the repository bootstrap, for example: `phpunit --bootstrap tests/resources/bootstrap.php tests/O3PO_PeopleShortcodesTest.php`.
- `tests/resources/bootstrap.php` supplies WordPress test doubles. Keep test-only instrumentation explained at its declaration and verify that tests exercise the behavior it measures.
- Some publication metadata tests rely on external tools or environment details; inspect failure output before attributing test failures to a code change.

## Releases

- Before merging to `master`, the plugin header `Version:` in `o3po/o3po.php`, the `Stable tag:` in `readme.txt`, and the top `Changelog` entry in `readme.txt` must be consistent. The `Version Consistency` workflow enforces this for pull requests into `master`, and `deploy.yml` requires the pushed tag `vX.Y.Z` to match.
- Immutable release tag names can never be reused, even after deleting the release; double-check versions before tagging.

## API documentation

- Run `make docs` to download the pinned phpDocumentor PHAR from the official GitHub release, verify its SHA-256 checksum, and regenerate `docs/` from `o3po/`. The new site is staged and replaces the old output only after generation succeeds.
- When updating phpDocumentor, change the release version and matching SHA-256 checksum in `Makefile`; official PHAR downloads are available from the phpDocumentor GitHub Releases page.

## Security

- Follow web and WordPress plugin security best practices in all new and changed code.
- Escape all output at the point of output (`esc_html`, `esc_attr`, `esc_url`, `wp_kses`), including data from settings, post metadata, external services and error messages, to prevent cross-site scripting.
- Sanitize and validate all input (`$_POST`, `$_GET`, settings, data from external APIs) before use or storage, and cast numbers explicitly.
- Protect every state-changing request handler with a capability check (e.g. `current_user_can('manage_options')`) and a nonce (`check_admin_referer` / `wp_verify_nonce`), and use `wp_safe_redirect` for redirects.
- Never output secrets such as private keys or passwords to the browser, logs or error messages. Use `$wpdb->prepare` for SQL and `rawurlencode` when building URLs from variable parts.

## Changelog and version

- `README.md` is a symlink to `readme.txt`; edit only `readme.txt`, otherwise entries are written twice. Add changelog entries there and keep the `Stable tag` and the `Version:` header in `o3po/o3po.php` in sync.

## People and editor pages

- People records are read from settings through `O3PO_People` in `o3po/includes/people.php`. Keep shared data access and name/sort helpers there; shortcode rendering belongs in `O3PO_PeopleShortcodes`.
- Editor handled-paper lists use a per-editor transient in `o3po/includes/editor-pages.php`. Their refresh duration is an independent constant, currently 43,200 seconds; do not couple it to the configurable cited-by refresh setting.
- When changing handled-paper selection or cached values, preserve the corresponding invalidation behavior for publication saves, deletions, status changes, and handling-editor metadata changes.
- Route rewrite refreshes through `O3PO_RewriteRules` in `o3po/includes/class-o3po-rewrite-rules.php`: schedule soft refreshes for `wp_loaded` after endpoint and post-type registration; deactivation uses its centralized hard-flush method.
- Plugin-endpoint 404 recovery is deferred to a subsequent request and rate-limited; keep route detection aligned with configurable endpoint slugs and publication-type routes.

## Working from an existing branch on github.com

- When asked to start from, or build on, an existing branch (for example `develop`), the clone may contain only the default branch. Run `git fetch origin <branch>` and create your working branch from `FETCH_HEAD`, not from the default branch.
- If `report_progress` cannot push (for example an HTTP 403) or `create_pull_request` fails with "No commits between ..." because it compares the wrong branch, do not leave the changes only in the local clone: the user cannot see them. Create the new branch with the GitHub MCP `create_branch` tool (`from_branch` set to the requested base) and upload the changed files with `create_or_update_file` or `push_files`, passing the current blob SHA for existing files.
- Then tell the user the branch name and give a compare link (`https://github.com/<owner>/<repo>/compare/<base>...<branch>`) so they can open the PR against the requested base, or ask for permission if something blocks you.
