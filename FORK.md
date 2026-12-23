# Fork ledger

Every difference from upstream is listed here with its intent. When a sync conflicts, resolve it so that the intent still holds. The exact lines do not matter.

## How the fork is put together

- `trunk` contains core `trunk`, with Gutenberg `trunk` at `gutenberg/`.
- Each sync adds upstream as one snapshot commit, without its history. The commit's `Upstream-core` or `Upstream-gutenberg` trailer names the upstream commit it was made from. For blame and history, run `tools/slopfork/sync.sh` or fetch the `core` and `gutenberg` remotes, then use `git log core/trunk -- <path>` or `git log gutenberg/trunk -- <path>`.
- `npm run build:dev` builds `gutenberg/` when it changed, then copies the result into `src/`.
- PHP belongs in `src/`. Do not add features to `gutenberg/lib/`: that code only runs in the Gutenberg plugin, which the fork does not use. The exceptions are `theme.json` and `theme-i18n.json`, which the build copies to `src/wp-includes/`.
- Do not edit upstream changelogs (`gutenberg/**/CHANGELOG.md`, `gutenberg/backport-changelog/`). They conflict more than any other file.

## Sync

`tools/slopfork/sync.sh` merges both upstreams into a `sync/<date>` branch. It runs every night in `.github/workflows/slopfork-sync.yml`, and also works locally. When it exits with 2, a merge needs a decision:

1. Read the entry below for each feature that touches the conflicting files.
2. Keep upstream's change, and adapt the fork's change to it.
3. If upstream shipped the same feature, take upstream's version and delete the entry and the fork's code.
4. Run `git add` and `git commit --no-edit`, then run the script again.

Never fix a conflict by dropping an upstream change, and never skip or delete a test to make a sync pass.

Core reads PHP from `src/`, but Gutenberg ships some PHP in `gutenberg/lib/` before core has it. Until that PHP is ported to `src/`, the matching JavaScript may do nothing or fail. `gutenberg/backport-changelog/` links each change to its core pull request.

## Upstream

Never open pull requests, issues, or comments upstream automatically. To propose something from here, a person writes it up, opens it, and answers the review.

Never push upstream's own commits, and never link to an upstream pull request or issue from a commit message, pull request, or issue here. GitHub adds a "referenced" entry to the upstream page for each one. Links in files, like this one, are fine. Elsewhere, write the number in backticks: `gutenberg 12345`.

Squash each feature into one commit, so that it can be taken out again. These print one half of a feature as a patch that `git am -3` applies to a branch from the matching upstream `trunk`:

```bash
git format-patch -1 --stdout --relative=gutenberg <commit>         # For Gutenberg.
git format-patch -1 --stdout <commit> -- . ':(exclude)gutenberg'   # For core.
```

When the JavaScript needs new PHP, Gutenberg also wants that PHP in `lib/`, usually `lib/compat/wordpress-X.Y/`, because the plugin has to work on released versions of WordPress. The fork does not have that copy, so it is extra work.

## Infrastructure

| Difference | Intent | Where |
| --- | --- | --- |
| Gutenberg is built from source | Upstream downloads a build, which replaces `gutenberg/`. Here that is the source, so nothing may download into it. | `tools/slopfork/build-gutenberg.js`, `Gruntfile.js`, `package.json`, `tools/gutenberg/download.js` |
| Generated files are not tracked | Every build and every upstream Gutenberg update changes them. | `tools/slopfork/untracked-paths.txt`, `.gitignore` |
| Upstream workflows are removed | They target upstream's infrastructure. The fork has its own. | `tools/slopfork/untracked-paths.txt` |
| No `prepare` script in Gutenberg | It installs git hooks, and fails because `gutenberg/` is not a repository. | `gutenberg/package.json` |
| No core updates | WordPress.org would offer the official release as an update, which would replace the fork. | `src/wp-includes/slopfork.php`, `src/wp-settings.php` |

## Features

None yet. Add an entry with the intent, the files, and the tests that prove it works.
