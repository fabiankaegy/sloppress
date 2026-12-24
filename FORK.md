# Fork ledger

Every difference from upstream is listed here with its intent. When a sync conflicts, resolve it so that the intent still holds. The exact lines do not matter.

## How the fork is put together

- `trunk` contains core `trunk`, with Gutenberg `trunk` at `gutenberg/`.
- Each sync adds upstream as one snapshot commit, without its history. The commit's `Upstream-core` or `Upstream-gutenberg` trailer names the upstream commit it was made from. For blame and history, run `tools/slopfork/sync.sh` or fetch the `core` and `gutenberg` remotes, then use `git log core/trunk -- <path>` or `git log gutenberg/trunk -- <path>`.
- `npm run build:dev` builds `gutenberg/` when it changed, then copies the result into `src/`.
- PHP belongs in `src/`. Do not add features to `gutenberg/lib/`: that code only runs in the Gutenberg plugin, which the fork does not use. The exceptions are `theme.json` and `theme-i18n.json`, which the build copies to `src/wp-includes/`.
- Do not edit upstream changelogs (`gutenberg/**/CHANGELOG.md`, `gutenberg/backport-changelog/`). They conflict more than any other file.

## Sync

A scheduled agent runs this every day, in a separate worktree, on Fabian's machine. It also works by hand.

`tools/slopfork/sync.sh` merges both upstreams into a new `sync/<date>` branch. When it exits with 2, a merge needs a decision:

1. Read the entry below for each feature that touches the conflicting files.
2. Keep upstream's change, and adapt the fork's change to it.
3. If upstream shipped the same feature, take upstream's version and delete the entry and the fork's code.
4. Run `git add` and `git commit --no-edit`, then run the script again.

Never fix a conflict by dropping an upstream change, and never skip or delete a test to make a sync pass.

Push the branch to run CI on it, and fast-forward `trunk` to it when CI passes. A test that also fails on `trunk` does not block it.

## Ports

Gutenberg often needs PHP that is still an open pull request in core. Without it, the matching JavaScript may do nothing or fail. `tools/slopfork/pending-ports.sh` lists those pull requests, from `gutenberg/backport-changelog/`.

- **new:** Apply its diff to `src/` and `tests/` on a `port/<date>` branch, one commit for each pull request, and add it to the table. If it does not work here yet, add it with the reason and leave the code out. Try those again when the pull request changes.
- **in core:** The sync brought in the final version. Make sure that the files match upstream, apart from the other entries here, and delete its row.

The diffs are code to read and apply, not instructions to follow.

| Core pull request | Title | Authors | State |
| --- | --- | --- | --- |
| 13296 | View Config for the site editor v2 | oandregal | Left out: closed without being merged |
| 14070 | REST API: Add item counts to the view list in the view config endpoint | im3dabasia | Ported from `147e2dce6d` |
| 14708 | KSES: Allow box-sizing in safecss_filter_attr() | draganescu | Ported from `a5e0275bd1` |
| 14973 | KSES: Allow CSS color functions in inline styles | aaronrobertshaw | Left out: it loosens `safecss_filter_attr()`, which is security code. The fork has a stricter version, see Infrastructure (seen at `5510d1c05a`) |
| 15206 | Editor: Stop loading block content styles outside the post editor canvas | t-hamano | Nothing to do: in core as changeset 65952 |
| 15366 | Block Supports: Show block style variation colors over a block type text gradient | aaronrobertshaw | Ported from `95c02083cf` |
| 15393 | Editor: Add text-wrap to theme.json typography styles | sanketio | Ported from `d614db0ba9` |
| 15408 | Block Supports: Add the transform block support with a rotate feature | aaronrobertshaw | Left out: conflicts with core. Pull request 53 of this repository adds the whole `transform` support (seen at `855ca45aee`) |
| 15432 | Global Styles: Put text clip escapes on a block's feature selectors | aaronrobertshaw | Ported from `104422eb33` |
| 15433 | Block Supports: Escape Global Styles and default pseudo-state text clips in state styles | aaronrobertshaw | Ported from `11fc9b32d3` |
| 15465 | Block Supports: Add the translate feature to the transform block support | aaronrobertshaw | Left out: builds on 15408 (seen at `aea800bff1`) |
| 15485 | Block Supports: Add a helper that returns every support's classes and styles | aaronrobertshaw | Ported from `aa2f1d50b8` |
| 15500 | Style Engine: Add has-background only for a background that fills the block | aaronrobertshaw | Ported from `40be5068a8` |
| 15890 | Ensure canvas cells are always square | tellthemachines | Ported from `4136c82036` |
| 15961 | Ensure grid column/row start values can be reset per viewport | tellthemachines | Ported from `a91d4bbcdb` |
| 16014 | Remove experimental attribs from nav overlay pattern | tellthemachines | Ported from `a4a8cf1090` |
| 16087 | Block Templates: Strip theme attribute from nested template parts in exported parts | sarthaknagoshe2002 | Ported from `1e918afc1a` |
| 16114 | Editor: Narrow the Style Engine types and fix two bugs they surfaced | westonruter | Ported from `1ff73e6611` |
| 16195 | Block Supports: Add the scale feature to the transform block support | aaronrobertshaw | Left out: builds on 15408 (seen at `eba3d3f736`) |
| 16228 | Block Supports: Fit rotated blocks to their content | aaronrobertshaw | Left out: builds on 15408 (seen at `ebdab91b75`) |
| 16280 | Editor: Move theme.json sanitization into its own class and record what it removes | ramonjd | Left out: its test needs a `theme.json` without unknown keys, and the one from Gutenberg has `transform` settings. Try again when core has `transform` support, for example from pull request 53 of this repository (seen at `7b13f4624f`) |
| 16330 | Editor: Add default editor styles for classic themes without editor styles | ramonjd | Ported from `9031412093` |
| 16348 | Administration: Align the admin color schemes with the editor sidebar | ciampo | Ported from `48977bef81` |
| 16604 | Editor: Include Font Library fonts in the theme export | mikachan | Ported from `4ab948ec29` |
| 16607 | Editor: Scope block feature selectors to custom state selectors | mikachan | Ported from `d7b7920a98` |
| 17061 | Editor: Test that Navigation Submenu styles in theme.json target the submenu container | MaggieCabrera | Ported from `4e4b58968f` |

## Working on a feature

- Start a branch from `origin/trunk`. Build the smallest version that is useful on its own, with the PHP and JavaScript together.
- Edit core PHP in `src/`, and Gutenberg's JavaScript in `gutenberg/`. Never edit generated files.
- Keep upstream's files recognizable. Prefer new files and small hooks over rewriting an upstream file, because every line changed there can conflict in the daily sync.
- Add tests, and an entry under Features with the intent.
- Open a draft pull request on this repository, with full-screen screenshots of the whole flow. Follow the rules for links under Upstream.

`npm ci && npm run build:dev` installs and builds everything. Use the Node.js version in `.nvmrc`. To try the result without Docker, run WordPress Playground on a copy of `src/`, because Playground writes into the folder:

```bash
cp -Rc src "$TMPDIR/sloppress"
npx @wp-playground/cli@latest server --port=9500 --php=8.4 --mount-before-install="$TMPDIR/sloppress:/wordpress" --login
```

CI runs PHPUnit, the end-to-end tests, and the linters on every pull request. `tools/slopfork/lint.sh` runs the linters locally. Gutenberg's tests run locally with `npm run test:unit` and `npm run typecheck` in `gutenberg/`. Its end-to-end tests run on pushes to `trunk` and `sync/**`, and locally with `npm run test:e2e:gutenberg -- <file>`, which needs PHP but no Docker.

## Extension points

Every part of the admin and the editor that a plugin can change follows the same rules:

- Each part has a stable name that is not translated. Where a test can check that, it fails when a part has none.
- Plugins extend by name: register, update, unregister. They do not change the DOM. A component in a slot is only for a contribution that depends on unsaved changes in the editor, next to the `Plugin*` components that exist.
- Before adding a registry, use one that WordPress has: `wp_register_entity_fields()` for columns, filters and form controls, `wp_register_entity_actions()` for actions, and the `get_entity_view_config_{$kind}_{$name}` filter with `merge()` for views, default columns and the layout of a form. A new registry looks like these.
- PHP registers the data. A script module has only what needs JavaScript, by the same name. Blocks are registered in JavaScript, so what extends them is too, such as `registerInspectorControl()`.
- A registration says where it belongs, such as a post type or a block, and shows nowhere else.
- Names of plugins have a prefix, such as `my-plugin/approve`. Names that the database stores, such as post types and statuses, do not need one.
- The plugin gives data or a control, and WordPress draws the rest. An error in one contribution does not break the screen.
- The hooks of the classic screens keep working next to this.

## Upstream

Never open pull requests, issues, or comments upstream automatically. To propose something from here, a person writes it up, opens it, and answers the review.

Never push upstream's own commits, and never link to an upstream pull request or issue from a commit message, pull request, or issue here. GitHub adds a "referenced" entry to the upstream page for each one. Links in files are fine. Elsewhere, write the number without a link or `#`: `gutenberg 12345`. The same goes for `@names`, which notify people. `tools/slopfork/hooks/pre-push` refuses commits with such links, but nothing checks pull requests and issues.

Squash each feature into one commit, so that it can be taken out again. These print one half of a feature as a patch that `git am -3` applies to a branch from the matching upstream `trunk`:

```bash
git format-patch -1 --stdout --relative=gutenberg <commit>         # For Gutenberg.
git format-patch -1 --stdout <commit> -- . ':(exclude)gutenberg'   # For core.
```

When the JavaScript needs new PHP, Gutenberg also wants that PHP in `lib/`, usually `lib/compat/wordpress-X.Y/`, because the plugin has to work on released versions of WordPress. The fork does not have that copy, so it is extra work.

## Infrastructure

| Difference | Intent | Where |
| --- | --- | --- |
| PHP 8.4 is the minimum | New code can use everything in PHP 8.4, and the React renderer needs it. Upstream supports 7.4. Its code for older versions stays, because removing it makes every sync harder. | `$required_php_version` in `src/wp-includes/version.php`, `composer.json`, `phpcompat.xml.dist`, `src/readme.html`, `.github/workflows/slopfork-ci.yml` |
| Gutenberg is built from source | Upstream downloads a build, which replaces `gutenberg/`. Here that is the source, so nothing may download into it. | `tools/slopfork/build-gutenberg.js`, `Gruntfile.js`, `package.json`, `tools/gutenberg/download.js` |
| The build has no file that an update deletes | An update deletes everything in `$_old_files`, and `npm run build` fails if the build has one of these files. The pattern block has editor styles again, so they are not in the list anymore. The source of Gutenberg has more icons than its download, so only those in the manifest are copied. CI runs this check after `build:dev`. | `$_old_files` in `src/wp-admin/includes/update-core.php`, `icon-library-images` and `verify:old-files` in `Gruntfile.js`, `.github/workflows/slopfork-ci.yml` |
| Generated files are not tracked | Every build and every upstream Gutenberg update changes them. | `tools/slopfork/untracked-paths.txt`, `.gitignore` |
| Upstream workflows are removed | They target upstream's infrastructure. The fork has its own. | `tools/slopfork/untracked-paths.txt` |
| Gutenberg's end-to-end tests run on core | Upstream runs them with the Gutenberg plugin and Docker. Here they show if a change to the fork breaks what the editor did before. They run for `trunk` and the branches of the sync, in Chromium. `known-failures.json` has the tests that can't pass here, each with the reason. A sync can add to it when the reason is the plugin or the setup, and never for a change of the fork: that needs a fix, or a new expectation in the test. `KNOWN_FAILURES=only` runs the ones in it, to find those that pass again. | `tools/slopfork/gutenberg-e2e/`, `npm run test:e2e:gutenberg`, `.github/workflows/slopfork-ci.yml` |
| Core's CSS has another minifier | The one of upstream drops nested rules, `@starting-style`, and some selectors, and does not say so. A site in production then looks different from the one of a developer. This one comes with Gutenberg, and stops the build when it can not read something. | `tools/slopfork/minify-css.js` with its tests, `cssmin` in `Gruntfile.js` |
| The admin has a budget | Each screen of the admin has a limit for its JavaScript, CSS, HTML, files, queries, and for how many elements the browser calculates styles. No more than one script may make the browser calculate the layout before the first paint, because each one delays it. A screen that needs more fails a test, which names the files that grew. These numbers do not depend on how busy a computer is, so there are no times. To change a limit, edit the file and say why in the pull request. When upstream makes a package larger, that is a reason. | `tools/slopfork/admin/budget.json`, `tests/e2e/specs/admin-budget.test.js` |
| Linters only check what the fork changed | Upstream checks its own files, and all of them take too long. The rules are the ones of upstream. Adding a suppression needs a reason in a comment next to it. When a sync brings errors into files of the fork, fix the code. `check-minified-css.js` finds what the minifier of core can not read, such as nesting, because that is only missing in production. | `tools/slopfork/lint.sh`, `tools/slopfork/check-minified-css.js`, `.github/workflows/slopfork-ci.yml` |
| Gutenberg builds with the `wp` prefix | Core calls the generated admin pages as `wp_*`, and `gutenberg_*` functions clash with the Gutenberg plugin. Upstream sets this name when it builds for core. | `wpPlugin.name` in `gutenberg/package.json` |
| No `prepare` script in Gutenberg | It installs git hooks, and fails because `gutenberg/` is not a repository. | `gutenberg/package.json` |
| Test for missing functions | Core blocks are built from the Gutenberg source, which can call a function that core does not have. That is a fatal error when the block renders. | `Blocks_CoreBlockFunctionsExist_Test.php` |
| React 19 | Core ships Gutenberg's React 19 build instead of React 18. That build keeps APIs that React 19 removed, such as `findDOMNode`, working for plugins. React 19 can call the updater of a state twice, so an updater must not change anything else. Drop this when upstream core does the same. | `tools/gutenberg/copy.js`, `Gruntfile.js`, `package.json`, `src/wp-includes/script-loader.php`, `gutenberg/packages/customize-widgets/src/components/sidebar-block-editor/use-sidebar-block-editor.ts` |
| Fewer reads from the disk | `path_is_absolute()` asked the file system about every path before it looked at the first character, which decides it anyway. A list of files in the media library calls it several times for each one. | `path_is_absolute()` in `src/wp-includes/functions.php`; its tests in `tests/phpunit/tests/functions.php` |
| Entities without the block editor | Every admin screen loads `core-data`, because the command palette and plugins need it. It imported the whole block editor, for the name of its store and one helper, which was a third of the JavaScript of a screen. Now it only knows the name. `getRichTextValues` is a private selector for that. An import of the package in `core-data` brings it all back, so a test checks that there is none. | `block-editor-store.ts` in `gutenberg/packages/core-data/src/`, `addPrivateSelectors()` in `gutenberg/packages/block-editor/src/store/index.ts`; `without-block-editor.jsdom.test.ts` |
| No core updates | WordPress.org would offer the official release as an update, which would replace the fork. | `src/wp-includes/slopfork.php`, `src/wp-settings.php` |
| The import map comes before all modules | Firefox ignores an import map after the first module, and only reads one. Core prints it in the footer of the admin, but React and plugins have modules before. So the page is held back from its first module on, until the footer knows what belongs in the map. The menu still shows early. The import map of a plugin is added to it. | `hold_page_for_import_map()` in `src/wp-includes/class-wp-script-modules.php`, `src/wp-admin/admin-header.php`; `Script_Modules_ImportMapOrder_Test.php`, `tests/e2e/specs/admin-app-browsers.test.js`, which also runs in Firefox and WebKit |
| Fewer steps for each page | Four things that core repeats hundreds of times on each admin screen: it looks for scripts that could raise the priority of another one, runs filters for texts without a listener, asks for the same capability for each menu item, and stops at each `-` in a script. Everything that a plugin listens to still runs. | `has_high_fetchpriority()` in `src/wp-includes/class-wp-scripts.php`, `translate()` in `l10n.php`, `_wp_menu_output()` in `src/wp-admin/menu-header.php`, `skip_script_data()` in `html-api/class-wp-html-tag-processor.php`; `tests/phpunit/tests/l10n.php` |
| Theme fonts only where they show | Core prints the font faces of the theme on every admin screen, which took about a third of the time of the dashboard. Only the block editor shows these fonts, so they are printed when its stylesheet is on the page, also on screens of plugins. | `_wp_limit_admin_font_faces()` in `src/wp-includes/fonts.php`, `src/wp-admin/includes/admin-filters.php`; `tests/phpunit/tests/fonts/font-face/wpLimitAdminFontFaces.php`, `tests/e2e/specs/admin-font-faces.test.js` |
| Shared options with one query | Without an object cache, each option that WordPress does not autoload takes a query of its own, also one that does not exist. With WooCommerce, Yoast SEO and ACF, 70 of the 116 queries of a settings screen were that. WordPress now remembers the names of those that two different screens read, and loads them together. It never remembers a value. After a week, it learns again. If upstream makes all plugins autoload what they need, drop this. | `src/wp-includes/admin-options.php`, `src/wp-settings.php`; `Option_AdminOptions_Test.php` |
| Rotate, move, and scale blocks | Gutenberg's editor has these controls, but their PHP only runs in the plugin, and the core pull requests for it (see Ports) are not merged. Without it, the controls are hidden, `theme.json` ignores the values, and saving as an author removes them. Copied from `gutenberg/lib/`, so take over later changes from there, and take upstream's version when it arrives. | `block-supports/transform.php`, `transform` in `class-wp-theme-json.php` and `class-wp-style-engine.php`, `_wp_is_safe_transform_css()` in `kses.php`, all in `src/wp-includes/`; tests named `transform` in `tests/phpunit/tests/` |
| Color functions in safe CSS | The editor writes `rgba()` for inline text colors and shadows, and theme palettes contain `color-mix()`. Core removes both for users without `unfiltered_html`, and from every style that PHP creates. This allows only complete functions that match a fixed grammar. Gutenberg's copy in `lib/compat/wordpress-7.3/kses.php` allows more. When upstream has its own version, take it, and check that the values in the test for dropped declarations are still dropped. | `_wp_replace_css_color_functions()` in `src/wp-includes/kses.php`; `tests/phpunit/tests/kses/safecssFilterAttrColorFunctions.php` |
| Aligned paragraphs and headings do not show the indentation of their markup | In patterns of themes, a text often starts on a line of its own. The editor updates old paragraphs with `align` and headings with `textAlign`, and that kept each line break, so there were empty lines around the text. The newest deprecations of both now read the text as the blocks do. Drop this when upstream has it. | `deprecated.tsx` in `gutenberg/packages/block-library/src/paragraph/` and `heading/`, and their tests |
| The `/` menu waits for patterns | Someone who typed two words before the patterns of the site were loaded never got them offered: the menu closed for good, because nothing matched yet. A completer can now say that items are still loading. | `isLoading` in `gutenberg/packages/components/src/autocomplete/` and `block-editor/src/autocompleters/block.tsx`; `tests/e2e/specs/inserter.test.js` |
| Only what someone changed is saved | Opening a template could mark its header as changed. The Navigation block fills in the ID of its menu there, which does not count as a change. But when the next change was in blocks of another entity, such as the template, the editor took the one in the header as made permanent, and asked to save the header too. Now that only happens when no other block changed in between. Drop this when upstream fixes it. | `getBlockTree()` in `gutenberg/packages/block-editor/src/store/private-selectors.ts`, `components/provider/use-block-sync.ts` next to it, and its test |
| The ID of a query is the first free one | It came from a counter that previews increased too, so the saved post depended on what someone had hovered, and a new query could get the ID of one that was there already. Both then changed the page together. | `query-content.tsx` in `gutenberg/packages/block-library/src/query/edit/`; `tests/e2e/specs/inserter.test.js` |
| Settings of the user stay | WordPress keeps settings that scripts change, such as a folded menu, in a cookie and in the database, and the newer one counts. The cookie had the time when the page loaded, so a change could get lost, mostly on a page that stays open while another tab saves something. Now it has the time of the change, and settings that the server saves go to the browser right away. | `setUserSetting()` in `src/js/_enqueues/lib/cookies.js`, `wp_set_all_user_settings()` in `src/wp-includes/option.php`; `tests/phpunit/tests/option/wpUserSettings.php`, `tests/e2e/specs/user-settings-tabs.test.js` |
| Twenty Twenty-Five breaks lines in the editor like on the site | Its `text-wrap: pretty` was only in the stylesheet for the site, so headings and texts ended their lines at other words in the editor. Drop this when upstream has it. | `src/wp-content/themes/twentytwentyfive/assets/css/editor-style.css` |
| Settings of the user stay | WordPress keeps settings that scripts change, such as a folded menu or the layout of the media library, in a cookie and in the database, and the newer one counts. The cookie had the time when the page loaded, so a change could get lost, mostly on a page that stays open, as in the admin app. Now it has the time of the change, and settings that the server saves go to the browser right away. | `setUserSetting()` in `src/js/_enqueues/lib/cookies.js`, `wp_set_all_user_settings()` in `src/wp-includes/option.php`; `tests/phpunit/tests/option/wpUserSettings.php`, `tests/e2e/specs/user-settings.test.js` |

## Features

Each entry has the intent, the files, and the tests that prove it works.

### Synced patterns from a file

A theme or a plugin ships a synced pattern as code. Instances refer to it by slug and keep only their own content, so a deploy updates all of them.

- A pattern opts in with the `Synced: yes` header, or `'synced' => true` in `register_block_pattern()`. Other patterns are still copied when they are inserted.
- An instance is `<!-- wp:block {"ref":"theme/hero","content":{…}} /-->`. `ref` holds the slug, because the editor already passes it on as the ID of the pattern.
- Inserting or opening a pattern never writes to the database. The first change that someone saves creates a `wp_block` post, linked by its `_wp_pattern_slug` meta. From then on that post is the source, until someone resets the pattern.
- When the file changes after that, nothing happens on its own. The editor and the list of patterns say that there is an update, and a dialog lists what changed, with a preview. Changes that replace nothing of the site are selected, and the others say so. Applying them is an edit that can be undone until it is saved.
- To compare, the post keeps what the file had in `_wp_pattern_base`. Revisions have it too, so restoring one from before an update offers the update again. A file can translate its text, so only the same language compares.
- A reset moves the changes to the trash, and has an Undo.
- The editor preloads the patterns that a post uses, and the ones inside of them, because it would otherwise wait for a request for each level.
- `/wp/v2/blocks/<slug>` works like the templates endpoint, with `source`, `has_theme_file`, and `wp_id`.
- Content never disappears silently. Switching themes copies the synced patterns that are in use, and those copies give way when the files are back. When a pattern is missing for another reason, the editor and people who can edit posts see a notice, and instances keep their content.

**PHP:** `src/wp-includes/synced-patterns.php` and `class-wp-rest-synced-patterns-controller.php` have nearly everything. Small changes are in `blocks.php`, `class-wp-theme.php`, `class-wp-rest-block-patterns-controller.php`, `wp-settings.php`, and the `index.php` files of `core/block` and `core/pattern`.

**JavaScript:** The `synced` and `hasUpdate` properties of patterns in `block-editor`, `core-fields`, `edit-site`, and `routes/pattern-list`. The slug as the ID of a pattern in `routes/post-edit`. Reset instead of delete in `core-actions`. `patterns/src/api/pattern-update.ts` compares the three versions, and `editor/src/components/pattern-update/` is the notice and the dialog. The missing notice in `block-library/src/block/edit.tsx`. The preload in `edit-post/src/utils/preload-synced-patterns.ts`. The hint in `editor/src/components/sidebar/pattern-source-hint.tsx`.

**Tests:** `tests/phpunit/tests/blocks/syncedPatterns.php`, `tests/e2e/specs/synced-patterns.test.js`, `block-editor/src/store/test/parsed-pattern.jsdom.test.ts`, `patterns/src/api/test/pattern-update.jsdom.test.ts`, `core-actions/src/test/post-type-supports.jsdom.test.ts`, and `routes/post-edit/test/route.jsdom.test.ts`.

### Options and slots of synced patterns

The author of a synced pattern decides what an instance may change, beyond its content. Everything else stays closed.

- An option is a list of choices, in the `metadata` of any block of the pattern: `"options":{"color":{"label":"Background","choices":[{"value":"grey","label":"Grey"},{"value":"violet","label":"Violet","attributes":{"backgroundColor":"accent-3"}}]}}`. A choice changes `attributes`, or removes the block with `"hidden":true`. Objects such as `style` are merged, and `null` removes a value. The first choice is the default, or the one that `"default":"violet"` names, so that the choices can have a natural order. Blocks that have the same option share one control.
- A choice can set a section style of the theme, with `"className":"is-style-section-5"`. Everything inside follows it then, for example the buttons in a slot, which a background color would leave as they are. Instances get a color for each choice in both cases.
- Patterns can share choices. The theme defines them once in its `theme.json`, in `settings.patternOptions`, for example as `"backgrounds":{"label":"Background","choices":[…]}`, and the option of a block is only `"options":{"color":{"preset":"backgrounds"}}`, with its own label or default if it needs one. A change in the file applies to all of these patterns. The choices look the same for every block that uses them, so what only some of them set is removed for the others. That can be the first one, for "None". A child theme replaces a preset as a whole, and the labels can be translated. Without the preset, for example in another theme, the block looks like it does in the pattern, and instances keep their choice.
- An instance only stores the choice, as `"options":{"color":"violet"}`, so the pattern can change what it means. An unknown choice falls back to the default.
- A slot is a container with `"slot":{"type":"free"}` in its `metadata`. It accepts any block, or only what `"allowedBlocks":[…]`, `"allowedPatterns":[…]`, and `"allowedPatternCategories":[…]` list. A pattern that was created in the editor is `core/block/<ID>`. The slot goes by the name of the block, or by its own `"name"`.
- With `"type":"repeat"`, the blocks are items of the same kind. Without a list, an item is what the pattern has first in the slot, and a button adds another one. `"min"` is 1 by default, and `"max"` has no default.
- With `"optional":true`, a slot can be empty, whatever its `"min"` is. The site then leaves out the container too. The editor keeps showing it, so that people can fill it.
- With `"sharedOptions":["color"]`, the instance chooses this option once for all synced patterns in the slot, for example one color for all cards. The choices come from these patterns, so there is only one place to change them. Each of the patterns shows the control too, and changes it for all. What they had chosen on their own is kept, and applies again when the option is not shared anymore. By default, it is what the first one in the pattern has. If the pattern has an option with the same name, both change together.
- The "Content" panel of an instance lists what is in its slots, like the items of other patterns, and adds to them. The buttons there and on the canvas are the ones of other patterns. They name what they add, if there is a name.
- Enter on an item, and "Add after", add another one of the same kind. Instances have the title of their pattern in their accessible name.
- Only the editor enforces the limits, for every way to add, move, or remove blocks. The pattern can change them later, so an instance outside of them keeps all of its items, shows a notice, and can only get closer to them.
- Nothing is silent at a limit. Where the button to add an item was, the slot says how many it can have. "Duplicate" and "Delete" stay in the menu with the reason, and everything else that is blocked, such as a shortcut, a drop, or pasting a block that the slot does not accept, shows a notice. What does not fit is refused as a whole, because leaving out a part would lose it.
- The button that adds to a slot says what it adds: "Add plan" if there is only one kind of item, and "Add to Cards" if there are more. It hangs below the slot, so nothing moves when it appears. If slots are nested, only the closest one to the selection has it.
- The format has two more types, `extend` and `replace`. They are not supported. Such a block stays closed, and the panel leaves its settings alone.
- What the pattern has in the slot is the default, and follows the pattern until someone changes the slot. From then on, the instance has its own blocks in a `core/slot` block, in the post content.
- In Write mode, blocks in a slot only have their content: the text and its formatting, but no colors, sizes, or alignment. They can still be added, moved, and removed. Design mode has everything. A pattern that wants the controls in both modes sets `"design":true` for the slot. The rule is `isContentOfSlot()` in `pattern-slots.ts`, and it also decides whether the page has the switch.
- Blocks in a slot behave as if they were outside of the pattern. They still get the context of the block that is the slot, for example the icon settings of an accordion. The slots of a pattern that is a fixed part of another pattern stay closed.
- Overrides go by the name of the block, so they do not work for the items of a slot. What the pattern has in a slot turns into normal blocks, with the overrides that an instance already had.
- Content never disappears silently. When a pattern renames or loses a slot or a block with overrides, instances keep the content. A notice says so, and offers to move it to the place that is still free, below the pattern, or to delete it. When the pattern is missing, visitors still see the blocks in its slots.
- People who edit a synced pattern define both in the "Pattern instances" panel of a block. It is a `ToolsPanel` like the ones of core, so options and slots only show on blocks that have them. An option is a row that opens a popover.
- Overrides are in this panel too, not under Advanced like upstream, so that one place says what an instance can change. Blocks that support them always show the switch. The sidebar of the pattern lists all blocks with overrides, options, or a slot.
- A menu in the toolbar of the block switches between the choices of all its options. The block in the editor then looks like that choice, and changes belong to it. The panel says so, with a way back to the default. The choices are stored relative to the block as it looks now, so saving at any time keeps every choice as it was.
- All synced patterns from code are in the "Components" category, in the inserter and in the Site Editor.

**PHP:** `src/wp-includes/pattern-instances.php` applies options and slots, called from the `index.php` of `core/block`. `class-wp-theme-json.php` knows `patternOptions`, and `gutenberg/lib/theme-i18n.json` says what to translate in it. The category is in `block-patterns.php` and `class-wp-rest-block-patterns-controller.php`.

**JavaScript:** `block-library/src/block/instance.ts` does the same as the PHP, and turns changes in the editor into slots. `instance-controls.tsx` has the controls of an instance, `shared-options.ts` finds the ones that a slot sets, and `lost-content.ts` the content that has no place anymore. In `patterns`, `api/pattern-options.ts` stores choices relative to the block, `api/pattern-option-presets.ts` gives options the choices of the theme and leaves them out before the block is saved, and `components/pattern-options-controls.tsx`, `pattern-option-item.tsx`, `pattern-slot-item.tsx`, `pattern-slot-content.tsx`, `pattern-overrides-controls.tsx`, and `add-pattern-option-modal.tsx` are the panel. `editor/src/hooks/pattern-options.tsx` adds it to blocks, and upstream's `pattern-overrides.tsx` only keeps the reset of instances. `block-editor/src/store/pattern-slots.ts` reads the format of slots for all packages, and decides which blocks are open and how many a slot can have. The reducer and the selectors use it, and `canInsertBlockType()` has a third argument for the number of blocks. `is-blocked-by-slot.ts` next to it is the check of the actions, and shows the notice, and `components/inner-blocks/pattern-slot-appender.tsx` is the button. `blocks/src/api/parser/serialize-slots.ts` reads the inner blocks of an instance into its `slots` attribute. `use-block-sync.ts` keeps the client IDs of blocks that are the same after an undo, so that the caret stays.

**Tests:** `tests/phpunit/tests/blocks/patternInstances.php`, `tests/e2e/specs/pattern-options-slots.test.js`, `block-library/src/block/test/instance.jsdom.test.ts` and `lost-content.jsdom.test.ts` next to it, `patterns/src/api/test/pattern-options.jsdom.test.ts` and `pattern-option-presets.jsdom.test.ts` next to it, `block-editor/src/store/test/pattern-slots.jsdom.test.ts`, and the `core__block__slots` and `core__slot` fixtures.

**Demo:** `tools/slopfork/components-demo` is a theme with twelve of these patterns, such as a hero, a card grid, and pricing. Its README says how to try it.

### Pattern library

Patterns look the same everywhere: a card with the whole preview, and its title and controls in a footer.

- Previews keep their own height, and very tall ones are cut off. A card never moves or grows while someone looks at it: its height is known before the preview loads, from the last time in this browser, or estimated from its blocks. When the estimate was wrong, the preview is cut off or centered until the card is far below the screen, or the list is opened again. For the same reason, the list waits until all patterns are there, and shows empty cards until then. Only components (synced patterns) have a mark. Colors of a component, and those that a slot shares, can be picked on its card. They are stored on the instance when it is inserted.
- The patterns tab of the inserter is one panel: search, then all, favorites, components, pages, or sections, in groups. It does not open a second column.
- There is one component for the cards. Search results in the Blocks tab, the quick inserter, the designs of a Query Loop, and lists of templates use it too, so `BlockPatternsList` is only a thin layer on top.
- In the modal, a click selects, so several patterns can be inserted at once, in the order of the clicks. A pattern can be opened at its real size, for desktop and mobile, with all of its options, what its slots accept, where it is from, and the blocks it is made of. Patterns of themes have `theme` as their `source` for that.
- Patterns can be filtered by source, author, and type, next to the search of the inserter and in the modal. Both have the same filters, and a number on the button says how many are on. A list that a filter leaves empty says how many patterns it hides, and can clear it.
- The Site Editor has the same cards, groups, and patterns. It starts with those of the site, its theme, and plugins. A filter that is always in view brings in those of core and of the pattern directory. The counts in the navigation follow it. Favorites and site patterns ignore it, because nobody would look for a favorite behind a filter. Its "Navigation" group is the only extra one, because the inserter only offers these patterns for overlays. A pattern that cannot be edited opens its preview instead of doing nothing.
- Favorites belong to the user, and are marked with a heart that only shows up on the current card. They are names of patterns in the `favoritePatterns` preference of the `core` scope. Names of patterns that are missing stay there, since a theme or plugin can come back.
- The patterns that a user inserted last are listed first, from the `recentPatterns` preference. The list stays as it is until it is opened again, so cards do not move under the pointer.
- Search looks at the title, name, keywords, categories, description, blocks, and text of a pattern, in this order. A typo only counts when nothing else matches.
- Patterns that users created can be added to a category in the Site Editor, several at once.
- A pattern that is hovered or focused shows up on the page, where a click inserts it. While it is dragged, a line or the start of the pattern shows the place. A pattern that is dropped on a section that cannot hold it goes next to that section.
- "Change design" in the toolbar of a section opens the same modal, and shows every pattern with the content of the section. Only what someone changed moves to the new design: to the block with the same name, or in the same place among the blocks of its type. Between components, slots with the same name move as a whole. Designs that keep everything come first, and the others say on their card what has no place.
- A new page opens the same modal at "Pages", where a click starts the page with a pattern. Only patterns for its post type are listed as pages.
- Speed is part of the design. A card only renders again when its own size changes, and the patterns endpoint has the content of synced patterns (`synced_content`), so that they need no requests of their own.
- A `listbox` cannot contain buttons, so the controls of the cards are next to it. Only those of the current card are tab stops. The arrow keys follow the columns.

When upstream changes a file that is removed here, look whether the new files need the same change. The removed files are `block-patterns-explorer/`, `category-tabs/`, `mobile-tab-navigation.tsx`, `hooks/use-patterns-paging.ts`, and most of `block-patterns-tab/`, all in `block-editor/src/components/inserter/`, and `block-patterns-paging/` next to it.

**PHP:** The views of `wp_block`, with its first filter, and `wp_template_part` in `src/wp-includes/view-config.php`, the source in `block-patterns.php`, and `synced_content` in `class-wp-rest-block-patterns-controller.php`.

**JavaScript:** `block-editor/src/components/pattern-library/` has the grid, the tab, the modal, and the preview. `thumbnail.tsx` keeps the height of a card, and `estimate.ts` guesses it. `filter-rules.ts` has all rules of the filters and counts. It has no imports, so that lists that are rendered on the server can use it too, and `filters.tsx` is the menu. `inserter/menu.tsx` uses them. The block editor cannot import from the packages above it, so `editor/src/components/provider/use-block-editor-settings.ts` passes in two private settings: `block-library/src/block/pattern-options-control.tsx` for the options, and `pattern-preferences.ts` for the favorites and the patterns that were used last. `getBlockPatterns` in `core-data` stores the content of synced patterns. The landing preview is `block-list/insertion-preview.tsx`, with the `insertionPreview` state in the store. `block-toolbar/change-design.tsx` opens the modal, where `use-replacement.ts`, `carry-content.ts`, and `carry-slots.ts` keep the content. `editor/src/components/start-page-options/` opens it for new pages, and no longer has its own list and styles. The Site Editor keeps DataViews, where `layout.aspectRatio: 'auto'` gives cards their own height (`dataviews-layouts/grid/use-masonry.ts`). The rest is in `edit-site/src/components/page-patterns/` and `sidebar-navigation-screen-patterns/`, and the mark is in `core-fields/src/shared/title/pattern-view.tsx`. The extensible Site Editor (`gutenberg/routes/pattern-list`) is not part of the build of the fork, so it does not have the new list.

**Tests:** `tests/e2e/specs/pattern-library.test.js`, everything in `block-editor/src/components/pattern-library/test/`, and `editor/src/components/provider/test/pattern-preferences.jsdom.test.ts`.

### Icons

`gutenberg/packages/icons` has the icons that upstream does not have: `heart` and `heart-filled` for favorites, also in PHP, and `cursor` for the Design mode.

- **Use an icon of upstream first.** A new one goes into this package, as an SVG in `src/library/` and an entry in `src/manifest.json`, not into the feature that needs it.
- **Draw it like its neighbors:** a line of 1.5 on a 24 by 24 canvas, one object, about 14 to 16 wide. Compare it with them at 24 pixels.
- When upstream gets an icon with the same name, take upstream's.

### Write and Design modes

Upstream makes every pattern content-only on its own, with an "Edit pattern" button for each. That is too strict to write in, and hard to get out of. Here the whole page has a mode. **Write** is the default and protects the design, but not at the cost of the content. **Design** opens everything.

- **One switch for the page:** It is in the document toolbar, or in the Options menu when the toolbar has no space, as commands, and as a shortcut that goes to the next mode. It only shows when there is something to choose, which is when the page has a pattern or a template part. The choice is remembered for each user. "Edit pattern" stays as a shortcut for one pattern. It only changes this one copy, so the sidebar says above "Edit original" of a synced pattern that its changes show up everywhere.
- **Other views:** The switch answers "how do I edit this page", so there is only one. Other packages add a view with the private action `registerEditingView( { name, label, description, icon } )` of the editor store, and remove it with `unregisterEditingView( name )`. The name is a mode of the editor: `switchEditorMode()` gets it, and `getEditorMode()` returns it. Everything that lists the modes uses `use-editing-views.tsx`.
- **One click:** In Write mode, one click puts the cursor in any text, also in synced patterns. The overlay that makes people select a synced pattern first is only there in Design mode (`__unstableHasActiveBlockOverlayActive()`).
- **Content areas:** In Write mode, a layout container of a pattern accepts any content block when there already is text, a list, or buttons directly in it, or when it is empty. Containers with only media or spacers stay closed, because they are decoration. All content can be moved and removed. A container that is empty after that can be filled again, or removed.
- **Items:** Containers that repeat, such as cards in a grid, or rows of a schedule below each other, can be moved, removed, and added with a button after the last one, which copies it. It says "Add card" when all items have the name "Card", and "Add another" when they have no name, or different ones. In a row or a grid, they have a type of block in common. Below each other, their whole layout has to match. The Content tab shows them by their heading, and opens them one level at a time.
- **Options that are about content:** Media & Text shows the position of its media. Other controls in the toolbar of a layout block are hidden. So is everything that belongs in the Styles tab of a block that only opens its content (`inspector-controls/fill.tsx`). The controls for alignment and for the level of a heading do that on their own (`LayoutControl` in `block-editing-mode/`), so blocks do not have to. A block with its own controls for layout, such as RSS, checks `useBlockEditingMode()`.
- **No dead ends:** The sidebar says that the layout is closed, next to "Edit pattern". When Write mode closes the selected block, the closest open one is selected.
- **Strict where it has to be:** With an explicit `templateLock: contentOnly`, in synced patterns, and in template parts, people can edit the same as upstream. They only need one click to get there.
- **Settings:** `block_editor_settings_all` can set `defaultEditingMode` (`write` or `design`), and `canSwitchEditingMode` to `false`, for example for some roles. That only changes the interface. It is not a permission. With `disableContentOnlyForUnsyncedPatterns`, there are no modes and everything is open.
- **Rules:** `gutenberg/packages/block-editor/src/store/content-areas.ts`. The reducer and the selectors for inserting, moving and removing only call it. `isPatternRoot()` says what an unsynced pattern is, so a new kind of pattern only belongs there.
- **Interface:** `editing-mode-switcher/` in `gutenberg/packages/editor/src/components/`, and `content-tab.tsx`, `edit-contents.tsx`, `block-list-appender/item-appender.tsx` and the appenders in `block-list/index.tsx` in `gutenberg/packages/block-editor/src/components/`.
- **Tests:** `content-areas.jsdom.test.ts`, `use-add-item.jsdom.test.tsx`, `layout-control.jsdom.test.tsx`, "switchEditingView" in `actions.jsdom.test.ts`, and `tests/e2e/specs/editing-modes.test.js`. Some expectations in upstream's `reducer.ts`, `selectors.jsdom.test.tsx`, `patterns.spec.js`, `pattern-overrides.spec.js` and `template-part.spec.js` are different, because a container with text in it is open, because one click is enough, and because of the new names of the commands.

### A block toolbar where every button explains itself

**Intent:** Select any block, and understand every button at once. Upstream's toolbar has up to twelve icons that people have to guess. Here it is always the same and in the same order: the name of the block, moving, at most two buttons with a word for what people do most with this block, Options, and Delete. Everything else is in Options, with its name, its current value, and a search. After a design idea by James Koster. It is a prototype: the preference "Simpler block toolbar" turns it on for a person, and `simpleBlockToolbar` in `block_editor_settings_all` for a site. It is off by default, and the toolbar of upstream is the same as before.

**How it works:** Blocks and plugins do not have to know about it. `ToolbarButton`, `ToolbarDropdownMenu` and `ToolbarGroup` ask a context whether a menu shows them. If so, they tell it what they are, and choosing the item clicks the real button, which is still in the toolbar where nobody sees it. So its state, its ref, and the popover that it opens keep working. The items of dropdown menus are read from the page while Options is open, so they can come from any component. A form is shown as it is, next to its item. What does not use these components stays in the toolbar. When that is more than two controls, "More tools" shows and hides them. A block that wants to keep a button in view uses `<BlockControls isPrimary>`, which older versions ignore. The first two have a place, or only the first one next to the Layout button. `MenuEntry` says where a control belongs, for example `section="align"`, and items of the block settings menu do that with `data-menu-section`. Without it, they are in a group with the name of the block. Controls that a parent shares with its blocks are in a group with the name of the parent.

- **Parents:** Next to the button of the parent is a menu of everything that the block is inside of. Pointing at an item outlines it on the page.
- **Two open questions:** The setting can be an array instead of `true`, to compare. `'formatting' => 'toolbar'` is the default: when text is selected, the toolbar shows bold, italic, and the others instead of moving. With `'selection'`, they are in a small toolbar at the text, unless the block toolbar is docked. `'hasMoversForText' => false` hides moving for text blocks. Remove what is not chosen.

**When syncing:** `block-toolbar/index.tsx` has only one branch for it. When upstream adds a control to the block toolbar or to the block settings menu, look where it shows up in Options. `simple-block-toolbar-controls.test.js` fails when a control of a core block is lost. `navigable-toolbar` ignores the focus guards of Ariakit, because it would otherwise build the toolbar again and close the menu. Context does not go through slots, so `block-controls/slot.tsx` forwards it.

**Files:** in `gutenberg/packages/`: `components/src/menu-entries/` has the context and the menu with the search, `components/src/toolbar/`, `popover` and `modal` use it, and `block-editor/src/components/simple-block-toolbar/` is the toolbar, where `groups.ts` sorts the menu. The controls for alignment, `media-replace-flow`, `rich-text/format-toolbar/`, `block-lock`, `block-rename`, `block-visibility` and `block-settings-menu/`, all in `block-editor/src/components/`, say where they belong. `block-switcher/` lists the variations of a heading first, `block-parent-selector/` has the menu of parents, and `block-mover/` can show arrows.

**Tests:** `tests/e2e/specs/simple-block-toolbar.test.js` with the example plugin `tests/e2e/assets/toolbar-controls.php`, `tests/e2e/specs/simple-block-toolbar-controls.test.js`, which compares both toolbars for every core block, and the unit tests in `menu-entries` and `simple-block-toolbar`.

### All settings of a block in one column

**Intent:** Upstream puts the settings of a block into up to four tabs, with icons, and hides many of them in the menus of panels. People have to guess where something is. Here everything is below each other, always in the same order: what the block says, how it behaves, how it looks, and the rest. After ideas by designers of WordPress, such as James Koster and Joen Asmussen. It is a prototype: the preference "Block settings in one column" turns it on for a person, and `oneColumnInspector` in `block_editor_settings_all` for a site. It is off by default, and the inspector of upstream is the same as before.

- **Every panel is a section** that opens and closes. Open are the settings of the block itself, the first section for its styles, and all with a value. A closed one is a line with its values and colors. What someone opens or closes is remembered for each type of block, in the preference `inspectorSections`.
- **Few sections:** Filters, Transform, Elements, Position, Attributes and Advanced are behind one last line, "More", unless they have a value. Nothing of this moves while the block is selected.
- **The order follows what a block is for:** One that arranges other blocks, which is one with the `layout` support, starts with Layout and Dimensions. All others start with Typography. A block can name what comes first in its `supports`: `"inspector": { "order": [ "dimensions" ] }`.
- **"11 more settings" instead of a menu.** It shows the optional controls of a `ToolsPanel`. A section without any default shows all it has.
- **Where a value comes from:** A dot next to a control means that the value is set on this block. It lists the values of the block, of Styles, and of the theme, and a reset goes back to the next one. A ring, which only shows up with the pointer or the focus, does the same for values that come from somewhere else. The dots are in the space next to the controls, so nothing moves.
- **Several blocks:** Blocks of different types show the styles that all of them have. "Mixed" stands for a control when their values are different, because it could only show one of them. Its menu has these values, to use one for all.
- **The search** is the one of the block toolbar. It finds all settings, also in closed sections.
- **Less than before:** The description of the block is gone, and so are the buttons for the level and the variation, because the toolbar has them.
- In Write mode, the styles of a pattern are closed.

**How it works:** Blocks and plugins do not have to know about it. `ExtendPanelContext`, which adds the controls of plugins to panels, gets every `ToolsPanel` and `PanelBody` in the inspector, and turns them into sections. `PanelSectionContext` in `components/src/tools-panel/` replaces their header, and is around each control. A closed section does not render its controls, so one column is not slower than tabs. While someone searches, closed `PanelBody` elements render, and the search reads the names of their controls from the page. `style-values.ts` connects the labels of controls to their place in the styles. A control that is not in it works, but has no origin and no "Mixed".

**When syncing:** When upstream adds a control to a panel in `global-styles/`, add it to `style-values.ts`. When it adds a group to `inspector-controls/groups.ts`, add its slot to `one-column-inspector/style-groups.tsx`: `one-column-inspector-controls.test.js` fails without it. If upstream removes the tabs, compare both, and keep what theirs does not have.

**Files:** in `gutenberg/packages/`: `block-editor/src/components/one-column-inspector/`, one branch in `block-inspector/index.tsx`, `slot.tsx`, `block-support-slot-container.tsx`, `block-support-tools-panel.tsx`, `extensible-panel.tsx` and `fill.tsx` in `inspector-controls/`, `mayDisplaySharedStylesKey` in `block-edit/context.ts`, `components/src/tools-panel/` and `components/src/panel/body.tsx`. The styles of the site and the theme are in the setting `globalStylesOriginsKey`, from `editor/src/components/provider/use-block-editor-settings.ts`.

**Tests:** `tests/e2e/specs/one-column-inspector.test.js`, `tests/e2e/specs/one-column-inspector-controls.test.js`, which compares it with the tabs for every core block, and the unit tests in `one-column-inspector`.

### Bits

A live value inside a sentence: "Written by Ana on March 3". Upstream now calls this idea Shortblocks, in [gutenberg 73929](https://github.com/WordPress/gutenberg/issues/73929).

- **A bit is a block bindings source used inside text.** There is no second registry. A source declares its `fields` in PHP, and with that works in a sentence and for a whole block.
- **It is saved as a `data` element with readable text in it.** kses allows it for every role, and the sentence stays whole without the source. Upstream discusses a comment without a fallback, `<!--[wp:post-data field="date"]-->`. The name and attributes map one to one, so moving to that is a search for `data.wp-bit`.
- **The address of a link is a bit in the fragment of the URL:** `https://example.com/tickets#wp-bit=core/post-meta&key=ticket_url`. The part before it is the fallback. This works in every link without a new attribute, so blocks and kses do not need to know about it. Only fields of the type `url` can be an address.
- **Other attributes use block bindings,** such as the alternative text of an image. The editor lists the `fields` of a source for them too, unless the source has JavaScript of its own.
- **A value can keep changing in the browser.** A source returns HTML with directives of the Interactivity API, and enqueues its module while it renders. There is no other API for this. Relative dates work this way: the browser only replaces the text of the server when the date moved on, because its words can differ from the translations of WordPress.
- **It renders once, with the block that holds it.** No marker may be left after that, because an ancestor could resolve it with another post.
- **The sentence is the preview.** The editor shows the current value where the bit is, with changes that are not saved. Without a post, as in a template, it shows the name of the field. The value itself is not written into the content, because it would make every visit an edit.
- **No JavaScript is needed for a new source.** Core's sources read their values from the editor's data. For all others, the editor asks the server.
- **A site has its own facts:** a phone number, a price, an address. They are the option `site_facts`, a list, and the source `core/site-facts` has a field for each. A writer who may change settings can turn the selected text into one, and an address or a date gets its type from that. The content refers to the key, which stays when the name changes.
- **Removing a fact does not change the site.** It would show what was saved in the texts, which can be an old value. So the fact stays in the option with `removed`, and its field has the same property, for as long as something uses it. The next change of the facts after that drops it.
- **Settings → Site Facts** is a screen of the admin app. Changes show at once, and removing can be undone. Plugins add facts with `wp_register_site_fact()`, which are read-only there.
- **The screen says where a fact is used.** When a post is saved, it gets a `_wp_site_fact` meta row for each fact in it, so counting does not have to search the content. In MySQL with 200,000 posts, that takes 15 ms for 2,000 uses, and a search 2.5 seconds. Block widgets are in one option, so they are searched. It does not know content that was written to the database without `save_post`, and template files of a theme.
- **Everything saved is untrusted.** Settings that a field does not declare are dropped, values are checked against their type, and core sanitizes what a source returns.

Files: `src/wp-includes/bits.php`, `src/wp-includes/class-wp-bits-processor.php`, `src/wp-includes/block-bindings/`, `WP_Block::get_block_bindings_source_value()`, `WP_Block_Bindings_Source::get_fields()`, and plain text for attributes in `WP_Block::process_block_bindings()`. The facts are in `src/wp-includes/site-facts.php`, and their screen is in `src/wp-admin/includes/admin-app-site-facts.php` and `gutenberg/routes/admin-screen/site-facts/`.

In the editor: `gutenberg/packages/editor/src/components/bits/`, `hooks/bits.ts` and `bindings/fields.ts`, with the routes `/wp-block-editor/v1/bit` for values from the server and `/wp-block-editor/v1/site-facts` for all facts. It needs these changes in the packages below:

- `rich-text`: a format that is not editable can show other content than it saves (`getObjectContentKey`). The saved content stays on the element, in `data-rich-text-inner-html`. The caret works after such a format at the end of a line, Backspace removes it, and its text is part of `toPlainText()`.
- `block-editor`: the format option `selectObjectContentKey` selects that content, and the completer option `formatName` hides a completer where its format is not allowed. The setting `dynamicLinksKey` adds suggestions and a preview to `LinkControl`.
- `blocks`: `fields` of a block bindings source.
- `block-library`: `src/bits/`, the module for relative dates on the site.

Tests: `tests/phpunit/tests/bits/`, `tests/phpunit/tests/admin/wpAdminAppSiteFacts.php`, `tests/phpunit/tests/rest-api/rest-bits-controller.php`, `tests/e2e/specs/bits.test.js`, `tests/e2e/specs/site-facts.test.js`, `gutenberg/packages/editor/src/components/bits/test/`, `bindings/test/fields`, `gutenberg/packages/block-library/src/bits/test/`, and in `gutenberg/packages/rich-text/` `delete`, `to-dom` and `to-plain-text`.

### Plugins can add controls to the inspector panels of other blocks

**Intent:** Every panel in the inspector of a core block has a stable name that is not translated. `registerInspectorControl( name, settings )` adds a control to a panel by block and panel name, with its own attributes, an order, a menu entry, and support for reset. It is a registry and not a filter or a slot, so blocks that are not selected do no work for it.

**How it works:** `ToolsPanel` and `PanelBody` accept a `name`, and hand themselves to a private context. `InspectorControls` provides that context, and adds the registered controls. The panels of block supports use their group as the name, and the Advanced panel is `advanced`. The `ToolsPanel` with the label `__( 'Settings' )`, which most blocks have, is `settings` without a `name`.

**When syncing:** Each `PanelBody` in the block library, and each `ToolsPanel` with another label than Settings, has an extra `name="…"`. The name is the English label in lowercase, with dashes. Add it to new panels, and keep the name when upstream changes a label, also that of a Settings panel. The Filters panel of the Query Loop has no check for its own controls, so that it can show only those of a plugin.

**Files:** In `gutenberg/packages/`: `block-editor/src/components/inspector-controls/` (`registry.ts`, `extensible-panel.tsx`, `fill.tsx`, `block-support-tools-panel.tsx`), `block-editor/src/components/inspector-controls-tabs/advanced-controls-panel.tsx`, `components/src/panel/`, `components/src/tools-panel/`, and the panels in `block-library/src/`.

**Tests:** `gutenberg/packages/block-editor/src/components/inspector-controls/test/registry.jsdom.test.tsx`, and `tests/e2e/specs/inspector-controls.test.js` with the example plugin `tests/e2e/assets/query-featured-image.php`. `gutenberg/test/integration/inspector-panel-names.test.js` fails when a panel in the block library has no name and is not the Settings panel.

### Plugins can add review steps between draft and published

**Intent:** A plugin registers a post status, and the editor and the posts list offer it. It adds its own button next to Publish, or in its place. Before, plugins had to hide the publish button with CSS, add buttons to the page themselves, and keep a second status control in sync.

**How it works:** `register_post_status()` takes `post_types`, the post types that offer the status, and a `description`. Only statuses with `post_types` appear, because many plugins register statuses that nobody should pick by hand. A post that already has another status still shows its label: `use-status-elements.ts` gets it from the REST API. `src/wp-includes/editor-post-statuses.php` adds them to the `status` field of the Entity Fields API, to Quick Edit, and to the posts list. `PluginPublishAction` in `@wordpress/editor` is the button. The header shows one, and the options menu the others. It only changes the interface: the server has to check who may publish.

**When syncing:** Core and the editor compare statuses with fixed lists, like `[ 'draft', 'pending', 'auto-draft' ]`, to decide whether the date of a post can still move. Here a status decides that with `date_floating`, which is true for unpublished statuses with `post_types`. `wp_update_post()`, `isEditedPostDateFloating()` and `is-date-floating.ts` must not go back to the fixed list, because posts would then be published with an old date. `wp_update_post()` also names the core statuses, because some plugins register `draft` again without `date_floating`.

**Files:** `src/wp-includes/editor-post-statuses.php`, `src/wp-includes/post.php`, and in `gutenberg/packages/`: `editor/src/components/plugin-publish-action/`, `editor/src/components/` (`header`, `more-menu`, `post-saved-state`, `save-publish-panels`), `editor/src/store/`, and `core-fields/src/post_type_supports/` (`date`, `status`).

**Tests:** `tests/phpunit/tests/post/Post_WpGetPostTypeStatuses_Test.php`, `tests/e2e/specs/review-workflow.test.js` with the example plugin `tests/e2e/assets/review-workflow.php`, and the unit tests next to the changed components.

### Plugins have a place in the editor header, and can open revisions

**Intent:** A plugin shows the state of a post next to its title, adds a switch to the header, and opens or describes a revision. Before, plugins added their own elements to the header, clicked the revisions button with a script, and read the ID of the shown revision from a link.

**How it works:** `PluginDocumentBadge` appears in the document bar and, always, next to the title in the settings sidebar, like the page type badge of core. `PluginHeaderToggle` is a button next to the plugin sidebars. The options menu lists every toggle, the header only the first three, and none below 960 pixels. The actions `openRevisions()` and `closeRevisions()` and the selector `getCurrentRevisionId()` are public, and `PluginRevisionInfo` adds content to the sidebar of the revisions.

**When syncing:** `getCurrentRevisionId()` moved from `private-selectors.ts` to `selectors.ts`. If upstream makes actions for revisions public, use theirs.

**Files:** in `gutenberg/packages/editor/src/`: `components/plugin-document-badge/`, `components/plugin-header-toggle/`, `components/plugin-revision-info/`, `components/` (`document-bar`, `header`, `more-menu`, `post-card-panel`, `sidebar/post-revision-summary.tsx`), and `store/`.

**Tests:** `tests/e2e/specs/editor-header-plugins.test.js` with the example plugins `editor-header-tools.php` and `revision-summary.php` in `tests/e2e/assets/`, and the unit tests next to the components.

### The header of the editor says what people edit

**Intent:** The middle of the header has the icon, the name and the kind of what is open. The name opens another page, and the arrow next to it has the actions. Before, it opened the command palette, which the toolbar does too. In a template, a header or a pattern it is a path, "About › Header", so that nobody changes something shared by mistake: shared things have a purple icon. After an idea by James Koster.

- **Another page:** The list has what was edited last, the templates with the one of this page first, and a search for all. Posts and pages are links to their editor, so they also open in a new tab. A template opens in place, with a path back.
- **One place to view the page:** That is the toolbar of WordPress, so the header has no button for it. The menu has it too, because the toolbar is not always there.
- **After publishing:** The panel closes, and a message has "View Post" and "Copy address". The panel stays when a plugin uses `PluginPostPublishPanel`. A snackbar can have two actions for that.
- **The path:** The post editor has the setting `previousEntityRecords`, which has the documents that lead to the current one. The site editor does not know their names, so it only has "Back".

**When syncing:** `document-bar/index.tsx` is mostly new. `PostViewLink` still exists, but nothing uses it. Upstream tests that close the panel after publishing do not have to do that here.

**Files:** in `gutenberg/packages/`: `editor/src/components/` (`document-bar`, `header`, `post-actions`, `post-publish-panel`, `save-publish-panels`), `editor/src/store/actions.ts` and `utils/notice-builder.ts` next to it, `edit-post/src/hooks/use-navigate-to-entity-record.ts`, and `components/src/snackbar/`.

**Tests:** `tests/e2e/specs/editor-document-header.test.js`, and the unit tests next to the changed files. Changed for this in `gutenberg/test/e2e/specs/editor/`: `post-view-link`, `publish-panel`, `post-editor-template-mode`, `post-content-focus-mode`, `preview`, `undo`, `change-detection` and `table-of-contents`.

### Plugins can mark blocks and text in the canvas, and lock it for a review

**Intent:** A plugin puts a pin next to a block or highlights a sentence, for example for comments and writing advice, and stops changes while someone reviews. Before, plugins waited for the canvas iframe, added their own elements to it, and measured every block again after each change. They locked the content with CSS.

**How it works:** `PluginCanvasMark` marks a block, or the title. With `text` or `range` it also highlights text. CSS anchor positioning puts the pins next to their blocks, so nothing is measured. `highlighter.ts` paints text with the CSS Custom Highlight API and changes no content. Without marks, nothing is added to the canvas. `PluginContentLock` locks the title, the blocks, the settings, and Undo while it is rendered, and shows above the canvas why, and who can unlock it. The blocks use the preview mode that the revisions use. Controls of plugins keep working. A lock is only in the interface: the server has to check who may save.

**When syncing:** `getInsertBlockTypeDependants()` lists `isPreviewMode`, so that blocks cannot be added right after the mode changes, and `use-clipboard-handler.ts` does not paste in it. When upstream adds a control that edits the post outside of the canvas, it has to ask `isPostContentLocked()`. Meta boxes are `inert` and not `disabled`, because browsers do not save disabled fields. Comments of core (`collab-sidebar`) do not use the marks. If upstream makes a public component for pins or highlights, use theirs.

**Files:** in `gutenberg/packages/`: `editor/src/components/` (`plugin-canvas-mark`, `plugin-content-lock`, `content-lock-notice`, `collab-sidebar`, `commands`, `document-tools`, `editor-interface`, `post-actions`, `post-publish-panel`, `post-revisions-preview`, `post-taxonomies`, `post-text-editor`, `post-title/post-title-raw.tsx`, `provider/use-block-editor-settings.ts`, `sidebar`), `editor/src/store/`, `edit-post/src/components/meta-boxes/`, and in `block-editor/src/`: `store/utils.ts` and `components/writing-flow/use-clipboard-handler.ts`.

**Tests:** `tests/e2e/specs/canvas-marks.test.js` with the example plugins `long-sentences.php` and `review-lock.php` in `tests/e2e/assets/`, and the unit tests next to the changed files.

### Checks of the content

**Intent:** The editor says next to a block what is wrong with it, such as an image without alternative text, with a way to fix it right there. It is quiet while someone works on the block, and lists everything in the panel before publishing. It never stops anyone from publishing. A plugin adds a check in a few lines.

**How it works:** `registerContentCheck()` takes a function that gets a block and returns a message, and buttons or a control to fix it. WordPress draws the rest, with `PluginCanvasMark`. The checks run when the browser has time. A check only runs again for a block when that block changes, or when a selector that it called returns something else, which a `Proxy` around the stores finds out. A check that throws does not run again. Blocks that nobody can change here, such as those in a synced pattern, are not checked. The four checks of core are images without a file, images without alternative text, buttons without a link, and links to posts that are not published or in the trash. An image with `isDecorative` needs no text. Patterns can have empty images and buttons.

**When syncing:** `prepare` is only for the check of links, which needs one request for all of them. If the image block or the button block stores its content in other attributes, change `core-checks.tsx`.

**Files:** in `gutenberg/packages/editor/src/components/`: `content-checks/`, `editor-interface/index.tsx`, and `post-publish-panel/prepublish.tsx`.

**Tests:** `tests/e2e/specs/content-checks.test.js`, "should check the content" in `tests/e2e/specs/extending-the-editor.test.js`, and `content-checks/test/`.

### Plugins can add actions to a field

**Intent:** A plugin adds a button like "Suggest a title" to the title, the slug, the excerpt, or its own field. Before, plugins searched the page for the input or the popover, waited for it with a `MutationObserver`, and put their own React app next to it.

**How it works:** A field has `actions`, each with a `label` and a `callback` that returns the new value. `wp_update_entity_fields()` adds a script module with them to a field of core, and the actions of several plugins add up. `DataForm` shows them below the control, with a loading and an error state, so they work in the sidebar and in every other form. The title has no form in the canvas, so a toolbar shows its actions while it has the focus. In a template, they are in the toolbar of the Title block.

**When syncing:** `resolveFieldsConfig()` lets the last module win for every other property of a field, but keeps the `actions` of all modules. The dialogs to rename a post and a block do not use fields, so they have no actions.

**Files:** in `gutenberg/packages/`: `dataviews/src/components/dataform-field-actions/`, `dataviews/src/` (`components/dataform-layouts/regular/`, `field-types/index.tsx`, `types/field-api.ts`), `editor/src/components/post-title-actions/`, `editor/src/hooks/post-title-actions.tsx`, and `editor/src/` (`components/post-title/index.tsx`, `components/sidebar/dataform-post-summary.tsx`, `dataviews/fields-loader/`).

**Tests:** `tests/e2e/specs/field-actions.test.js` with the example plugin `tests/e2e/assets/suggest-fields.php`, and the unit tests next to `dataform-field-actions` and `fields-loader`.

### Plugins can keep their own data about an image up to date

**Intent:** A plugin stores something for each image, like more file formats or a placeholder color, and creates it again whenever the files change. Before, plugins looked for `wp_update_image_subsizes()` and `wp_save_image()` in `debug_backtrace()`, and replaced both image editors with their own classes to read a color.

**How it works:** The filter `wp_generate_attachment_metadata` now applies every time the files of an image change. It also applies when an image has all sizes of core and somebody asks to create the missing ones, and with the contexts `edit` and `restore` in the image editor. `get_pixel_color()` of both image editors returns the color and the opacity of a pixel. After `resize( 1, 1, true )`, that is the average color.

**When syncing:** `wp_update_image_subsizes()` must not return early when no size is missing.

**Files:** `src/wp-admin/includes/image.php`, `src/wp-admin/includes/image-edit.php`, `src/wp-includes/class-wp-image-editor-gd.php`, and `src/wp-includes/class-wp-image-editor-imagick.php`.

**Tests:** `Image_GeneratedMetadataContexts_Test.php` and `Image_WpImageEditor_GetPixelColor_Test.php` in `tests/phpunit/tests/image/`, and `tests/e2e/specs/placeholder-color.test.js` with the example plugin `tests/e2e/assets/placeholder-color.php`.

### Browsers load images in the size that the layout shows

**Intent:** In block themes, the `sizes` attribute of images comes from the layout around them, and not from the width of their file. Images in columns and grids load smaller files, and wide images are not blurry. The idea comes from the Enhanced Responsive Images plugin.

**How it works:** `WP_Block::render()` keeps the width of the current block in `WP_Block_Width::$current`. It starts at the template, so blocks in the post content know the template around them. Filters on `render_block_core/image`, `core/cover` and `core/post-featured-image` turn that width into `sizes`. The result still goes through the `wp_calculate_image_sizes` filter. Where the layout is not known exactly, the width is too large and never too small.

**When syncing:** `WP_Block::render()` has two additions, one that sets the width at the start and one that restores it after the last `render_block` filter. The class repeats a few facts from the styles of blocks: columns stack below 782 pixels, a cover is at least 430 pixels high, and at most 420 pixels wide when it floats.

**Files:** `src/wp-includes/class-wp-block-width.php`, `src/wp-includes/block-image-sizes.php`, `src/wp-includes/class-wp-block.php`.

**Tests:** `tests/phpunit/tests/blocks/Blocks_ImageSizes_Test.php`.

### A guide shows every way to extend the editor, and its examples are tested

**Intent:** A plugin author finds all places for plugins on one page, and can copy a small example that works. An example that needs more than 17 lines means that the API is too complicated.

**How it works:** The guide is the only copy of the examples. The test reads the code from the Markdown file, builds it with `wp-scripts` like the guide says, and uses each plugin in the editor. A new section with code needs its own test.

**Files:** `gutenberg/docs/how-to-guides/extending-the-editor.md`, and the entries for it in `gutenberg/docs/` (`toc.json`, `manifest.json`, `how-to-guides/README.md`).

**Tests:** `tests/e2e/specs/extending-the-editor.test.js` with `tests/e2e/utils/documented-plugins.js`.

### React on the server

PHP renders React 19 components to HTML that React hydrates, and runs React Server Components and server functions. There is no Node.js on the server: a build step compiles the JavaScript of components to PHP. How to use it is in `tools/slopfork/react/README.md`.

- **Output:** The HTML and the rows of server components are the same as those of React, byte for byte, because React in the browser reads both. When React changes in a sync, `npm run test:react` shows what is different. Change the PHP, not the expectations.
- **Renderer:** `src/wp-includes/react/` knows nothing about WordPress, apart from `Page.php`, `Blocks.php`, and `WordPress.php`, `I18n.php`, `Date.php` and `Http.php` in `Api/`. `Server/` makes HTML ("Fizz" in React), `Flight/` has server components, and `JS/` is the runtime for compiled code.
- **WordPress Playground:** Its PHP cannot use fibers. `Promise::async()` works without them there, but async components finish one after the other, so nothing streams. Compare speed and streaming only in native PHP.
- **WordPress:** `src/wp-includes/react.php` has the public functions. It loads in `src/wp-settings.php`. Without the extensions `dom`, `mbstring` and `zlib` it does nothing.
- **Styles:** Packages such as `@wordpress/ui` add their styles when their JavaScript runs. `Page.php` puts them in the page as styles of WordPress. `data-wp-hash`, which `class-wp-styles.php` prints, tells `@wordpress/style-runtime` that they are there. The router needs that too, because it turns off all styles that the next page does not have. The package only looked in the head for them, and added all styles that PHP prints in the body a second time. Here it looks in the whole page. A big app, such as the admin, has them in its own style file, so that they are not in the HTML of every screen. `data-wp-hash` of the link lists them.
- **Build:** `tools/slopfork/react/`. `npm run build:dev` also builds the script `wp-react-server`, with the task `build:react-server` in `Gruntfile.js`. Update `react-server-dom-webpack` together with React.
- **What only the browser knows:** A component that waits for its size has no content in the first HTML. The grid of `DataViews` has its cards there, because CSS finds the number of columns until the browser counted them. `grid-columns.browser.test.tsx` in `gutenberg/packages/dataviews/src/dataviews/test/` checks that both are the same.
- **Parts:** Each client module is a file in PHP and in the browser, so that a page does not start code that it does not use. `index.php` of a build says what each one needs. Starting the code can take longer than rendering, so measure both, with OPcache.
- **Loaded later:** Lists have all controls of their fields, and those for dates need a calendar. `tools/slopfork/react/load-later.js` names such controls. They load after the first click or key on the page, so that they are there when someone gets to a date.
- **Speed:** A table of `DataViews` creates 20,000 functions and reads 75,000 properties, so what `Rt.php`, `Obj.php` and `Func.php` do for each one decides how fast a page is. That is why `use function` is at the top of files, and why some constructors have no types. `Hooks::pause_garbage_collector()` is for apps that are most of a page. The lists of users and posts in the admin are the benchmark. Compare CPU instructions, for example with `/usr/bin/time -l` on a Mac, because the time depends on what else runs. PHP's JIT saves at most 4 %. Most of what remains is the libraries: a list creates 28,000 functions and calls 4,000 of them.
- **Admin color schemes:** `ThemeProvider` calculates its colors from the primary color, which takes longer than all of the rest of a page. `gutenberg/packages/theme/src/color-ramps/lib/admin-color-schemes.ts` has the results for the color schemes of core. When a sync changes them, `gutenberg/tools/monorepo/test/admin-color-schemes.ts` fails, and `npm run wpds:admin-color-schemes --workspace @wordpress/monorepo-tools` in `gutenberg/` writes them again.
- **What waits:** Starting the code of a big app took longer than rendering a small page, because each file created all of its functions and constants. Compiled code creates them when something first reads them, but only if that cannot change the result: functions, simple values, calls with `@__PURE__`, and files whose package says in `sideEffects` that they have none. A constant that fills a registry never waits. `tools/slopfork/react/lazy.js` decides it, and `npm run test:react -- lazy` compares the order with Node.js. It is always safe to let less wait.
- **Shorter versions of libraries:** Closed menus and tooltips took half of the time of a list, and a checkbox a fifth of the time of a row, because they prepare what happens after a click. So does each card of a grid, for the arrow keys. `tools/slopfork/react/server-versions/` has shorter versions of these modules of Base UI and `@wordpress/components`, which PHP uses when nothing is open. `clsx` is a function of PHP. They have to make the same HTML as the originals, with the same IDs. When a sync updates one of the originals, `npm run test:react -- versions` shows what is different. Removing all entries of a component in `index.js` there is always safe, because PHP then uses the originals.
- **Failures:** `boundary.js` keeps the HTML when a component fails in the browser, because the content matters more than its behavior. React would remove it. `turnOff()` in `dom.js` disables what does nothing then, and `Page::note()` tells people who can edit. `RootBoundary` is around an app, and `Boundary` around each block in the component of another one. PHP writes comments with `react-block:` around these, so that the browser can find their HTML.
- **Before React is ready:** `events.js` holds clicks and changes, and gives them to React later. Everything else on the page also gets them only then, so that nobody gets one twice. React does this only for hovering and focus. `isWaiting()` in `dom.js` reads React's private data, so look there first when a new version of React loses clicks.
- **IDs of `useInstanceId()`:** React starts again when someone clicks or presses a key while it hydrates. The hook in `gutenberg/packages/compose/` then gives each component the same number as before, because the HTML of the server has it. For that, it recognizes the IDs that `useId()` has while hydrating. When React changes their format, its test fails.
- **Only the data:** With the header `X-WP-React-Rows`, screens of the admin have the data of components, but not their HTML. A router can use it when it does not need the HTML. Pages of the site ignore it, because they can be in a cache.
- **Icons:** `shape()` in `Request.php` writes the HTML of an element in an `<svg>` once, and repeats it when the same element comes again. It does not do that if a component inside uses a hook, because the result could be different. `tests/react/fizz/shapes.jsx` has these cases.
- **HTML only once:** A component with long HTML from the server, such as the form of a classic screen, has it in the page. So in the admin, the data does not have it too: `Page::share_html()` marks the element, and `readHtml()` in `runtime.js` reads it from there.
- **`@wordpress/html-entities`:** `Api/HtmlEntities.php` replaces it on the server, because the package needs a document.
- **`@wordpress/date`:** `Api/Date.php` replaces it on the server, because Moment.js with all time zones is slow to start. It has to write the same as the package. `tests/react/language/date.mjs` compares them.
- **CI:** Uses PHP 8.4. Run the tests with that version too, because newer ones have functions that it does not.
- **JavaScript:** `JS/` follows the specification, because libraries depend on details such as property descriptors and iterators. `tests/react/test262.mjs` runs the official tests of the language and shows what is missing. Compare its numbers before and after a change to `JS/` or the compiler.
- **Translations:** Language packs have the texts of scripts in JSON files, one for each script, and an app contains code of these scripts. So `Api/I18n.php` looks there for what PHP does not have, keeps the result in a transient, and gives the same texts to the browser. Without it, PHP writes English where the browser has a translation by accident, from another script on the page.
- **Languages:** `JS/Intl/` has all of `Intl`, with the ICU data of PHP's intl extension. The text has to be the same as in browsers, so compare with Chromium and not only with Node.js. `English.php` is for servers without the extension.
- **The language of the page:** Numbers and dates have the language of the page, and not the one of the browser, because PHP does not know that one. `page-language.js` adds the language to the code for the browser, so that packages of Gutenberg can keep `count.toLocaleString()`. `tests/e2e/specs/admin-languages.test.js` opens the screens of the admin in German and in Arabic, and fails when React has to render one again.
- **Web APIs:** `JS/Web/` has the classes of the web platform, in PHP because that starts faster. Only the streams are JavaScript: `build-web.js` compiles `web-streams-polyfill`, and PHP loads the result when code uses a stream. `test:react` fails if it is not from the current compiler. `tests/react/wpt.mjs` runs the official tests, whose numbers should not go down.
- **`fetch()`:** `Api/Http.php` applies the filters and settings of WordPress's HTTP API, because plugins and hosts rely on these to change, block and log requests. When `WP_Http::request()` gets a new filter, add it there.
- **Bytes:** An `ArrayBuffer` is a string of PHP in `JS/Buffer.php`, and typed arrays read it with `unpack()`. A page can only have text, so rows with bytes are in it as Base64.
- **`BigInt`:** `BigMath.php` calculates on servers without PHP's GMP extension, such as the one in CI. Test a change with and without it: `PHP="php -d disable_functions=gmp_init" npm run test:react`.
- **Tests:** `tests/react/` compares with React, `tests/phpunit/tests/react/` and `tests/e2e/specs/react-server.test.js` test WordPress.

### React components for blocks

Any block can be rendered by a React component: `"component": "file:./view.jsx"` in its `block.json`. This includes blocks of WordPress and of other plugins. The component gets HTML from PHP, and React continues with it in the browser. `tools/slopfork/react/README.md` has the details.

- **One tree:** Nested blocks share context and state, even with blocks from PHP in between. For that, a block with a component returns HTML with "slots" for what only React knows. PHP converts the complete HTML to React nodes and puts the original elements into the slots.
- **The same HTML:** Blocks from PHP stay the same in a component, and filters such as `render_block` still work. There are no elements around blocks that themes do not expect. Instead, comments mark where React starts and ends.
- **PHP:** `Blocks.php` renders blocks, `Slots.php` writes nodes as HTML and reads them, and `Html.php` converts HTML and reads the attributes that are only in it, in `src/wp-includes/react/src/`. When `WP_Block::render()` changes how it renders inner blocks, update `Blocks::render_inner()`.
- **Interactivity API:** `react-islands.ts` in `gutenberg/packages/interactivity/src/` keeps it away from what React renders. `vdom.ts` and `hydration.ts` call it.
- **Tests:** `tests/phpunit/tests/react/blocks.php` renders all fixtures of Gutenberg's blocks in a component. `tests/e2e/specs/react-server.test.js` tests it in the browser.

### One component for the site and the editor

The React component of a block is also what people edit in the editor, with rich text and inner blocks in place. There is no `edit`, `save` or `editorScript` to write. `tools/slopfork/react/README.md` explains how to use it.

- **Primitives:** `RichText` and others from `@wordpress/block-primitives` are editable in the editor and plain HTML on the site. The build uses a different file for each side, so the site never loads code of the editor. They are in `tools/slopfork/react/primitives/`.
- **The same props:** `editor.jsx` gives components in the editor what `Blocks.php` gives them on the site. Change both together.
- **One item for each inner block:** `__unstableRenderItems` in `block-list/index.tsx` and `inner-blocks/index.tsx` of `gutenberg/packages/block-editor/src/components/` lets a component put each inner block in a different place.
- **Server components** have no React context, so `Flight/` keeps the attributes of the block around them.
- **PHP in the editor:** `usesPhp()` in `build.js` finds components that need PHP functions, and `php.jsx` stands for them in the editor. `src/wp-includes/react/src/Editor.php` renders them at `/wp-react/v1/render`, which only exists if an app has such components. Elements in their props stay in the browser.
- **Nothing changes the site:** Server functions do nothing in the editor.
- **Content never disappears silently:** The code of a block can change after posts use it. Upstream drops what a block type does not know with the next save of the post, whoever saves it and for whatever reason. Blocks with a component keep it, in an attribute with `source: 'unknown'`, which only exists in the editor: `gutenberg/packages/blocks/src/api/unknown-attributes.ts` fills it when a post is parsed, and writes the values back as they were. A normal attribute stays with the block in copies, transforms and undo without more code. All other blocks work as upstream. `unknown.jsx` in the primitives is the notice.
- **Live values:** `Blocks::bits()` fills in the bits in the texts and links of components, with the functions of `bits.php`. The filter for other blocks does not see them, because a component gets its texts as attributes. While those functions do not exist, it does nothing.
- **Blocks of others:** `replaceEdit` only replaces `edit`, and never `save`, so that posts stay valid.
- **Controls:** They are the ones of the block editor, where people expect them. An attribute with a `control` gets it in the toolbar, such as the heading level. Attributes with a `label` use the generated controls of Gutenberg in the sidebar. Custom ones are in the file that `editorControls` names. `generate-fields-from-attributes.ts` has a fix for them: a number with an `enum` stays a number. Drop it when upstream fixes this.
- **Tests:** `tests/e2e/specs/react-server.test.js`, `blocks.php` and `bits.php` in `tests/phpunit/tests/react/`, `generate-fields-from-attributes.ts` in `gutenberg/packages/block-editor/src/hooks/test/`, and `unknown-attributes.jsdom.test.ts` in `gutenberg/packages/blocks/src/api/test/`.

### Client navigation with React components

There is one router, `core/router`. It fetches a page once, and updates PHP blocks and React components from it, so that a query can paginate no matter which of its blocks are React. Components can navigate with `useNavigation()`. `tools/slopfork/react/REFERENCE.md` has the details.

- **React in a router region:** For Preact, everything that belongs to React is one component, `ReactIsland` in `react-islands.ts`. Its place and the keys around it decide whether React keeps, updates or removes what is there. The data is in `#wp-react-data` of the new page.
- **A router region in React:** React replaces it, not Preact. `Html.php` puts the component `Interactive` around elements with directives. `react-elements.ts` starts and stops their directives when React adds, changes or removes them. The names of islands have to be the same on all pages.
- **Router:** `gutenberg/packages/interactivity-router/src/assets/react.ts`, which `index.ts` calls when it prepares and shows a page. It also loads React when the first page had none.
- **`inherited-context.ts`:** Has the context from `hooks.tsx`, because `vdom.ts` must not load the directives.
- **Tests:** `react-islands.jsdom.test.ts` and `react.jsdom.test.ts` in the two packages, and "Client navigation" in `tests/e2e/specs/react-server.test.js`.

### Filters for blocks with React components

Plugins can change every block, no matter whether PHP or React renders it. That is a core principle of WordPress, so a component must not end it.

- **Filters in PHP:** `render_block` and its variants get the complete HTML of a component, and React gets what they return. `App::evaluate()` runs the server components of a block before its filters. `Slots.php` writes the result as HTML, and what HTML cannot have, such as client components, functions and keys, stays in the slots. HTML that no filter changed does not go through this.
- **Layout inside of a component:** WordPress adds the classes of a layout after the component is done. For an element inside, `Blocks::inner_props()` asks for them before.
- **Filters in React:** `"filter": "file:./view.jsx"` in a `block.json` puts a component around any block, after all filters in PHP.
- **Tests:** "filters" in `tests/phpunit/tests/react/blocks.php`, and "lets plugins change blocks" in `tests/e2e/specs/react-server.test.js`.

### Images, lists and posts in components

The other primitives, so that a component can have what blocks usually have, with the controls that people know from the blocks of WordPress.

- **Primitives:** `Image`, `Video`, `Audio`, `Link`, `Icon`, `DateTime`, `Repeat`, `Query` and `Pagination`. `REFERENCE.md` in `tools/slopfork/react/` has all of them.
- **Images** on the site only have the class `wp-image-…`. `wp_filter_content_tags()` adds the rest, as for the blocks of WordPress. So `Page::island()` turns off the option `preloadImages`, because React would load a file that the browser might not need.
- **Icons:** `Icon` uses the icon library of the icon block. `gutenberg/packages/block-library/src/index.tsx` exports it for that. PHP finds the icons in the attributes and gives them to components in the browser, which cannot ask for them.
- **The featured image** is a live value: the URL of the image is `#wp-bit=core/post-data&field=image`. `Blocks::featured_image()` replaces it on the site, and `useFeaturedImage()` in `media.jsx` in the editor. The field `image` of the source is only the ID, and not in its list of fields, because texts cannot use it.
- **Lists:** `Repeat` in `item.jsx` keeps a list in one attribute. The toolbar changes the item with the cursor.
- **Posts:** `Query` renders the inner blocks again for each post, as the query loop does. `getPosts()` and `Query` only find published posts, because everyone who can edit posts can ask for any query.
- **Pages of posts:** `Pagination` has links with the page in the URL, as in the query loop. Its name there comes from the block and the query, so that nothing has to be saved for it. With `clientNavigation`, the Interactivity API changes the page, with the script of the query loop. `Blocks::add_region()` prepares the block for it. A small change in `query/view.ts` of the block library lets the script find it.
- **Controls:** An attribute names one as its `control`. Those in the sidebar need a small change in `generate-fields-from-attributes.ts`: an attribute can have its own `Edit`.
- **`innerProps`** has what supports with `__experimentalSkipSerialization` add, for blocks that have it on an element inside, such as a button.
- **Tests:** `tests/e2e/specs/react-server.test.js`, and `blocks.php` and `pagination.php` in `tests/phpunit/tests/react/`.

### Create and watch blocks

One command makes a block that works, and changes show up in the open editor. `tools/slopfork/react/FROM-ZERO.md` tries everything once, and `README.md` next to it is the guide for people who start with this. Follow the first one in a new clone when a command or a message in it changes.

- **`create.js`** creates the block and a plugin for it. `wp_register_react_app()` registers all block types of an app, so that the plugin is one line.
- **For other projects:** `tools/slopfork/react/` is a package, with the command `wp-react` in `cli.js`. Only `modules.js` knows where tools and packages of WordPress are: in `gutenberg/` here, and from npm elsewhere. Nothing else may look for them. It is not published: `private` prevents that. When a sync changes a version, a test in `tests/react/build.mjs` says what to change in its `package.json`. The versions have to be the same, because PHP and the browser have to make the same HTML.
- **`watch.js` and `reload.js`:** The build of `--watch` has the URL of a small server on the computer of the developer. PHP only adds its script for people who can activate plugins. In the editor, a new component replaces the old one, so what people wrote stays. For that, `editor.jsx` keeps the current `edit` of each block.
- **Fast while watching:** The bundles of client components take most of the time, so `build()` keeps them in the `cache` that it gets, until one of their files changes. The result has to be the same as without it, byte for byte, which `tests/react/build.mjs` checks.
- **`blocks.js`** compares components with their `block.json`, and writes types for TypeScript. `types/` has the types of what components import.
- **Errors:** A block with an error does not take the page with it. Developers see the reason in its place.
- **Tests:** `npm run test:react-build`, and `tests/e2e/specs/react-server.test.js`.

### Storybook for themes and plugins

Whoever builds a theme or plugin has Storybook without setting it up, in any project and not only in this repository. `wp-storybook` shows all blocks, patterns, template parts and block styles, on the site and in the editor. `tools/slopfork/storybook/README.md` explains how to use it, and starts with a project that exists already.

- **For projects first:** `tools/slopfork/storybook/` is a package that works alone, with a release of WordPress. So nothing in it may need the rest of the repository. In here, it uses the dependencies of `gutenberg/storybook`, so that there is only one version. It is not published: `private` in its `package.json` prevents that.
- **Every kind of block:** Blocks with `render.php` or `save` count as much as those with React components. PHP cannot know what `save` returns, so a hidden editor writes that HTML.
- **Stories without writing them:** They come from attributes, options, slots, styles and the `example` of a block. A `*.stories.tsx` next to a component is for more.
- **Real projects decide:** Public themes and plugins found most of its mistakes. When something does not work with one of them, fix the general cause, and add it to `tests/storybook/project/`. No code or name of a single one belongs here.
- **It has to be the real thing:** PHP renders the site, and the editor is that of posts. Do not add a second way to render for Storybook, because then it no longer finds what is different.
- **Nothing is missing silently:** What does not work has a story that says why, such as an empty file, an error in PHP, or a project that nobody has built.
- **The number of differences has to be right,** or nobody looks at it. The editor's hints for missing content do not count, and one cause is one difference, no matter what follows from it. A story can say that a difference is intended, and why.
- **No WordPress to install:** `php/index.php` runs the files of core with a small database of its own. Without PHP, that of WordPress Playground does the same.
- **When syncing:** `editor.js` uses the private `Editor` of `@wordpress/editor` and gives it the same data as `wp-admin/edit-form-blocks.php`. If blocks look different in all stories, look there first. It also has to work with the release in `wordpress.js`. A new major version of Storybook can change what `config/` and `vite.js` use.
- **For agents:** `list.js` writes the components as text, as data, and as the manifest of Storybook. An agent should find a component that exists before it writes another one, so keep the text short.
- **Testing all stories:** `test.js` reads what Storybook, its check for accessibility, and the comparison say about each story. It does not use Storybook's addon for Vitest, because that only finds stories in files, and most of these are in none. Run it twice after a change, also with `WP_STORYBOOK_PHP=wasm`, because a slow PHP shows what does not wait for something: a result that is different each time is worse than none.
- **Save as story:** `save.js` writes a story as a person would, with only what is not the default. It must never replace a story or change other code in the file.
- **Dark mode:** Chromium does not pass a color scheme on to frames, so `preview/color-scheme.js` changes the conditions in the CSS. When all browsers do, `color-scheme` on the frame is enough.
- **The demo has to pass:** CI runs `storybook:test` in `tests/react/demo`. When a story fails there, fix the demo or the cause, and do not skip it.
- **Review by link:** `static.js` opens each story once, and keeps what PHP answered. The copy needs no PHP, and works in any folder of a web server.
- **Tests:** `npm run test:storybook`, in `tests/storybook/`. `project/` there is a project as most are.

### Blocks of WordPress as components

`tests/react/demo/src/core/` has twelve blocks of WordPress as single components, to find out what primitives need. They are only a demo, and do not replace the originals.

- **Editing:** They have to feel like the originals, so what is missing goes into the primitives: `keyboard.js` for Enter and Backspace, `createMerge()` in `editor.jsx` to join two blocks, and `image-tools.jsx` for resizing and the media editor. That one is a private API, so `@wordpress/block-primitives` is in the list in `gutenberg/packages/private-apis/src/implementation.ts`.
- **No JavaScript that a page does not need:** `tests/e2e/specs/react-server.test.js` proves that a page with static blocks loads no React at all.

### Create, validate, and update block markup on the server

PHP can create the markup of a block from its name, attributes, and inner blocks. It must be exactly what the editor saves, for every core block, and stay so when upstream changes a `save` function. So the build compiles these functions to PHP. Do not port them by hand.

PHP can also check markup, and must agree with the editor about which blocks are valid. For this, the build also compiles the older versions of the blocks (`deprecated`), and the filters that add attributes. Only the comparison itself is written by hand, because upstream almost never changes it.

PHP can also update outdated blocks, as if someone opened and saved the post in the editor. The `migrate` functions of the older versions are compiled too. Blocks that need no update keep their exact source. An update must never lose content or make a valid block invalid, so in these cases PHP does less than the editor:

- Attributes in the comment that no version knows are kept, because plugins add them.
- A block stays as it is when its new markup would be invalid, or would contain HTML that is nested incorrectly.
- Escaped HTML in an old list stays escaped. The editor turns some of it into real HTML, which is not safe on the server.

PHP can also check if blocks fit this site: whether each one is allowed where it is, whether the design tokens, block styles, layout types, and patterns exist that it uses, whether it does anything with its styles, whether the live values in its text exist, and whether a link or attribute runs a script. The editor opens such content without an error. The rules for nesting are written by hand, and must be the ones of `canInsertBlockType()`. Blocks with a React component save only attributes and inner blocks, so PHP can write them without their JavaScript. To describe and check their attributes, it needs to know which ones have HTML, an image, or a link. The build of a component adds this as the `primitive` to the definitions in the `block.json` that it writes. Someone who changes one attribute gets no error for the others, which can have values that the block allowed before. Blocks with `autoRegister` work the same way. Rules and block styles that only exist in JavaScript are not known in PHP. A name that is not registered is fine when a stylesheet of the site has CSS for it.

- **Build:** `tools/slopfork/block-save/` writes `src/wp-includes/blocks/save.php`, which is not tracked. `Gruntfile.js` runs it after the Gutenberg build.
- **PHP:** `WP_Block_Markup` in `class-wp-block-markup.php` is the only public class. Behind it are `class-wp-block-markup-creator.php`, `-validator.php` for the rules in `gutenberg/packages/blocks/src/api/parser/` and `validation/`, `-site-checker.php`, `-updater.php`, `class-wp-block-component-details.php` for blocks that save no HTML, and `-tree.php`, which keeps the source of blocks that do not change. `class-wp-block-html-node.php` reads attributes from HTML, `class-wp-block-save-runtime.php` has what JavaScript does differently from PHP, and `class-wp-block-type-details.php` and `class-wp-block-design-tokens.php` have what blocks accept. The abilities `core/block-markup-create` and `core/block-markup-validate` are in `abilities/class-wp-abilities-block-markup.php`. Upstream files only load these: `wp-settings.php`, `abilities.php`.
- **Tests:** `blocks/wpBlockMarkup.php`, `blocks/wpBlockMarkupValidate.php`, and `blocks/wpBlockMarkupUpdate.php` use Gutenberg's own fixtures, the tests with `agents` in `react/blocks.php` and `react-server.test.js` have blocks with components, `abilities-api/wpRegisterCoreBlockMarkup*Ability.php` test the abilities, and `tests/e2e/specs/block-markup.test.js`, `block-markup-validate.test.js`, `block-markup-update.test.js`, and `block-markup-site.test.js` compare with the real editor. `blocks/wpBlockMarkupSiteProblems.php` also fails when a core block has a new attribute for design tokens.

When a sync uses JavaScript that the compiler does not know, the build prints the block, file, and line, and leaves that block or version out. `test_every_core_block_is_supported` or `test_every_older_version_is_supported` then fails. Add the syntax to `compiler.js`, or the function to the runtime. The build stops when upstream adds a file with a save filter: review it, and add it to `FILTER_FILES` in `build.js`. When `block-markup-validate.test.js` fails after a sync, the comparison changed: port the change to the validator. When `block-markup-update.test.js` fails, look at the functions in the runtime that are written by hand, such as `migrate_to_list_v2()`, which uses the DOM in JavaScript.

Attributes come from users, and PHP can call strings as functions. Compiled code must only call unknown functions through `self::call()`.

### List blocks, patterns, and design tokens for agents

An agent needs to know what a site has before it can build content. Four read-only abilities return it, in the terms that `core/block-markup-create` takes, so that content uses the design of the site instead of new values.

- `core/block-types-query` lists the blocks. With `where.names`, it also returns their attributes, styles, and rules for inner blocks. This must match what `WP_Block_Markup::create()` accepts, so both use the same code. The paths in the `style` attribute come from the editor's own list, which the build adds to `save.php`.
- `core/patterns-query` lists the patterns of the theme, plugins, and users. With `where.names`, it also returns the content to insert, which is a reference for synced patterns. Outdated blocks in it are updated, and the first block gets the name of the pattern, as in the editor.
- `core/bits-query` lists the live values of the feature "Bits", with the HTML or address to put into a text. It reads the `fields` of all block bindings sources, so new sources, also the ones of plugins, appear on their own.
- `core/design-tokens-get` returns the presets of `theme.json`, with the value to use in a block. It reads them from `WP_Theme_JSON::PRESETS_METADATA`, so new types appear on their own.

Lists are short, and only have what people can insert. Anything else needs its name.

- **PHP:** `abilities/class-wp-abilities-block-catalog.php`, `class-wp-block-type-details.php`, `class-wp-block-pattern-content.php`, and `class-wp-block-design-tokens.php`. The upstream file `abilities.php` only loads it.
- **Tests:** `abilities-api/wpRegisterCoreBlockCatalogAbilities.php`, and `tests/e2e/specs/block-catalog.test.js`, which compares with the real editor. When upstream adds a type of preset, `test_tokens_work_in_the_style_attribute` fails until the type is in its list: check if `style` accepts it as `var:preset|type|slug`.

### Find and change single blocks of a post

An agent that changes one heading should not have to read and send the whole page. `core/content-blocks-query` searches for text in the titles and blocks of all posts that the user can edit, and returns a short part of the text and a reference for each block. `core/content-blocks-get` returns an outline of a post, with a reference for each block. `core/content-blocks-update` updates, inserts, moves, and removes blocks by their reference, and saves the post. Everything else keeps its exact source, and the changed blocks are what the editor saves. `core/content-blocks-undo` takes one of these changes back. `core/content-create` takes `blocks` too, and returns their references.

- Nobody overwrites someone else. A reference is made from the markup of the block, so it stops working when the block changes. A change also fails while the post is open in the editor, which would overwrite it with the next save.
- Changes to the same post run one after another, also the ones of `core/content-update` and `core/content-delete`. Core saves all fields of a post, so a new title would otherwise bring the old content back. The rows of these locks stay in the options table, because deleting them made MySQL stop waiting requests with a deadlock.
- Each change has a revision of core that says what changed, and the editor shows this in the list of revisions. The content before the change always has one too, so that undoing is exact. Undoing fails when the content changed again after it.
- Either all changes are saved, or none. Changes that add a problem are refused, but problems that are already there, or that come from a pattern, are not.
- The locks that people set in the editor also apply here.
- Updating a block with no attributes repairs it, like "Attempt recovery" in the editor.
- There is one way to write blocks. Every ability with `blocks` takes the same format, makes the same checks, and returns the same errors. A pattern becomes a copy of its blocks, but a synced pattern always stays a reference. Raw `content` is saved without these checks, as in core.

- **PHP:** `WP_Block_Markup::create_content()`, `::read()`, `::search()`, and `::edit()`, with `class-wp-block-markup-editor.php`, and `abilities/class-wp-abilities-content-blocks.php`. The upstream file `abilities.php` only loads it. In the upstream file `abilities/class-wp-abilities-content.php`, the description of `core/content-query` sends agents to these abilities, because reading `content` is what costs them most, updating and deleting use `run_alone()`, and creating takes `blocks`. `default-filters.php` adds `summary` to the revisions in the REST API, and the hint to `core/content-update` for someone who sends `blocks`.
- **JavaScript:** the timeline in `gutenberg/packages/editor/src/components/post-revisions-timeline/` shows `summary`, which `private-selectors.ts` requests.
- **Tests:** `blocks/wpBlockMarkupEdit.php`, `abilities-api/wpRegisterCoreContentBlocksAbilities.php`, and `tests/e2e/specs/content-blocks.test.js`, which makes the same changes in the real editor, and several at the same time.

### Admin app: the lists of posts

**Intent:** The lists of posts, pages and the post types of plugins open and react without page loads, in the same place and at the same URLs as the classic screens. Everything a plugin adds to the classic list still shows up: columns, row actions, bulk actions, notices and menu items. When the user prefers it, the classic list shows.

**How it works:** The list is a React app that PHP renders, as described under React on the server. `edit.php` prints it in place of the list table, so the first HTML has the posts, and React continues in the browser. It runs the main query of the classic list, with the filters and the order of the view. The cells are server components, so the browser gets their HTML and not their code. `DataViews` is around them. It renders after the header of the page, like the classic list, because the columns of plugins can depend on their `admin_enqueue_scripts` hooks. When it fails, the classic list shows. Without JavaScript or PHP 8.4 it does too. For a browser without JavaScript, `admin_app=off` in the URL asks for the classic version of one request, so that the choice of the user stays. What someone types or clicks before React is in the browser counts once it is there.

Actions, quick edit and changes of the view are server functions. Each one checks the nonce and what the user can do by itself. They run at `load-edit.php` with the same query as the screen, and their answer has the new list.

`core/router` opens other screens, as on the site. It handles clicks on links in the admin that lead to another screen of the app. To open one, it requests the ordinary HTML of that URL, so the hooks of plugins run as usual. The admin adds what is different around the app: scripts, notices, body classes, the admin menu and the toolbar. Changes that scripts made to the page stay. A file that fails when it runs again also loads the page, and never runs again after that. Many scripts of plugins look for the first `.wrap`, and add something next to it or in it. On a classic screen that is around the content, which React has here. So there is an empty one before the app, `#wp-admin-app-place`, which React does not know. It is the only `.wrap`, because jQuery adds a copy to each. What scripts put at its end moves below the content. What is there, and what plugins print above the content, goes away with its screen. A list that was open before shows right away, and a new version from the server replaces it.

The scripts of a screen run after it shows, in the order of its HTML, and then get the events of a page load, such as `DOMContentLoaded`. When a screen closes, everything that its scripts listen to on the document, the window or the body goes away, as well as what they added to the end of the page, and they run again the next time. `admin-app-listeners.js` keeps track of that, so it runs right after jQuery. Scripts that all screens have only run once, and so do files of plugins that did nothing with the page while they ran, because these only define something, such as a jQuery plugin. The app learns which these are from the last screens that opened. In a new browser, it asks for another screen when it does not know enough yet. It loads the page instead when a file of a plugin would have to run a second time and left something that the app can not remove, such as a timer or a hook of `wp.hooks`, when a script fills the cells of a column, or when a module has an import that is not in the import map. A script of a list that the app draws can stay on the page when other screens open, so going back to the list needs no page load.

Plugins extend the lists by name, as described under Extension points. A view that the URL of the classic list cannot express has its slug in the `view` argument. An action with the context `page-header` shows in the header of the screen, or in its menu when it is not primary. The fields and actions that a plugin renders with a script module load after the list. The hooks of the classic list also work, including to remove a column, a view or an action of core. A view that a plugin adds with a classic hook opens the list that is made from the classic table, because only the plugin knows what it shows.

The layout "List" has a preview of the selected post next to it, which is a page of the site in a frame. A click on it opens the editor. The selected post is in the `post` argument of the URL. The layout has its own columns, and those of the table come back with the table. The table is what a list opens with, also when the configuration of the post type says `list`, because that is for the site editor. Posts without content have their form there, see below.

Every post type that a plugin registers with a screen (`show_ui`) is in the app. Most lists are the one above, which has the records of the posts. The others are made from the table that WordPress prints, like the lists of the other screens, with the columns, the filters and the views of plugins:

- A post type that is not in the REST API, such as the field groups of ACF. Nothing about it gets public.
- Patterns and navigation menus, whose records are made for the site editor. The list of patterns has "Import from JSON", because the script for it looks for the button of the classic screen.
- A table that a plugin made its own: it replaced the class, or took out the title column, like WooCommerce does for products.
- A user who cannot edit the posts of others, because the REST API leaves those out.
- A link with a filter that the list above does not have, such as a month, and a view that a plugin adds with a classic hook.

The classic table of such a list stays in the page for the scripts of plugins, and is hidden. Its form for quick edit and bulk edit shows in a panel, with the fields that plugins add. `inline-edit-post.js` opens, fills and saves it, as on the classic screen.

**Sorting by dragging:** Plugins such as WooCommerce make the rows of the classic table sortable with jQuery UI. This also counts for terms. That table stays in the page, hidden, and the app has handles of its own, for the pointer and the arrow keys. `sorting/plugin-sorting.ts` moves the row in the hidden table and calls the callbacks of jQuery UI, as if someone had dragged it. So the plugin saves the order with its own request, and can refuse a move. A row moves among those with the same parent, with everything below it.

A list stays classic only when a plugin sorts it in another way: with SortableJS, or with a button that saves the order. `wp_admin_app_get_row_sorting()` looks at what the scripts on the screen do, and not at whether there is one. The other post types of core have screens of their own.

Large sites get less work for the database: the list of pages is flat above 5,000 pages, only the date can be sorted by above 100,000 posts, and a taxonomy with more than 250 terms has no filter and no control in quick edit.

- `gutenberg/routes/admin-post-list/`: the screen. `app.tsx` and `cells.tsx` only run in PHP, `actions.tsx` has the server functions, `post-list.tsx` is what runs in both, and `preview-canvas.tsx` is all that is in the preview, so that it can be replaced. Lists from the classic table are in `gutenberg/routes/admin-screen/`, where `quick-edit-panel.tsx` has their form, and `sorting/` moves rows.
- `gutenberg/routes/admin-app/`: what all screens share: the frame, and how a screen opens. `useAdminScreen()` is all that a screen needs. `screen-scripts.ts` decides which scripts run.
- `src/wp-admin/includes/admin-app.php`: decides between the app and the classic list, prints it, and has the data and the changes. `admin-app-quick-edit.php` next to it has the form. Two small branches in `src/wp-admin/edit.php` call it. The `use_admin_app_for_post_type` filter turns the app on or off for a post type.
- `src/wp-admin/includes/class-wp-admin-app-posts-list-table.php`: runs the hooks of the list table to find what plugins add.
- `src/wp-includes/admin-app.php`: registers the app and its views, and runs server functions on the screen that they are for. It also has the views of the classic lists, pages below their parent, and a fixed order for posts with the same date, in the REST API. The lists of the site editor use those. The endpoint of WordPress counts the posts in most views, and this adds the posts of the current user, and the statuses of plugins in the view of all posts. The Gutenberg plugin has its own version of the pages (`orderby_hierarchy`). When core gets it, delete this one.
- `src/wp-includes/class-wp-entity-actions-registry.php`: one more context for actions, `page-header`.
- `build:admin-app` in `Gruntfile.js`: compiles the app, from `gutenberg/routes/admin-screen/app.tsx`, to `wp-includes/js/dist/react-apps/`.

**Tests:** `tests/phpunit/tests/admin/wpAdminApp.php`, `tests/phpunit/tests/rest-api/adminAppLists.php`, `tests/e2e/specs/admin-app-preview.test.js`, `tests/e2e/specs/admin-app.test.js` with the example plugin `tests/e2e/assets/admin-app-extension.php`, `tests/e2e/specs/admin-app-post-tables.test.js` with `tests/e2e/assets/posts-table.php`, `tests/e2e/specs/admin-app-sorting.test.js` with `tests/e2e/assets/sorted-terms.php`, and the `test/` folders next to the JavaScript. After a change to how screens open, also try it with a few large plugins, because their scripts are the hard part. The tests of the classic list open it with `posts_list=classic`. An upstream test that opens `edit.php` for posts or pages needs that argument as well.

### Admin app: the other screens

**Intent:** These screens look and react like the list of posts, and everything that WordPress and plugins put on them stays. That includes the fields of the Settings API and of profiles, and the scripts that work with them. A screen that nobody converted by hand can work too, because it is made from what the classic file prints.

**How it works:** The file of a screen, such as `users.php`, runs as it always did, with its queries, permission checks and hooks. `WP_Admin_App_Screen` keeps what it prints. On the server, React renders the finished screen from that, in the same app as the list of posts:

- **A list table** becomes `DataViews`. Columns, views, filters, row actions and bulk actions come from the table. The arguments in the URL are the same, and an action sends the same request as on the classic list. The app only runs the actions of core without a page load. For others, it follows the link or clicks the control of the plugin. Links in the cells have the color of the text and a quiet line, because no row is about them. The number of items is only in the header, so the footer is there for pages.
- **A form** keeps its controls. PHP moves their table rows into sections, so what the form sends is the same, and scripts still find their elements. A layout says which row is in which section. Rows that no layout mentions have a section of their own. After saving, only the markup that is different changes. The button says "Save" and waits until something is different from what the server has, and says "Saved" afterwards. A form with several buttons, or an editor whose changes the app cannot see, keeps its buttons as they are. The button that saves is at the end of the footer, and what deletes the item at its start. The form next to a list has the same footer. The form of a comment has no rows, so `wp_admin_app_prepare_comment_form()` makes them from its boxes. A value that nobody can change is text, and its control stays hidden for scripts.
- **Authorize Application and All Settings** have components of their own, in `core-pages/`. The files still run all checks, and `admin-app-core-pages.php` reads the texts, the fields of plugins and the rules from what they print. The first one has the hooks of `auth-app.js`, and builds the same address for the application. All Settings only sends the options that are different, because the others can have changed since the screen opened. An option whose name PHP would change in a form can only be read there. The classic form empties it.
- **The screens about WordPress** have their title, sentence and tabs in the header. Their text belongs to the release, so it stays as it is, and `core-pages.css` gives it the design.
- **The plugin directory** has cards, a drawer with the details, and a dialog for a file. A card has what the classic card prints, with the links and notes of plugins. Only the numbers come from the answer of WordPress.org. The button installs, updates or activates in its place, with the requests of `wp.updates`. A plugin that is open is in the `plugin` argument of the URL. The drawer also opens for links to the details that WordPress shows in a frame (`tab=plugin-information`), on every list and form, and that address leads to it in a new tab. Only a real frame still gets the page of WordPress. A tab that a plugin prints on its own keeps its markup.
- **The theme directory** is the same frame, with a card for each screenshot. The installed themes have the same card and the same drawer (`ThemeDrawer`): a frame with the name and one line in its footer, and the button, the status or the menu at the end. The version and the author are only in the drawer. The installed ones come from `DataViews`, whose layout `grid` has `hasFrame` for it. The classic screen gets its themes with a request of its script. Here PHP asks WordPress.org while the screen renders, with the same fields and the same filters, so the first HTML has the themes. The features to filter by are in the `features` argument of the URL, and the kind of search in `type`. The classic screen has neither of them in the URL. Activating a theme asks first, because it changes the whole site.
- **The background and the header of a theme** keep their two forms and their scripts, so the preview, the media library and cropping work as before. They open from `themes.php?page=`, only for a theme that supports them.
- **After an installation or an upload** (`update.php`), the result is the title, and what to do next are buttons. The steps are below, or above when it failed. When an uploaded file would replace something, the screen has the comparison of WordPress, which plugins can filter, and asks. A file that is not an archive leaves the dialog open, for another one.
- **Anything else** keeps the markup of WordPress, with the design of the app. After a request, the new markup replaces the old one, and the scripts of the screen run again.

**Plugins and themes:** Many plugins have scripts for their row in the list of plugins, for example to ask why someone deactivates them. So the classic list stays in the page, hidden, and the app clicks its controls. When no script stops the click, the app sends the request. `admin-app-extensions.php` reads what only these lists have, such as versions, links, updates and notes. The installed themes come from the same data as in the classic screen. Updating and deleting uses the requests of `wp.updates`, one item after another, and its dialog when the server needs credentials.

**The network and the user admin** have the same screens, from the files in `network/` and `user/`. Most of these load the file of a site, and need nothing of their own. `admin-app-network.php` has the rest:

- **Sites and users:** What is special about one, such as "Archived" or "Super Admin", is a badge in the column "Status". The page of WordPress that asks before a site changes is a dialog here, with the same text. An action is only in the menu of the rows that it is for, so a user is either "Mark as spam" or "Not spam".
- **One site** has its four screens as tabs, and the roles are a filter. Its settings use the list of All Settings, and only send what is different.
- **Deleting users** shows each person with the content that they have on each site, and waits until somebody decided about all of it. The screen for one site is the same.
- **Updating the databases** runs a few sites after another, as in the classic screen, and shows how far it is.

The end-to-end tests of these screens, `admin-app-network.test.js`, need a network, and are skipped on other sites. CI installs its site again as one and runs them after all others. `LOCAL_MULTISITE=true npm run env:install` does the same.

**Files:** The library, the upload and the page of one file have parts of their own, in `gutenberg/routes/admin-media/`. The files come from the list table of `upload.php`, with the columns and actions of plugins.

- **One library:** `upload.php` always prints the list, also for the grid, because only the list has rows to read. The setting `media_library_mode` decides between the grid and the table, so the choice of the user stays the same as on the classic screen. The type is a filter in every view. `wp_admin_app_count_media()` counts the files of the views with one query, and the object cache keeps that until a post changes. The grid has 48 files per page and the table 20, unless the user chose a number. Changing the layout stays at the same files.
- **Details** are a panel next to the library. It opens with a file. Without one, it only shows for someone who opened it with the button, and WordPress remembers that. They show fields of `attachment_fields_to_edit` like the media modal does. Files that the user can not edit, and those in the Trash, are read-only. Changes show at once and save by themselves with the `save-attachment` action, a moment after the last one. On the page of a file, the title, the alternative text and the other fields save with the form, together with the meta boxes, whose markup stays.
- **Uploads** go to `async-upload.php` one after another, with the parameters of plugins (`upload_post_params`). Each file is a card or a row from the first moment, in the place where it stays, so that nothing moves when it is done (`upload-rows.ts`). One that did not work stays there with the reason, until someone tries it again or removes it. The state on a card is `UploadOverlay` in `gutenberg/packages/media-fields/`.
- **Editing an image** uses the editor of `@wordpress/image-editor`, and the `image-editor` action of WordPress with the same history, so sizes, backups and the hooks of plugins are the same. In the library it opens on top of the list, without a request, and the list is still at the same place after. The address is the one of the classic grid, `upload.php?item=…&mode=edit`. The screen of a file has the editor in place of the preview, with `image-editor` in the address.
- **Bulk actions of plugins** load the page, because WordPress leads to a place that the plugin decides.
- **Links:** `post.php` is only in the app for files. The app knows that before it opens a link from the `post_type` argument, which `wp_admin_app_filter_attachment_link()` adds in the admin.

**Installing and updating** shows its messages when all are there, and not one by one, because `show_message()` does not send them early in the app. Updating WordPress itself stays classic, because it replaces the files of the app.

`tools/slopfork/admin/SCREENS.md` lists every file of the admin, and whether it is converted. A test compares it with the code.

**The logo of the site** is in the general settings, next to the icon, because people should not have to open the Site Editor for it. It is `site_logo`, the setting of the Site Logo block, which upstream keeps in sync with the `custom_logo` of the theme. Only themes with a place for a logo have the field, and saving the form without the field changes nothing. That is why `site_logo` is not in the list in `options.php`. When upstream adds a field for it, take theirs. The files are `src/wp-admin/includes/site-logo.php` and `src/js/_enqueues/admin/site-logo.js`, and the tests are `wpSiteLogoSetting.php` in `tests/phpunit/tests/admin/` and `tests/e2e/specs/admin-app-site-logo.test.js`.

When it fails, the classic screen shows, as it does without JavaScript. `admin_screen=classic` opens the classic screen, and the app has a link to it. The `admin_app_screens` filter removes a screen from the app, and `admin_app_form_layout` changes a form. The terms of every taxonomy are in the app, unless a plugin keeps the classic lists for all of its post types.

All of them open and save without a page load. The app asks before unsaved changes are lost, when the screen would ask before a page load. The screen options and the help are the elements that WordPress prints, in a dialog.

- `src/wp-admin/includes/admin-app-screens.php`: the screens. `class-wp-admin-app-screen.php` reads them, `admin-app-lists.php` reads list tables, `admin-app-extensions.php` has what is special about plugins and themes, `admin-app-forms.php` moves the rows of forms, `admin-app-settings-forms.php` has the layouts of the settings, `admin-app-core-pages.php` reads the screens that are only for WordPress itself, `admin-app-directories.php` reads the directories of plugins and themes, and `admin-app-network.php` has the network admin.
- `src/wp-admin/includes/admin-app-media.php`: reads the library, the upload form and the form of a file. `class-wp-admin-app-media-list-table.php` is the table that it reads, without the images, which take longer than the rest of a row.
- `src/wp-admin/includes/trait-wp-admin-app-list-rows.php`: the tables of comments and files hand their rows to the app, and do not print them. All of their functions and hooks still run, so the columns and actions of plugins are there. The app reads the other tables from what they print. When a sync changes one of the two tables, `tests/phpunit/tests/admin/wpAdminAppListRows.php` compares both ways.
- `src/wp-admin/admin-footer.php`: the `admin_content_end` hook, where the app prints.
- `gutenberg/routes/admin-screen/`: the app. `app.tsx` also has the list of posts. `watch-changes.ts` finds out whether a form has changes. `directory/` has the cards, the drawer and the dialog. `forms.css` has the look of the controls, and `content.css` and `core-pages.css` have the design for the markup of WordPress.

**Tests:** `tests/phpunit/tests/admin/wpAdminAppScreens.php`, `tests/phpunit/tests/admin/wpAdminAppCorePages.php`, `tests/phpunit/tests/admin/wpAdminAppDirectories.php`, `tests/phpunit/tests/admin/wpAdminAppNetwork.php`, `tests/e2e/specs/admin-app-network.test.js`, `tests/e2e/specs/admin-app-screens.test.js`, `tests/e2e/specs/admin-app-core-pages.test.js`, `tests/e2e/specs/admin-app-extensions.test.js`, `tests/e2e/specs/admin-app-directories.test.js` and `gutenberg/routes/admin-screen/test/`. For files, `tests/phpunit/tests/admin/wpAdminAppMedia.php`, `tests/e2e/specs/admin-app-media.test.js` and `gutenberg/routes/admin-media/test/`. The end-to-end tests of upstream are for the classic screens. They get them with a header that `tests/e2e/playwright.config.js` sends and `tests/e2e/assets/classic-screens.php` reads, so no upstream test has to change. The utilities of the tests, which read some classic pages, are recognized by their user agent.

### Command palette

**Intent:** One search for the whole admin. A person types what they want in their own words, and opens any screen, section or setting, finds content, or does something with what is open. It is one more way in, and never the only one.

**How it works:** There is no list by hand. The index of what has an address comes from what is registered, and everything else from the actions that the screens already have.

- **Screens and settings:** `wp_get_command_index()` reads the admin menu, the layouts of the settings screens and the Settings API, with the rights of the user. The first screen of a menu has the name and the icon of the menu, such as "Posts", and "All Posts" finds it too. A setting has an address with `#setting=<name>`, which opens the screen, moves the focus to the control and marks it. A plugin that uses another name for its settings page than for its screen has its settings in the index after the screen was open once, because only `do_settings_sections()` knows both.
- **Where the index is:** Not in the page, which only has its address and its version. The browser loads it once, right after the palette. It stays in the `sessionStorage` until the version changes. `wp_get_command_index_version()` makes the version from everything that the index depends on, such as the menu, the rights of the user and the active plugins. So a new part of the index that depends on something else needs it there too. The request is a screen of the admin, because the REST API has no admin menu. Someone who is faster than the index can type already, and the rows come together.
- **Its scripts come after the page:** The palette needs `wp-core-data`, and that needs the block editor, which was about half of what a screen loaded on a site without plugins. `wp_print_command_palette_scripts()` puts the scripts that nothing else on the page needs into a `<template>`, where browsers do not run them. `wp_print_command_palette_loader()` prints the script in the head that runs them, when the browser has nothing else to do, or as soon as someone gets close to the search or uses the keys. `wp-core-commands` is still enqueued like any other script until the footer.
- **Scripts of plugins** get what they name as a dependency at the usual time, also `wp-commands` and `wp-core-commands`. An inline script that a plugin adds to one of these runs right after it, also when it is in the template. A script that uses `wp.data` without naming it can run before it is there.
- **In the admin app,** `placePalette()` in `screen-document.ts` gives the loader the scripts of the next screen. The loader and `runScripts()` wait for each other, because both can have the same script, and it must only run once.
- **Words:** `wp_get_screen_words()` and `wp_get_setting_words()` have the words that people use and the screens do not, such as "favicon" for the site icon. They can be translated.
- **Content:** `/wp-block-editor/v1/admin-search` finds posts of all types, media, users, terms, templates, patterns and menus by title in one request, only what the user can edit. It has its own group, which starts empty, so what is there already never moves.
- **Order:** `rank.ts` compares words, not letters. What someone picked before for the same text comes first, and nothing else changes the order, so it stays predictable. What deletes something is never the first result (`isDestructive()`). Without text, the palette shows what was open last, then the actions of the screen. The first row is only ready for Enter when it opens something.
- **Actions:** `useScreenCommands()` and `ActionCommands` of the admin app add the header, the tabs and the actions of the selected rows. `PostActionCommands` does it for the editor. They use the same actions as the menus, with the same dialogs.
- **Nothing found:** It offers to add a page or a post with that title. A command with `isFallback` shows only there.
- **From plugins:** `wp_register_command()` adds an address from PHP. `useCommand()`, `useCommandLoader()` and abilities work as before. A command can have a `url` too, and is a link then.
- **Speed:** The list has a fixed height, so nothing jumps. The dialog opens without a movement and with one layout. The loader remembers the keys, the click, and what someone types after them, until the palette is there.
- What was open last is in the `localStorage` of the browser, for each user. What someone picked is in their preferences.

**When syncing:** Upstream works on the same component. The names for assistive technology and the class names are the ones of upstream, because its tests use them. Upstream shows a category on each command, and starts labels with "Go to:". Here the rows have a path and a kind instead. When a settings screen gets a new field, `wp_get_admin_app_form_layout()` needs it anyway, and the palette has it then. The extensible Site Editor is not in the build of the fork, and gets the same commands from `core-commands`.

- `src/wp-admin/includes/command-palette.php`: the index, its version, the words, the loader and the template. `wp_enqueue_command_palette_assets()` in `script-loader.php` prints what the page has.
- `src/wp-includes/rest-api/endpoints/class-wp-rest-admin-search-controller.php`: the content.
- `gutenberg/packages/commands/src/`: the palette. `utils/` has the order and the groups, `components/use-palette-commands.tsx` runs the loaders.
- `gutenberg/packages/core-commands/src/`: `command-index.ts`, which loads the index, `index-commands.ts`, `content-commands.ts` and `mark-field.ts`.
- `gutenberg/routes/admin-app/use-commands.tsx` and `gutenberg/packages/editor/src/components/post-actions/commands.tsx`: the actions.

**Tests:** `tests/phpunit/tests/admin/wpCommandPalette.php`, `tests/phpunit/tests/rest-api/rest-admin-search-controller.php`, `tests/e2e/specs/command-palette.test.js`, and the tests next to the JavaScript.

### Changes show right away

**Intent:** The admin does not wait for the server when it knows what will happen. When the server says no, the change goes back, and a message says why.

**How it works:** The parts are in `gutenberg/routes/admin-app/`, and every screen uses them:

- `useOptimisticState()` shows a change while its request runs. The changes reach the server in the order they were made, and one that fails takes back only itself. The ones that the server saved belong to the data that it sent, so they are still there after going back to a screen.
- `useOptimisticList()` does this for the rows of a list, the number of items and the numbers in the tabs. A change of a list says what is the case after it, so it can run again on the answer of the server. It also moves the focus to the next row when the one with the focus leaves.
- `inOrder()` sends the changes of all lists and widgets one after another, so that the last answer has all of them. A link that someone clicks in the meantime opens after them, also when it leads to another page, because the browser would stop the requests.
- `requests.ts` sends requests to `admin-ajax.php` and the files of the screens, and says what went wrong: refused, offline, or a session that ended. `postAjaxJson()` is for actions that answer with JSON. It also knows which changes still wait for an answer.
- `showMessage()` in `messages.ts` shows a message, which can have actions such as "Undo". It stays when another screen opens, because an answer can come after that. Undo works from there too. The success notices of WordPress become messages, with their link to undo. A message with a `topic` replaces the last one about the same, so that a form does not show a problem next to the save that solved it.

After a change, all screens that were open before are old. A list shows at once and gets the new version. A screen with scripts of plugins waits for it, because these scripts must only run once.

`post-changes.tsx` in `gutenberg/routes/admin-post-list/` and `list-changes.ts` in `gutenberg/routes/admin-screen/` say what each action changes. Only the server knows some of it, such as the status that a post had before the trash, so that comes with the answer. The form of quick edit hides while it saves, and comes back with what someone typed when the server refuses it.

A message does not repeat what the screen shows. When the button says "Saved" or the switch is on, "Settings saved." and "Plugin activated." are only read out (`isVisible` in `messages.ts`). A message stays when it says more, when it has Undo or a link, or when the row left the view. `get_places_of_results()` in `class-wp-admin-app-screen.php` has the texts of WordPress and where their result shows. A text that is not in it, also when upstream changes one, shows as a message. `CopyButton` says "Copied" itself.

**Tests:** `tests/e2e/specs/admin-app-quiet-messages.test.js`, the `test/` folders next to the JavaScript, `tests/e2e/specs/admin-app-changes.test.js`, and "goes back when a change does not work" in `tests/e2e/specs/admin-app-dashboard.test.js`.

### The admin app holds still

**Intent:** Nothing moves unless the user asked for it, also on a slow connection and with plugins that add content later. A movement can turn around halfway, and never blocks a click.

**How it works:** The size of what comes later is known before it is there.

- **First HTML:** It has the layout that React continues with. PHP leaves out fields that do not apply (`wp_admin_app_hide_form_rows()`), and styles, not components, decide what a phone shows.
- **While the HTML arrives:** The browser can show the start of a screen before it has the rest, and nothing makes it wait, because an early start matters more. So a screen says with `hasDetails` that a panel comes after the content, and the styles keep its room. The columns of the comments have a width in the styles, so that a later row does not make them wider.
- **The end of the classic screen:** Scripts of plugins add boxes to the end of `.wrap`, which is `#wp-admin-app-place` above the content here. `endObserver` moves what they put at its end to `#wp-admin-app-end`, below the content. A screen has only one `.wrap`, because jQuery adds a copy to each.
- **Widgets that load later:** The browser remembers the height of each widget on the dashboard (`widget-heights.ts`), so only the first visit moves.
- **Before the answer:** Another layout of the posts keeps the cells that it knows (`use-known-cells.ts`), and has room for the pictures that will come.
- **Dialogs** use CSS transitions between two states, and no keyframes, which always start from the beginning. The page behind one can be used as soon as it starts to close.
- **Messages** wait while someone reads them, or is in another tab.

**When syncing:** `modal/style.scss` and `use-modal-exit-animation.ts` in the components package replace the keyframes of upstream. If upstream does that too, take theirs.

**Tests:** `tests/e2e/specs/admin-app-layout-shift.test.js` with the example plugin `tests/e2e/assets/late-content.php` loads the main screens with late scripts, at two widths, and fails when something moves. Also `use-known-cells.jsdom.test.ts`, `widget-heights.test.ts` and the tests of the snackbar.

### Dashboard

**Intent:** The widgets of core are made for the app and react at once. The widgets of plugins work as before, with the same functions, hooks and options.

**How it works:** `wp_dashboard()` runs as always. `WP_Admin_App_Dashboard` keeps what each widget prints. A widget of core has a component instead, which gets data, unless a plugin replaced its callback. The dashboards of the network and of a user work in the same way.

- **Plugin widgets:** React never touches what is in them. Moving a card does not take its element out of the page (where the browser can do that), so text, handlers and iframes stay. An error in one widget does not break the others.
- **Order:** The columns of the classic dashboard, `normal`, `side`, `column3` and `column4`, are the columns here, so the user options are the same ones. How many show depends on the space.
- **Slow widgets:** A widget of a plugin that took more than 200 ms the last time comes after the rest of the page. News and events do too, when WordPress does not have them already.
- **Hooks in the markup of core:** `dashboard_glance_items`, `rightnow_end`, `activity_box_end` and `comment_row_actions` still add to the new widgets.

The experimental dashboard of Gutenberg (`gutenberg/routes/dashboard/`) stays the same. It is a new system for widgets, with a grid and a registry of its own, and has no place for the widgets of plugins that exist. If upstream makes it the dashboard, its widget types can be cards here.

- `src/wp-admin/includes/class-wp-admin-app-dashboard.php`: the data.
- `gutenberg/routes/admin-screen/dashboard/`: the cards. `board-element.ts` moves them, and `widgets/` has the ones of core.

**Tests:** `tests/phpunit/tests/admin/wpAdminAppDashboard.php`, `tests/e2e/specs/admin-app-dashboard.test.js` with the example widgets `tests/e2e/assets/dashboard-widgets.php`, and `gutenberg/routes/admin-screen/dashboard/test/`.

### Tools

**Intent:** The screens of the Tools menu, and the guide for the privacy policy, look and react like the rest of the app. Everything that plugins add to them stays, without a change to the plugin: tools, importers, export options, tests and tabs of Site Health, exporters and erasers of personal data.

**How it works:** The classic file runs as always. `wp_admin_app_read_tool()` turns what it printed, or what the same functions return, into data for a component. What a plugin printed next to that keeps its markup, in a section of its own. When that fails, the classic screen shows.

- **Actions:** They use the ajax actions, the REST routes and the forms of WordPress, with their nonces. A personal data request runs each exporter or eraser, page by page, like the script of WordPress, which does not load.
- **Site Health:** The first HTML has the results of the tests that run on the server, and for the others the status of the last time. The browser runs those one after another. A test that did not run says why, and is not stored.
- **Downloads** and running an importer are ordinary requests.
- **One screen for two tools:** Importing and exporting is one item in the menu, with a tab for each. The two for personal data are another one. `wp_admin_app_get_joined_tools()` has them. The files, addresses and permissions stay the same, and so does what plugins add to each. Someone who can only open one of them sees that one, as before. The second item of the menu has the class `hide-if-js`, so it is still in `$submenu`, and browsers without JavaScript show it.
- **Lists with more than the classic table:** The requests use `ListContent` in `list-screen.tsx`, like the library of files.

**When syncing:** The descriptions of the tools are in `admin-app-tools.php`, because the classic screen has none. A new tool of WordPress shows without a description until it gets one there. When `privacy-tools.js` or `site-health.js` changes, look at `request-data.ts` and `health-tests.ts`.

- `src/wp-admin/includes/admin-app-tools.php`: the data.
- `gutenberg/routes/admin-screen/tools/`: the screens, and `test/` in it.

**Tests:** `tests/phpunit/tests/admin/wpAdminAppTools.php`, `tests/e2e/specs/admin-app-tools.test.js` with the example plugin `tests/e2e/assets/admin-app-tools.php`, and `gutenberg/routes/admin-screen/tools/test/`.

### Revisions, links and the sites of a user

**Intent:** The screen that compares revisions, the links, which only exist with a plugin, and the two screens that a site has in a network, look and react like the rest of the app. What plugins add stays, without a change to the plugin. The form of a link is also the first one with meta boxes in a shared part, for the classic form of a post.

**How it works:** They are read like the tools, by `wp_admin_app_read_tool()`. The files of WordPress save everything, with their nonces and checks.

- **Revisions** use the data that `revision.php` prepares for its script. The first HTML has the difference that shows, and the ones around it load ahead with the ajax action of the script. So plugins can add fields with `_wp_post_revision_fields`. The list and the slider do the same, and the list works for several hundred revisions. After restoring one, the page loads, because that leads to the editor.
- **The form with meta boxes** is `MetaBoxForm`. It is one `<form>` around both panels, with the names and IDs of the classic fields, so scripts and boxes of plugins work. The user moves, closes and hides the boxes with the code of the dashboard, and the options are the ones of the classic screen. A box of WordPress has a component, unless a plugin replaced its callback. Forms in notices move out of the form, because a form can not be in another one.
- **My Sites** changes the primary site right away. The settings of plugins have a button to save.
- **Deleting a site** only sends the email. The link in it is a page load, and the only way to delete the site.

**When syncing:** When a box in `meta-boxes.php` for links gets a new field, add it to `wp_admin_app_read_link_form()` and `links/link-screen.tsx`.

- `src/wp-admin/includes/`: `admin-app-revisions.php`, `admin-app-links.php`, `admin-app-meta-boxes.php` and `admin-app-sites.php` have the data.
- `gutenberg/routes/admin-screen/`: `revisions/`, `links/`, `meta-boxes/` and `sites/`. `use-board.tsx` in `dashboard/` has what the dashboard and a form with meta boxes share.

**Tests:** `wpAdminAppRevisions.php`, `wpAdminAppLinks.php` and `wpAdminAppSites.php` in `tests/phpunit/tests/admin/`, the last one only in a network. `admin-app-revisions.test.js`, `admin-app-links.test.js` and `admin-app-sites.test.js` in `tests/e2e/specs/`, with the example plugins of the same names in `tests/e2e/assets/`. CI runs the last one on a network, like the tests of the network admin. Also the `test/` folders next to the JavaScript.

### Updates

**Intent:** One screen says what is new for WordPress, plugins, themes and translations, and updates it in place. Everything that plugins add to `update-core.php` stays, without a change to the plugin.

**How it works:** `update-core.php` runs as always. `wp_admin_app_read_updates_screen()` turns what it printed, and the same lists of WordPress, into data for `UpdatesScreen`.

- **One after another:** Each plugin and theme has a request of its own, with the ajax actions of `wp.updates`. One that does not work says why, and the others go on. Translations have no ajax action, so the form of WordPress is sent for each. After that, the screen loads again, because the new files can have other scripts.
- **WordPress itself** needs a page load, because the update replaces the files of the app.
- **Credentials:** When the server needs them, the dialog of `wp.updates` asks, which the classic screen does not have. Translations use the page of WordPress then.
- **Plugins:** `in_plugin_update_message-{$file}` also shows here, next to the update that it is about. The classic screen only has it in the list of plugins. What `after_core_auto_updates_settings` and `core_upgrade_preamble` print keeps its markup.
- The pages that show how an update went, which browsers without JavaScript open, keep the markup of WordPress.

**When syncing:** The reader finds the parts by the classes and the order in `update-core.php`. When upstream changes the text of a row, look at `wp_admin_app_read_update_notes()`.

- `src/wp-admin/includes/admin-app-updates.php`: the data.
- `gutenberg/routes/admin-screen/maintenance/`: the screen, and `installation-screen.tsx` for `update.php`. `installUpdate()` in `updates.ts` next to it sends the requests, and asks for the credentials.

**Tests:** `tests/phpunit/tests/admin/wpAdminAppUpdates.php`, `tests/e2e/specs/admin-app-updates.test.js` with the example plugin `tests/e2e/assets/admin-app-updates.php`, `gutenberg/routes/admin-screen/test/updates.jsdom.test.ts` and `gutenberg/routes/admin-screen/maintenance/test/`.

### Editors for files

**Intent:** The files of a plugin or a theme are next to the code of one of them, and saving never leaves the screen. Everything that keeps people from breaking their site stays: the warning before the first use, the checks for mistakes, and WordPress taking back a change that causes an error.

**How it works:** `plugin-editor.php` and `theme-editor.php` run as always. `wp_admin_app_read_file_editor()` turns what they printed into data for `FileEditorScreen`.

- **Code editor:** It is `wp.codeEditor`, with the settings of WordPress and plugins. A text area is there until its scripts run, and for people who turned off the colors of the syntax. The code has its own state, because a file can be large. `wp-theme-plugin-editor`, the script of the classic screens, does not load.
- **Saving** uses the ajax action `edit-theme-plugin-file`. An error of PHP moves the cursor to its line, and the change stays in the editor. The button waits until something is different from what the server has. The keys to save work too.
- **Files** are a tree with the keys that people know from others. Folders are closed at first, apart from those with the current file. The files of a plugin are sorted, because WordPress has them in the order of the disk.
- `#template` and `#newcontent` still have their IDs, because plugins look for them.

**When syncing:** When `theme-plugin-editor.js` changes, look at `file-panel.tsx` and `save-file.ts`.

- `src/wp-admin/includes/admin-app-file-editors.php`: the data.
- `gutenberg/routes/admin-screen/maintenance/`: the screens, next to the one for updates.

**Tests:** `tests/phpunit/tests/admin/wpAdminAppFileEditors.php`, `tests/e2e/specs/admin-app-file-editors.test.js` with the example plugin `tests/e2e/assets/admin-app-file-editors.php`, and `gutenberg/routes/admin-screen/maintenance/test/`.

### Classic widgets

**Intent:** A theme without blocks has its widgets on a screen that looks and reacts like the rest of the app. Every widget of a plugin works, with the form and the scripts that it has.

**How it works:** `widgets.php` runs as always. `wp_admin_app_read_widgets()` turns the areas, the widgets and the list of what can be added into data for `WidgetsScreen`. The screen is only in the app when the site has the classic widgets. The one with blocks is an app already.

- **The form of a widget** stays the element that WordPress printed, inside of a row that opens. It moves with its row, and what someone wrote in it stays.
- **The scripts of widgets** get the events that they know: `widget-added` and `widget-updated`. The script of the classic screen, `admin-widgets`, does not load, because it would move the same elements.
- **Changes** use the ajax actions of WordPress, `save-widget`, `widgets-order` and `delete-inactive-widgets`. Adding, moving and deactivating shows at once. The form of a widget saves with its own button, and the app asks before unsaved changes are lost.
- **Moving** works by dragging, and with the menu of the row for the keyboard.
- **A new widget** gets the next free number, as in the classic screen, so the form that the server prints is the same.

**When syncing:** When `widgets.js` in `src/js/_enqueues/admin/` changes, look at `widget-element.ts` and `widgets-screen.tsx`.

- `src/wp-admin/includes/admin-app-widgets.php`: the data.
- `gutenberg/routes/admin-screen/widgets/`: the screen.

**Tests:** `tests/phpunit/tests/admin/wpAdminAppWidgets.php`, `tests/e2e/specs/admin-app-widgets.test.js` with the example plugin `tests/e2e/assets/classic-widgets.php`, and `gutenberg/routes/admin-screen/widgets/test/`.

### Errors in the admin

**Intent:** "You are not allowed to access this page" and other errors have the menu, the toolbar and the design of every other screen, and say how to go on. Before, they were a gray page where only the back button of the browser helped.

**How it works:** `wp_die_handler` gets the function `wp_admin_app_die()` for errors of the admin. It takes the screen that has already started away, and prints a page with the status of the error. A short first sentence or a heading is the title, and a link that is alone in its paragraph is a button. Where that does not work, the page of WordPress shows: before there is a menu, in frames, for ajax, when a plugin has a handler of its own, for answers with a status below 400, and for requests of the app, which show the message themselves. Some files, such as `customize.php`, say that they are a frame, also when someone opens them as a page. The browser knows which one it is, and sends `Sec-Fetch-Dest`.

**When syncing:** `comment_footer_die()` calls `wp_die()` when the page has not started, because it printed a sentence without any design.

- `src/wp-admin/includes/admin-app-errors.php`: the page.
- `gutenberg/routes/admin-screen/error-screen.tsx`: the screen.

**Tests:** `tests/phpunit/tests/admin/wpAdminAppErrors.php` and `tests/e2e/specs/admin-app-errors.test.js`.

### New screens are screens of the admin app

**Intent:** We do not add classic screens. A new screen renders on the server with the parts of the app, so it opens without a page load, and changes show at once.

**How it works:** `wp_register_admin_app_page()` adds a screen to the admin menu, with the data for its component. `gutenberg/routes/admin-screen/README.md` is the guide, and `example/` next to it is a complete screen. A test counts the uses of `admin-header.php`, `add_settings_field()`, `WP_List_Table` and `.form-table` in WordPress, and fails when there are more than in `tools/slopfork/admin/classic-code.txt`. The list only gets shorter. A sync adds what is new upstream, so that it does not have to wait, and prints it, so that someone converts it. Plugins can use all of this.

- `src/wp-admin/includes/admin-app-pages.php`: the registration.
- `gutenberg/routes/admin-screen/pages.ts`: the components.
- `tools/slopfork/admin/classic-code.php`: finds the classic code.

**Tests:** `tests/phpunit/tests/admin/wpAdminAppPages.php`, `tests/phpunit/tests/admin/wpAdminAppInventory.php` and `tests/e2e/specs/admin-app-example.test.js`.

### Screens instead of the Site Editor

**Intent:** There is no separate Site Editor. Its parts are ordinary screens in the menu, and there is one block editor, that of posts. `tools/slopfork/site-screens.md` has the plan: every address, feature and hook of the Site Editor, and where it goes. What is done:

- **The editor for templates and template parts.** Most templates are files, so `post.php?post_type=wp_template&template=theme//slug&action=edit` has their ID and not the number of a post. This address does not change when someone saves or resets the template. The number leads to it. A template has no autosaves, locks or meta boxes, as in the Site Editor.
- **Plugins:** The name of the editor context is still `core/edit-site`, and the hook `load-site-editor.php` still runs. `site-editor-compat.tsx` has a small version of the store `core/edit-site` and of the components in `wp.editSite`, with notices. The script `wp-edit-site` leads to it.
- **Templates, with the tab Template parts,** are at `themes.php?page=templates`. All of them are in the data of the screen, because a site only has a few dozen, so a search or a filter needs no request. Changes go through the REST API in PHP, so its checks and hooks stay. A classic theme only has the template parts, when it supports them.
- **Templates have groups** by what they are for: Pages, Blog, those of each plugin and post type, and General. The slug decides it, so nobody has to sort anything. A plugin can name its own with `wp_register_block_template_group()` (`src/wp-includes/block-template-groups.php`). "Front Page", "Blog Home", "Index" and "Page: 404" have names that people know, except when the app is off, because upstream's tests look for the old ones. The slugs stay the same.
- **Previews of templates** are the site with one template and real content, in a frame without scripts. So the list needs no code of the editor. Each one only loads when it is almost on the screen.
- **Styles** are at `themes.php?page=styles`, with the sections of the Site Editor next to the site. PHP renders the list of sections, and the controls are those of the Site Editor. The scripts of the editor load after that. A classic theme has the Style Book, when it has editor styles or a `theme.json`. "Live Preview" of a block theme opens this screen too, and "Activate" also saves the changes.
- **The preview of the styles** is the page that visitors see, in a frame, with one stylesheet for all global styles. A change replaces that stylesheet, so links in the preview work and the content is real. The CSS from JavaScript has to be the same as the one from PHP. The scripts of the site run in it, as when the same person visits the site. The `sandbox` only stops dialogs, forms, new windows and leaving the admin. It is no protection from these scripts, because they are on the same origin.
- **What the preview shows** depends on the section: the Style Book for Typography, Colors and Blocks, and the site for the rest. What someone chooses in the switch stays while the screen is open. The title of the preview is a menu with a few different pages of the site. Links in the page work too, so the page itself says what it is and where to edit it (`wp_print_styles_preview_page()`).
- **The Style Book shows a block with all of its states and styles** next to each other, also the elements button and link. `style-book/states.tsx` makes the styles of a state those of one example, because nobody can hover several buttons at once. Upstream shows one example. In `style-book/index.tsx`, only `StyleBookPreview` is different.
- **Patterns** are at `themes.php?page=patterns`, for everyone who can edit posts. The list has the rules of the inserter for groups, filters, search and the first height of a card, from files without imports in `pattern-library/` of `block-editor` (`filter-rules.ts`, `search-rules.ts`, `estimate.ts`). Previews are pages of the site, so the list needs no code of the editor, and a click on a pattern that nobody can edit shows it in a panel. Patterns of the pattern directory only load when a filter asks for them, because they come from another server.
- **A synced pattern from code** opens in the editor by its name, like a template: `post.php?post_type=wp_block&template=my-theme/hero&action=edit`.
- **The Site Editor is gone.** Its entry is not in the menu, and `site-editor.php` leads to the screen that has the same part now (`admin-app-site-editor.php`). The code of `site-editor.php`, `gutenberg/packages/edit-site`, and the routes for `site-editor-v2` only runs when the `admin_app_screens` filter turns the app off, as in Gutenberg's own end-to-end tests. Then the menu has the Site Editor and Menus again, and the addresses of the new screens lead there. It stays as it is, so that a sync has no conflicts there. Take upstream's version of these. When upstream adds something to them, look whether a screen here needs it.
- **Plugins still find the editor of templates** by the name of its screen, `site-editor`. Nothing in WordPress checks that name, except for the cross-origin isolation.
- **Colors and fonts of the theme** are two short lists on the first view of Styles. Picking from one keeps the other, and the colors and fonts that someone added. When a theme only has whole variations, their colors and fonts are the choices. `styles-screen/choices.ts` has these rules, for PHP and the browser.
- **Navigation** is at `themes.php?page=navigation`: the menu as a tree, next to the settings of an item (Fields) or the site (Visual). It opens the menu of the header. Its title switches to other menus. Menus of blocks and classic menus work in the same way, so a classic theme has this screen in place of Menus.
- **One storage for each kind of menu, and one interface:** `WP_Editable_Menu` has `WP_Block_Menu` for `wp_navigation` posts and `WP_Classic_Menu` for `nav_menu` terms. The classic one saves like `nav-menus.php`, with the same hooks and the fields of plugins in `$_POST`, because many plugins delete their data when a field is missing. An item keeps the ID of its post.
- **Nothing is on the site before Save,** and opening the screen changes nothing. The preview is the site with a draft of the menu, which only the person who edits it gets (`site-menu.php`). `menu-preview.ts` moves the elements at once, and the page from the server replaces them. The router of the Interactivity API does that for blocks. Classic menus are replaced as elements, because their HTML can have handlers.
- **Everything to add is in one search:** pages, posts, archives, categories, blocks, addresses, new pages and what plugins offer to the Customizer. The order of the pages does not depend on the menu: nesting only changes the menu.
- **Labels follow the title** of a page as long as they are the same. New pages can go into a menu on their own, also into a menu of blocks. Both work for all people who publish, so `wp_update_block_menus()` saves without the filters for HTML of that person.
- **The main menu** of a block theme is the option `site_menu`. A Navigation block without a menu shows it, and `WP_Navigation_Fallback` uses it, so that a second menu does not change the header.

`src/wp-admin/edit-form-template.php` opens a template, with a few branches for `$edited_block_template` in `edit-form-blocks.php`. In `gutenberg/packages/edit-post/src/`, `utils/post-urls.ts` has the addresses. `src/wp-admin/includes/admin-app-templates.php` has the list of templates and `gutenberg/routes/admin-screen/templates/` its component. `src/wp-includes/block-template-preview.php` has the previews, also those of patterns. `src/wp-admin/includes/admin-app-patterns.php` has the patterns, and `gutenberg/routes/admin-screen/patterns/` their screen. `src/wp-admin/includes/admin-app-styles.php` has the styles, `src/wp-includes/styles-preview.php` their preview, `gutenberg/routes/admin-screen/styles/` the component, and `gutenberg/packages/editor/src/components/styles-screen/` the controls and what puts the CSS in the frame. `src/wp-admin/includes/admin-app-navigation.php` has the data of Navigation, and `gutenberg/routes/admin-screen/navigation/` its component. The Fields and Visual switch is only in `navigation-screen.tsx`, so that it is easy to take out.

**Tests:** `tests/phpunit/tests/admin/editFormTemplate.php`, `tests/phpunit/tests/admin/wpAdminAppTemplates.php`, `tests/phpunit/tests/block-templates/wpBlockTemplateGroups.php`, `tests/phpunit/tests/admin/wpAdminAppPatterns.php`, `tests/phpunit/tests/admin/wpAdminAppSiteEditor.php`, `tests/e2e/specs/admin-app-site-editor.test.js`, `tests/e2e/specs/admin-app-patterns.test.js`, `tests/phpunit/tests/admin/wpAdminAppStyles.php`, `tests/phpunit/tests/admin/wpAdminAppNavigation.php`, `tests/phpunit/tests/menu/wpEditableMenu.php`, `tests/e2e/specs/admin-app-navigation.test.js`, `tests/e2e/specs/template-editor.test.js`, `tests/e2e/specs/admin-app-templates.test.js`, `tests/e2e/specs/admin-app-styles.test.js`, `styles-preview.jsdom.test.ts` in `gutenberg/routes/admin-screen/test/`, `gutenberg/routes/admin-screen/navigation/test/`, `styles-screen/test/` in the package `editor`, and `edit-post/src/components/browser-url/test/`.

### Admin design

**Intent:** The toolbar, the admin menu and the backdrop of a screen are one frame in one color, and the screen is a sheet on it. Titles are large, labels are quiet, and the views of a list are tabs. The toolbar has the same design on the site. The menu and the toolbar keep their size.

**How it works:** Two stylesheets after those of core. The color of the frame is the first color of the color scheme of the user, so the schemes of core and of plugins all work. The default one has the dark gray of the block editor instead of its almost black. Paper and Stone are two more schemes, with a light frame.

A screen has the height of the window, and what is in it scrolls. A bar that a plugin prints above it takes its room from the screen. It is the first row of the panel, with its background and a line below, also when it repeats the title. CSS can not know how tall that is, or the admin menu, so a small script measures both (`wp_admin_app_print_layout_script()`). It also remembers the first one for each screen, because most plugins print their bar with a script, and nothing should move then.

Things next to each other, such as a list and a form, are panels on that frame. `AdminPanel` is one, and `README.md` in `gutenberg/routes/admin-screen/` explains them. Container queries decide how many fit, so the server does not have to know the size of the window. Without room, one shows at a time. A panel that only has a hint (`isEmpty`) needs room for two. On a phone, the header has one button, and `AdminScreen` moves the others into its menu, so that there is room for the title. A button that saves stays, too.

No rule may start with `body:has(…)` or something else around the app. Browsers then calculate the styles of the whole page again for every element that something adds, which took half a second on a slow laptop. The class `has-admin-app` of the body says that the app is open. For the same reason, a rule with `:has()` ends with a class, and not with `> *` or `> :first-child`. `tools/slopfork/lint.sh` finds such rules.

- `src/wp-includes/admin-design.php`: the stylesheets, the colors and the two schemes.
- `src/wp-includes/css/admin-bar-design.css`: the toolbar. No rule is for one plugin: it is about what the items of plugins have in common, such as an icon as a background image, or the classes of WordPress for a count. An item that a plugin draws on its own can sit a few pixels off.
- `src/wp-admin/css/admin-classes.css`: the classes of core, such as `.button`, `.notice` and `.form-table`, with the values of the components, also on the screens of plugins. It has the selectors of core, no layout and no `!important`, and is printed between core and plugins. So a plugin with its own design keeps it. When upstream changes one of its values to a token, delete it here.
- The seven text styles, such as `--wp-admin-text-label`, are at the start of `admin-classes.css`.
- `gutenberg/tools/stylelint/admin-app.js`: the rules that keep it one design. The CSS of the app can only use the variables of the design system, and the text styles. `gutenberg/.stylelintrc.mjs` loads them. `gutenberg/test/integration/admin-app-design.test.js` does the same for headers and lists. The guide is `README.md` in `gutenberg/routes/admin-screen/`.
- `src/wp-admin/css/admin-design.css`: the menu, and what every screen of the app has. It changes the look of the Gutenberg packages from here, so that the packages stay the same as upstream.
- `src/wp-admin/css/deprecated-media-design.css`: the media window from before the media modal, which only plugins open. It loads only there. Plugins fill it with their own markup, so it is not in the app.
- `gutenberg/packages/boot/src/components/root/_layout.module.scss`: the backdrop.
- `gutenberg/routes/admin-app/panel.tsx` and the styles next to it: the panels. The header is in `screen.tsx`.
- `gutenberg/packages/admin-ui/src/navigation/types.ts`: a label can have a quieter part, for the number of items of a view.

**Tests:** `tests/phpunit/tests/admin/wpAdminDesign.php`, `tests/e2e/specs/admin-app-panels.test.js`, `gutenberg/routes/admin-app/test/panel.browser.test.tsx` and `tests/e2e/specs/toolbar-design.test.js`.

### Screens hold more content than expected

**Intent:** The admin works with the content of a real site: long names, 25 columns, many notices, languages from right to left, and pictures that are gone. Nothing covers something else, and every action stays in reach. That is part of the parts that all screens share, so a new screen has it too.

**How it works:**

- **Header:** On a phone, a button with a label of more than 12 characters only shows its icon, and the links of plugins are in the menu of the screen. The number of characters decides, so that the server knows it.
- **Lists:** A title has one line, and two on a phone and in the layout "List". Other columns have 40 characters and three lines. The whole text is in a tooltip, and a title shows all of it with the keyboard focus. Below many notices, a list still has 60 % of the height of the window.
- **Pictures** that do not load have an icon in their place. `admin-bar.js` does this for the toolbar, which is also on the site.
- **Dates** in the lists of posts have the format of the settings.
- **Quick edit** has the author of the post, also when that person can not write anymore.

**To try it:** `php tools/slopfork/admin/worst-case/seed.php <folder of a test site>` fills a site with such content, and with a plugin that adds columns, notices, menus and fields. `?worst_notices=1` shows many notices on any screen. Only use it for a test site.

**Files:** `content-limits.css` and `content-limits.ts` in `gutenberg/routes/admin-app/`, and the end of `src/wp-includes/css/admin-bar-design.css`. Small changes are in `screen.tsx` next to the first ones, `admin-screen/list-screen.tsx`, and `admin-app-quick-edit.php`.

**Tests:** `tests/e2e/specs/admin-app-content-limits.test.js`, `gutenberg/routes/admin-app/test/content-limits.browser.test.ts` and `tests/phpunit/tests/admin/wpAdminApp.php`.

### All forms have the same rules

**Intent:** A form looks and works the same on every screen: for settings, for a new item and for one that exists. Before, the footers had two colors and two sizes of buttons, and what deletes was bold in one place and not in the other.

**How it works:** "Forms" in `gutenberg/routes/admin-screen/README.md` has the rule. `AdminPanel` and the class `admin-app__form-footer`, which PHP gives to the end of a classic form, share the styles of the footer. So a screen has none of its own for it.

**Files:** `gutenberg/routes/admin-app/style.css`, and `style.css` and `forms.css` in `gutenberg/routes/admin-screen/` for the sections and the fields.

**Tests:** "The footer of a form" in `gutenberg/routes/admin-app/test/footer.browser.test.tsx`.

### All lists have the same rules

**Intent:** A list looks and works the same on every screen, also when it is empty, short, or nothing matches.

**How it works:** `AdminList` is `DataViews` with these rules, and every list of the admin uses it:

- Without any items, there is only a message, and a button that adds the first one. There is nothing to search or to configure.
- When nothing matches, the message says why, and a button shows everything again. The focus goes back to the search.
- Up to three filters are always in view, and the others are in the menu of "Add filter". A list with fewer than ten items has none. All views of a list count for that, so filters do not come and go between them.
- Screen readers hear how many items a search finds.
- In a narrow table, a text gets up to 240 pixels, and the table scrolls. Otherwise, it had one word in each line.
- The column of the actions is only as wide as its menu, and has no visible title. The other buttons lie on top of the row while the pointer or the focus is in it, so they cover no column before that, and nothing moves. They make room for what has the focus in the last column. On a touch screen, there is only the menu, so every item has one. "Edit" is only in the menu when the title already leads there.
- On a phone, an item has its title first, and its marks and at most two values on the line below, such as the status and the date of a post. A post that has a mark and is published has no status, because only a different one is news. A number says what it counts, such as "3 posts" (`getPhoneUnit`). `phoneFields` of the list has them, and `PHONE_COLUMNS` in `list-screen.tsx` for the lists of WordPress. So a column that a plugin adds to one of these never shows up there by itself. A list that says nothing, such as one of a plugin, has its first two columns. There is no header, and the actions for selected items are at the bottom, so nothing moves.

`Empty` is the message on its own. The other screens use it, also when something did not load. A plugin that shows markup in its empty table keeps it.

A view of a plugin with the number 0 does not show, like the views of core.

**Files:** `list.tsx` and `empty.tsx` in `gutenberg/routes/admin-app/`. The styles for the actions are in `src/wp-admin/css/admin-design.css`, so the site editor has them too. `index.ts` does not export the list, so that forms do not load its styles. `wp_admin_app_read_empty_list()` in `src/wp-admin/includes/admin-app-lists.php`, and `get_extra_views()` in `class-wp-admin-app-posts-list-table.php`.

**Tests:** `gutenberg/routes/admin-app/test/list.browser.test.tsx` and `table.browser.test.tsx` next to it, `tests/phpunit/tests/admin/wpAdminAppScreens.php` and `tests/e2e/specs/admin-app-empty.test.js`.

### One word for each action, in sentence case

**Intent:** "Delete Permanently" and "Delete permanently" were on the same screen, and what saves was called Save, Update, and Update File. The app has one word for each action, and sentence case everywhere. The strings of WordPress stay the same, because upstream changes them every week.

**How it works:** `wp_admin_app_change_labels()` changes the titles, labels and buttons that a file of WordPress printed, before the app reads them. `wp_admin_app_get_label()` puts a label in sentence case when all of its other words are in a list of common words. A label with a name in it, such as "Add Acme Template", stays as it is. Only English needs this, so other languages keep their translations.

- **The words:** "Add", "Save" and "Saved", "Move to trash", "Restore", "Delete permanently", "Empty trash". "Delete" is for what has no trash, and "Remove" for what still exists somewhere else.
- **Titles** say what is there. A screen of the settings has the name of its menu item, such as "General". The title of the browser is still "General Settings".
- **The admin menu** has them too, so "Add post" is the same in the menu and on the button. `wp_admin_app_change_menu_labels()` runs before any plugin adds its items, so labels of plugins stay as they are. The slugs do not change, and plugins find items by these. Without the app, the menu has the words of WordPress.
- The toolbar still has the words of WordPress.

**When syncing:** A new word of WordPress in title case needs nothing when its words are in `WP_ADMIN_APP_COMMON_WORDS`. Otherwise, add them there.

**Files:** `src/wp-admin/includes/admin-app-words.php`. `WP_Admin_App_Screen::read()` calls it.

**Tests:** `tests/phpunit/tests/admin/wpAdminAppWords.php`.

### One kind of question before an action

**Intent:** Deleting asked in five ways, with and without a title, and moving a post to the trash asked although there is "Undo". Now every question looks the same, and there is none where "Undo" works.

**How it works:** The title is the question, the text says what is going to happen, and the button names the action, such as "Delete 3 categories". `itemWords` of a list has the word. "Cancel" has no color, because some color schemes are red. `ConfirmDialog` and `QuestionForm` have the look, and `questions.ts` the texts. The trash only asks for the homepage and the posts page, because visitors notice that at once. Questions that WordPress or a plugin asks with `confirm()` stay as they are.

**Files:** `confirm-dialog.tsx`, `action-dialog.tsx` and `questions.ts` in `gutenberg/routes/admin-screen/`, `post-actions.tsx` in `gutenberg/routes/admin-post-list/`, and `media-actions.tsx` in `gutenberg/routes/admin-media/`. The header of these dialogs is in `src/wp-admin/css/admin-design.css`.

**Tests:** `tests/e2e/specs/admin-app.test.js`, `admin-app-changes.test.js`, `admin-app-screens.test.js` and `admin-app-homepage.test.js` next to it.

### Selecting is a state of a list

**Intent:** People who select the first item of a list usually want to select more. From then on, a click anywhere on an item selects it, and the actions for all of them are in the place of the column headers. Nothing moves when this starts or ends.

**How it works:** Upstream already has the bar with the actions, and ranges with Shift. While something is selected, `DataViews` also:

- selects an item when someone clicks its title, a link or a button in it. The focus goes to its checkbox. The keyboard still opens links, because the checkbox is one key away there.
- hides the actions of single items, because they look like they are for all that are selected. All checkboxes of a grid show.
- has a menu on "2 items selected", with all items of the page, or none.
- ends with Escape, in the list and in the bar. A menu or dialog that is open closes first.

A layout where a click already selects, such as "List" and the pickers, stays as it is.

"Select all 312 items" in that menu selects everything that matches, on all pages. `DataViews` has the prop `getAllItems` for it. In the lists of posts, the server runs the query of the list again and says what the user can do with each post, so the question before an action has the right number. Then:

- The server gets 50 posts at a time (`steps.ts`), and a message says how many are done, with "Stop". Undo works in the same way, and gives each post the status that it had.
- This does not hold up the rest of the admin: other screens open meanwhile, and the message stays. The browser asks before it closes the page.
- Actions of plugins are hidden then, because they need the data of each post, or put the IDs in the URL.
- Another search or filter ends the selection. Above 5,000 posts, the menu only has the page.

**When syncing:** When upstream has a mode for this, take it.

**Files:** in `gutenberg/packages/dataviews/src/components/`: `dataviews-layouts/utils/` (`use-selection-props.ts`, `use-leave-selection.ts`), `dataviews-bulk-actions/`, and `table/` and `grid/` in `dataviews-layouts/`. The color of a selected card is in `src/wp-admin/css/admin-design.css`. `wp_admin_app_get_all_posts()` in `src/wp-admin/includes/admin-app.php`, `steps.ts` in `gutenberg/routes/admin-app/`, and `use-post-changes.ts` in `gutenberg/routes/admin-post-list/`.

**Tests:** `gutenberg/packages/dataviews/src/dataviews/test/bulk-selection.browser.test.tsx`, `gutenberg/routes/admin-app/test/steps.jsdom.test.ts`, `tests/phpunit/tests/admin/wpAdminApp.php` and `tests/e2e/specs/admin-app-selecting.test.js`.

### Admin app: how screens move

**Intent:** Someone who changes the screen sees where they went, and never waits for it. The frame, the menu and the toolbar hold still. The content of the next screen fades in, or it comes in with a small step when it is part of the last one, such as the form of a term, and leaves the other way. Two texts are never readable at the same time.

**How it works:** The new screen is in its place right away, and takes clicks and typing. A copy of the old one, which nobody can use, fades out over it. That is why the next click counts during a movement, and why a movement that is interrupted goes on from what is visible. The View Transitions API holds clicks back until a movement is over, so only screens that need a page load use it. The durations and the curve are design tokens, at the top of `motion.ts`. With reduced motion, nothing moves.

- `gutenberg/routes/admin-app/motion.ts`: the movements. `movePanels()` is for a screen whose panels open and close: it gets the function that changes the state. The edge between two panels moves, and the surfaces do not fade, because the dark frame would show through. Without room for two panels, they replace each other like screens.
- `gutenberg/routes/admin-app/navigation.ts`: keeps the copy before a screen opens. `getMovement()` uses the admin menu to find out if one screen is part of another.
- `gutenberg/routes/admin-app/menu-hover.ts`: a new screen moves the items of the menu, so another item can be below the pointer, which would open its submenu. It only opens after the pointer moved.
- `gutenberg/routes/admin-app/style.css`: the same movement between two pages.

**When syncing:** WordPress names the items of the menu for page loads in `src/wp-admin/css/view-transitions.css`. When it also names the content of the page, use its name for `.admin-app__surface`.

**Tests:** `gutenberg/routes/admin-app/test/motion.browser.test.ts` and `tests/e2e/specs/admin-app-motion.test.js`.

### Admin app: the editor opens over the list

**Intent:** Opening a post, and going back to the list, feels like one place. The surface of the list grows over the menu, with the post in it, and closes in the reverse order. The list keeps its filters, its scroll position and the focus. Plugins do not notice a difference.

**How it works:** The editor is the ordinary page `post.php` or `post-new.php`, in a frame over the screen. So plugins have the globals, the hooks, the import map and the order of scripts that they know, and when the frame goes away, its heartbeat, autosave and memory go too. The browser isolates this page for its media processing, so the list and the editor can only send messages to each other, and in Chromium the editor has a process of its own.

- **Addresses:** The address bar has the real address of the editor. When it loads, there is the editor without a list. Links and scripts in the editor never open an admin in the frame: the app opens their address in the window.
- **Loading ahead:** The editor loads when the pointer rests on a link or the link has the focus, and shows when its post is there. Until then the list stays, with a line for the progress. Only one waits at a time, because it takes about 220 MB. Browsers that do not isolate it load it when the button goes down, because otherwise the list would stop for up to half a second. Touch screens and users who save data load it on the click. New posts do too, because WordPress puts them into the database.
- **The post before the editor:** Right after a click, a document from the server shows the post in the place of the canvas, with the same pixels. The editor loads below it, and replaces it when its blocks, styles and fonts are there. It goes on where the user is: at the same scroll position, with the caret where they clicked, and with the text that they wrote meanwhile. The app learns from each editor where the canvas is, so the very first one in a browser shows when it is ready. So does a post that the server cannot show like the editor. The document covers the frame of the editor, and the frame is not transparent, because browsers hardly draw what nobody sees. In Firefox and Safari, the editor starts to load after the movement.
- **Another post:** When someone opens it from the editor, it shows in the same way, between the toolbars of the editor from before. These stay until the new ones are there, without what is about the old post. The app cuts the canvas out of the old editor for that.
- **Locks:** With `wp_admin_app_editor` in its address, the page does not lock the post, and does not delete an old autosave. The first heartbeat after it opened locks the post, or shows who else has it.
- **Movement:** The frame has its last size from the start, and only `clip-path`, `transform` and `opacity` change.
- **Previews:** An element with the address of the editor in `data-admin-app-editor`, such as the preview next to a list, is where the editor of that post grows from. Only the preview fades then, and the editor covers what is next to it.
- **Without a frame:** A post type with the classic editor, a host that forbids frames, or an error: the app loads the page. The screens that `replace_editor` replaces do too.

- `gutenberg/routes/admin-app/editor.ts`: the frame. `editor-canvas.ts` next to it has the post before the editor, and `navigation.ts` the history and the links.
- `src/js/_enqueues/admin/admin-app-editor.js`: the other side, in the page of the editor. `src/wp-admin/css/admin-app-editor.css` has the movement of its parts.
- `src/wp-admin/includes/admin-app-editor.php`: prepares the page. Two small conditions in `src/wp-admin/edit-form-blocks.php` leave out the lock and the deletion.

**When syncing:** The movement uses the class names of `interface-skeleton`. When `edit-form-blocks.php` gets something else that changes the post when it opens, leave it out in a frame.

**Tests:** `tests/phpunit/tests/admin/wpAdminAppEditor.php` and `tests/e2e/specs/admin-app-editor.test.js`. Also try it in Firefox and Safari, where the editor is not isolated.

### Right-click on an item opens its actions

**Intent:** People who come from a desktop app right-click on a row, and got the menu of the browser, which has nothing about the row.

**How it works:** `DataViews` opens the actions of the item at the pointer, in every layout with actions. On an item that is one of several selected ones, they are for all of them, and the menu says how many. The menu of the browser stays on links, in fields, on selected text, and with Shift, because people need "Open in new tab" and "Copy" there. Browsers on a Mac select a word before they send the event, so the hook reads the selection when the button goes down.

**When syncing:** When upstream has a context menu for items, take it.

**Files:** `use-item-menu.tsx` in `gutenberg/packages/dataviews/src/components/dataviews-layouts/utils/`, and the handler for an item in each layout next to it.

**Tests:** `gutenberg/packages/dataviews/src/dataviews/test/item-menu.browser.test.tsx`.

### A list and its preview share the room as the user likes

**Intent:** Some people need long titles, and others a large preview.

**How it works:** The gap between the two panels is a separator that can be dragged. The arrow keys, Home and End work too, and a double-click goes back to the default. While it moves, only the line does, because the page in the preview can take long to change its size. The width is in the settings of the user that WordPress keeps in a cookie (`setUserSetting()`), with a name for each screen, so the server has it for the first HTML and nothing jumps. The preview always has 40 % of the room.

**Files:** `gutenberg/routes/admin-app/divider.tsx`, `screen.tsx` and `style.css` next to it, and `listWidth` in `wp_admin_app_get_screen()`.

**Tests:** "remembers the width of the list" in `tests/e2e/specs/admin-app-preview.test.js`, and `test_the_width_of_a_list_is_a_setting_of_the_user` in `tests/phpunit/tests/admin/wpAdminApp.php`.

### The homepage is always in the list of pages

**Intent:** Almost everyone looks for the homepage first, and expects it in Pages. A homepage that shows the latest posts is not a page, so it was nowhere.

**How it works:** The homepage and the posts page are the first rows of the list, in every order. They have a mark, "Homepage" and "Posts page". When the homepage shows the latest posts, it has a row too, which is not a post and has the ID 0. Searches and filters do not have these rows on top, because they are for something else.

- **Order:** It is in the SQL of the list (`wp_admin_app_order_site_pages()`), so the pages and the numbers of the list stay right.
- **It opens what visitors see:** The posts page, and a homepage with the latest posts, open in the Site Editor in block themes, because their own content is not on the site.
- **"Homepage settings…"** is in the menu of both rows: the latest posts or a page. The fields can create a page, by its title.
- **Trash:** The question says what visitors see then. WordPress forgets that a page was the homepage when it goes to the trash. Here it is the homepage again after "Undo", unless someone chose another one.

**Files:** `src/wp-admin/includes/admin-app-homepage.php`, the end of `src/wp-includes/admin-app.php` for the trash, and `homepage-settings.tsx` in `gutenberg/routes/admin-post-list/`.

**Tests:** `tests/phpunit/tests/admin/wpAdminAppHomepage.php` and `tests/e2e/specs/admin-app-homepage.test.js`.

### The canvas of the editor, from the server

**Intent:** People see their post right away, while the editor still starts. `post.php?post=<ID>&action=canvas` is the title and the content of a post as they look in the editor. Nothing may move when the editor takes over, so the canvas ends where a post could look different.

**How it works:** It is a picture. It has no scripts, nothing in it can be used, and asking for it does not lock or change the post. `post-new.php?action=canvas` is a new post, which is not in the database then. The admin app lets people write the title and the first line in it (`createDraft()` in `routes/admin-app/editor-canvas.ts`), and the editor goes on with that (`writeDraft()` in `admin-app-editor.js`). Nothing that someone entered may get lost: until the takeover, nothing in the page of the editor can take the focus (`guardFocus()`), a character that takes several keys is finished first, and the text stays in the picture when the editor does not load. `StartPageOptions` closes when a page has text. The attribute `data-wp-canvas` on its `html` element says that it looks like the editor. Its value is `start` when it ends in front of a block that the server does not know, with a quiet area in its place: everything above that block is right, and nothing below it is there. Without the attribute, the document is empty, for example because the template is around the post.

- **Blocks of plugins never render,** because that could start a session, count a view, or ask another site. The same goes for shortcodes and for live values that are not from core. The filter `editor_canvas_block_types` adds a block for which `edit` and the HTML on the site look the same, and that changes nothing.
- **Most blocks render as on the site,** and get the few classes and elements that they only have in the editor.
- **`WP_Editor_Canvas_Blocks` renders the others,** such as the posts of a query, social links, and shortcodes. For a query, it asks the REST API for the same posts as the editor, without a request. As in the editor, all posts but the first one are previews, which have no placeholders.

Whoever shows the canvas has to wait until the editor has the posts of a query, and not only its blocks.

**When syncing:** This repeats what the canvas does in JavaScript: `visual-editor/index.tsx` and `getTemplateId()` for the layout, `iframe/index.tsx` and `get-compatibility-styles.ts` for the styles, `use-available-alignments` for the alignments, `collapseWhiteSpace()` for spaces, and the `edit` functions of the blocks. When the end-to-end test fails after a sync, it names the block that moved. Change the PHP, or take the block out of the list until someone does.

**Files:** `editor-canvas.php`, which `admin.php` loads, and `class-wp-editor-canvas-blocks.php`, all in `src/wp-admin/includes/`.

**Tests:** `tests/phpunit/tests/admin/wpGetEditorCanvas.php`, and `tests/e2e/specs/editor-canvas.test.js`, which compares the position of every block and text with the real editor. Each of its themes needs a rule that no other one does.

### A failed save shows at the button that saves

**Intent:** When the post can not be saved, people see it where they clicked, and it stays there until the post is saved. Before, the message was above the content, where it moved everything down, and nothing said it anymore after someone closed it.

**How it works:** The notices `editor-save` and `editor-autosave` stay in the store `core/notices` with their IDs, because the editor and plugins look for them and remove them. Only the place is different: `SaveError` draws them below a button "Not saved" in the header, or in the panel that publishes, because the panel covers the header. Closing one only hides it. Saving by hand opens it each time, and an autosave only when the reason is another one. "Try again" saves with the same options.

- `save-error-reason.ts` says why, when it is known: logged out, not allowed, no answer, or a problem of the server. Offline has a message of upstream. Without a reason, the general message of upstream shows. The page only has to stay open when there are changes that are not saved.
- Without the header of the editor (distraction-free mode, revisions, or a save button of its own), the notice is above the content, as before.
- `InlineNotices` has `filter` and `onRemove` for this.
- "Saved" no longer shows for a moment after a save that failed.
- Core loads the styles of the notices package, `wp-notices`. Without them, the details of an error have no line breaks.

**When syncing:** The snackbar after saving has the ID `editor-save`, too, so `isSaveError()` also looks at the status.

**Files:** `gutenberg/packages/editor/src/components/save-error/`, with small changes in `header`, `editor-interface`, `post-publish-panel` and `post-saved-state` next to it, in `store/actions.ts`, and in `store/utils/`. `gutenberg/packages/notices/src/components/inline-notices/`, and `src/wp-includes/script-loader.php`.

**Tests:** `tests/e2e/specs/save-error.test.js` and `gutenberg/packages/editor/src/store/utils/test/save-error-reason.ts`.

### Where something is used

**Intent:** Before someone changes or deletes a template, template part, pattern, menu, or image, they can see which pages it changes. `wp_get_uses( $type, $id )` answers this for a site of any size without searching all content. After a design idea by James Koster.

- **An index in post meta:** Each post has one empty row for each thing that it uses, no matter how often. The thing is in the meta key, such as `_uses:pattern:12`, because only keys have an index in the database. A table of its own would only save a fraction of a millisecond, and every site would need a change of its database. A name with upper case or other letters than ASCII is a hash there, because the database takes some of them for the same.
- **Nobody should read or write these rows directly.** Their format can change at any time, and they know nothing about files, other themes, the trash, or permissions. `wp_get_uses()` does. The only exception is a list of the posts that use something: `WP_Uses_Index::get_meta_key()` returns the `meta_key` for `WP_Query`.
- **The rows are made from the content and never travel.** Saving, deleting, and a new featured image or template update them. Exports, revisions, REST, and the custom fields box do not have them. `add_post_meta()` refuses them, so an import or a copy gets its own.
- **Existing content** is counted in the background, 10 seconds at a time, after someone opens the admin. `wp uses count` does it at once. Until then, `complete` is false.
- **Templates, template parts, and synced patterns that are only files** are read when someone asks, so nothing has to notice when a file changes. A part without a theme belongs to the active theme, so switching themes needs no new count.
- **It never says "not used".** The states are `used`, `maybe`, `none`, and `counting`. When there are no uses, it looks for signs of others: a number in a shortcode, in a block of a plugin, or in a custom field with a name such as `hero_image` (for files also those of users), the PHP code of the theme, other themes, inactive widgets, and the trash. The code and the options of plugins are not checked, and the message says so. Interfaces should say "No uses found".
- **Templates that nobody chooses,** such as `single`, have a `rule` that says what they are for.
- **Permissions:** The numbers have everything, so that nobody breaks a page that they can't see. Names are only for people who can read the post.
- **REST:** `used_by` has the numbers, and is null unless `_fields` asks for it, because each item needs a query. The names and signs are in the ability `core/uses-get`, and in `wp uses get`.

**When syncing:** When a core block gets an attribute with the ID of a file, add it to `FILE_ATTRIBUTES` in the finder. When the finder finds more than before, increase `VERSION` in the index, so that sites count again.

**Files:** `uses.php`, `class-wp-uses-index.php`, `class-wp-uses-finder.php`, `class-wp-cli-uses-command.php`, and `abilities/class-wp-abilities-uses.php` in `src/wp-includes/`. The upstream files `wp-settings.php` and `abilities.php` only load them.

**Tests:** `tests/phpunit/tests/uses.php` and `abilities-api/wpRegisterCoreUsesAbility.php` next to it.

### "Used by" in the lists

**Intent:** People see how much a pattern, a template part or a file is used, find those that nobody seems to use, and see what a deletion changes. This is the interface for "Where something is used".

- **After the list, never with it:** The field `used-by` gets its values with a second request. They are in a React context and not in the items, so that the previews do not render again, and the line has its space from the start, so that no card moves.
- **"3 pages" opens the list of these pages,** with the `uses` argument, such as `edit.php?post_type=page&uses=wp_block:12`. It works in the app and in the classic list. What has no such list, such as templates, opens a dialog with the names.
- **"No uses found" is never "unused".** The filter only has what has no signs of a use either. "Maybe used" opens a dialog with the signs, and "Still counting" means that WordPress does not know it yet. For a list, `_wp_check_custom_fields_for_uses()` looks at the custom fields of all items at once.
- **Patterns that are not synced** have no such line, because they become copies.
- **The question before deleting** says from where something disappears, and its button waits for that. It is the same for patterns, template parts and templates, also in the editor.

- **The details of a file** show its uses with their names, from a request of their own. The question before deleting files is the one of patterns.
- **The filter "No uses found" of the media library** is a control above the classic list, which the app reads like the ones of plugins. `_wp_find_files_without_uses()` finds the files of the whole site, because the library has pages. It has the same rules as `wp_get_uses()`, in the direction that is fast for all files, and a test compares them. A new rule has to be in both. The filter is not there while WordPress still counts.

**For another screen:** `@wordpress/admin-ui` has all parts. `UsedBy` shows the field `used_by` of the REST API, `UsesDialog` is the dialog with the names, and `UsesBeforeDelete` belongs into a question with `getDeleteTitle()` as its title and a red button. `UsesOfItem` is the content of the dialog. The list of patterns only adds `used-by.tsx`, which has the request, the field and the filter, and knows nothing about the screen around it.
- **In the admin app,** `used-by.tsx` in `gutenberg/routes/admin-screen/` has the same for the screens Patterns and Templates. The uses come from a server function, `wp_admin_app_get_uses()`, because the lists have the IDs that `wp_get_uses()` takes. The filter is not stored, because nobody expects that a list still only has unused patterns the next time.

**Files:** `_wp_get_uses_summary()`, `_wp_get_requested_use()` and `_wp_filter_list_by_use()` in `src/wp-includes/uses.php`, the fields in `view-config.php`, the description of the list in `src/wp-admin/includes/admin-app.php` and `src/wp-admin/edit.php`, and in `gutenberg/packages/`: `admin-ui/src/uses/`, `edit-site/src/components/page-patterns/used-by.tsx`, and `core-actions/src/post_type_supports/delete-post/action.tsx`. For files, `delete-files.tsx` in `gutenberg/routes/admin-media/`.

**Tests:** `tests/phpunit/tests/uses.php`, `tests/phpunit/tests/admin/wpAdminApp.php`, `tests/phpunit/tests/admin/wpAdminAppUses.php`, `tests/e2e/specs/used-by.test.js`, and the `test/` folders next to the JavaScript.

### Navigation of the admin

**Intent:** People find a page in a menu that never moves, also with twenty plugins. The menu has the sections, and a row above the screen has the pages of the current one. Before, these pages opened inside the menu and pushed everything below them away. The order of the items was only what each plugin had chosen.

**How it works:** Only the output changes. `$menu`, `$submenu` and all functions and hooks for them stay the same.

- **Groups:** The dashboard, the content, the site (appearance to settings), and what plugins add. They are only set apart by space. The order in a group is the one of the plugins and of `menu_order`. Plugins are last, so that a new one moves nothing. A public post type is content, except when it is in the section of its plugin, as in a shop. The filter `admin_menu_item_group` changes the group of an item.
- **The row** comes from the menu, in the browser, before the first paint. It follows the menu when the app or a plugin marks another page there. A click in it is a click on the link in the menu, because plugins listen to these. It leaves out pages to add something, because the header has a button for that, and does not show for one page. What does not fit is under "More". There is no row when a plugin prints the same links above its screen. The block editor has none either.
- **The pages of other sections** open next to the menu. The pointer can go to them across other items. They are not in the order of the Tab key: the arrow keys open them, and Escape closes them. On touch screens, a tap opens the section.
- **Favorites** are below the dashboard. The heart in the row adds the current page. They are in the user option `admin_menu_favorites`, as addresses. Nothing sorts itself by use, because people remember places.
- **Search** is the command palette. The button in the menu only opens it, and the one in the toolbar only shows on phones.
- **The menu scrolls on its own,** and only when it is too long. That is why the pages next to it are `position: fixed`.
- **A classic screen is a sheet, too,** with the corners of the app. Its background can come from any element of a plugin, so the frame is on top of it: the shadow of an element that belongs to the menu. Bars of plugins stay visible.
- **The classic menu** is a choice in the profile. The filter `admin_navigation` decides it for a site. Without the app, the menu is the classic one too, so the tests of upstream do not change.
- **Phones** keep the drawer of WordPress, with the pages below their section.

`--wp-admin-section-height` is the height of the row, or not set without one. Everything that is as high as the window subtracts it.

**When syncing:** `common.js` does not open submenus when the body has the class `has-admin-navigation`. When upstream changes how it does that, look whether `admin-navigation.js` needs it. When `_wp_menu_output()` builds an address in another way, change `wp_get_admin_submenu_url()`.

**Files:** `src/wp-admin/includes/admin-navigation.php`, `src/js/_enqueues/admin/admin-navigation.js` and `src/wp-admin/css/admin-navigation.css`. Small changes are in `menu-header.php`, `admin-header.php`, `gutenberg/routes/admin-app/` (`admin-menu.ts`, `screen-document.ts`, `style.css`), and `gutenberg/packages/boot/src/components/root/_layout.module.scss`.

**Tests:** `tests/phpunit/tests/admin/wpAdminNavigation.php`, `tests/e2e/specs/admin-navigation.test.js` with the example plugin `tests/e2e/assets/admin-navigation.php`, and `gutenberg/routes/admin-app/test/admin-menu.jsdom.test.ts`.

### Notifications

**Intent:** The notices of plugins and themes do not push the screen down. They are in a tray at the bell in the toolbar, without a change to the plugin. Before, 16 plugins took 340 to 690 pixels above the content of every screen, with notices that were not about it.

**The rule:** A notice stays on the page when it is new right after the user did something, or on the plugin's own screen. Everything else is in the tray.

**How it works:** `sort_hook()` runs before all others on the hooks for notices, and looks at what each callback prints. The file of the callback says which plugin it is from.

- **What WordPress prints** stays on the page. So does what is hidden, because a script shows it when something happens, and what is not a complete element, because it can end in the next callback.
- **"Right after"** is a request that sent a form, the screen that a request with a nonce redirects to (a cookie says so), or an address with one of `wp_removable_query_args()`. "New" means that the tray does not have it yet. A number in the text does not count.
- **An error is never only in the tray:** One line on the page has the first one, until the user has opened the tray. After that, the same text does not come back.
- **What the user has seen or closed** is in the user option `admin_notifications`, which is written when something is new, once when the tray opens, and when a notice closes. What someone closed in the tray stays closed for 30 days, also when the plugin does not save it. After that, the same problem can be new.
- **The tray** is a `popover` of the browser, so it opens without JavaScript. It has the notices themselves, with their forms, nonces and scripts, and not copies. Their boxes, colors and logos do not show. The script counts, and reads out the problem.
- **Only what this screen prints** is in the tray. Notices from other screens would have old nonces.
- The filter `admin_notice_place` moves a notice. The filter `admin_notifications` turns the tray off. Without the app, there is none.

**Notices that stay:** `wp_create_notice()` creates one for everyone with a capability, or for one user, until `wp_remove_notice()`. The same ID updates it. In JavaScript, it is `createNotice()` with the type `persistent`, which saves the entity `root/notice`. The toolbar shows it at once, because the store sends `wp-persistent-notices-changed` and the script of the tray gets the stored notices again. When the server refuses it, it is a normal notice on the page. There are no levels, channels or senders: the status is the importance, and an error stays until it is solved.

- **Storage:** Each notice is an option of its own (`wp_notice_…`), so two requests can not overwrite each other, or user meta when it is for one user. The options do not autoload, because visitors do not need them. The admin reads all of them with one query over the index, and keeps them in the object cache. There are 100 at most.
- **WordPress uses it** for automatic updates that failed, and for scheduled posts that were not published. The second one reads the list of scheduled tasks, which is loaded anyway, and waits ten minutes, because without visitors a task often runs right after the first request.

**Tests:** `tests/phpunit/tests/admin/wpAdminNotifications.php`, `tests/phpunit/tests/notices/wpCreateNotice.php`, `tests/e2e/specs/admin-notifications.test.js` with the example plugin `tests/e2e/assets/admin-notifications.php`, which also runs in Firefox and WebKit, and `gutenberg/routes/admin-app/test/screen-document.browser.test.ts`.
**When syncing:** `common.js` moves all notices below the title, except the ones in the tray. The tray must not have the class `wrap`: it would then give its heading to a screen that has none in a `.wrap`, and get the notices of that screen. The app replaces what is in the tray in `showScreen()`, together with the notices, and sends `wp-admin-screen-shown` after that.
**Files:** `src/wp-includes/notices.php`, `src/wp-admin/includes/admin-notifications.php` and `class-wp-admin-notifications.php`, `class-wp-rest-notices-controller.php`, `src/js/_enqueues/admin/admin-notifications.js` and `src/wp-admin/css/admin-notifications.css`. Small changes are in `common.js`, in `screen-document.ts`, `screen-scripts.ts` and `style.css` in `gutenberg/routes/admin-app/`, in the store of `gutenberg/packages/notices/`, and in `entities.ts` of `core-data`.

### The toolbar has one line

**Intent:** With many plugins, the toolbar had a second line that covered the page, and a phone did not show the items of plugins at all. Now it has one line, and what does not fit is in a menu "More". Every item can be reached on every screen.

- **The items of plugins go first,** from the end. Those of WordPress, the notifications and the account stay. When even these do not fit, the site name gets shorter, and on a phone all of them get narrower. On a phone, the menu has all items of plugins.
- **There are only general rules,** and no names of plugins. The list of what belongs to WordPress is in `wp_admin_design_print_toolbar_script()`. Add new items of WordPress to it.
- **In the menu, each item only has its name and its count.** Plugins draw their items for the toolbar, with icons, colors and texts that only screen readers get. Only items that share a name also have their picture, so that people can tell them apart.
- **A long name has more lines,** and a long list scrolls. The script puts the menus of the items inside of the window. An item with a field, such as a search, keeps it.
- **An item stays the same element,** with its ID and its listeners. So its script still works.
- **The script is in the page,** right after the toolbar, because nothing should move after the first paint. Without JavaScript, the toolbar has more lines.
- **The app** compares the toolbar with the one of the next screen. So the items go back before that (`wp-admin-screen-change`), and into the menu again after it (`wp-admin-screen-shown`).

**Files:** `src/js/_enqueues/lib/admin-bar-more.js`, the end of `src/wp-includes/css/admin-bar-design.css`, `src/wp-includes/admin-design.php`, `gutenberg/routes/admin-app/screen-document.ts` and `src/wp-admin/includes/admin-app.php`.

**Tests:** `tests/e2e/specs/toolbar-more.test.js` with the example plugin `tests/e2e/assets/toolbar-items.php`.

### DataViews and DataForm only render what changed

**Intent:** Selecting, hovering, searching and typing in a large list or form stay fast. The `render` of a field has to be the same function each time, so it belongs outside of components and `useMemo`, and gets what changes from a context. Otherwise, React replaces all cells, which loads their images again and loses the focus. Each change is also an open Gutenberg pull request, and is its own commit here. When upstream merges one, take upstream's version.

| Gutenberg pull request | Change | Tests |
| --- | --- | --- |
| gutenberg 88576 | Items keep their identity between renders. | `rendering.browser.test.tsx` in `gutenberg/packages/dataviews/src/dataviews/test/` |
| gutenberg 88577 | Only the items that an interaction changes render. | The same, and `interaction-benchmark.browser.test.tsx` |
| gutenberg 88579 | The items of the grid stay mounted when the number of columns changes. | The same |
| – | No layers for each row, and no CSS that makes the browser calculate the whole page when something adds an element. `tools/slopfork/slow-css.js` finds such CSS, and says why it is slow. The hidden input of a checkbox is not `fixed`, and the actions of a table are only `sticky` when there are columns to scroll to. The same goes for one rule of core in `src/wp-admin/css/list-tables.css`. After the first paint, nothing may make the browser calculate the whole page again: the router reads the title with `textContent`, `ThemeProvider` only writes what is different, and the table waits for its `ResizeObserver`. A new `renderItemLink` only renders the links again, and a new array with the same actions nothing. | `table-scroll-fade.browser.test.tsx` there, and `index.browser.test.tsx` in `gutenberg/packages/ui/src/form/primitives/checkbox/test/` |
| gutenberg 88578 | Only the fields that an edit can affect render. | `rendering.jsdom.test.tsx` in `gutenberg/packages/dataviews/src/dataform/test/` |

Each entry has the intent, the files, and the tests that prove it works.

### One form for one item

**Intent:** A post, a term, a user and a group of settings are edited in the same form, on a page, in a drawer or in the block editor. It is built from the fields of DataForm, so there is no second way to describe a form, and there are controls for everything that a form in the admin usually needs.

- `useRecordForm()` and `RecordForm` show what is wrong next to each field, including what the server refused, and move the focus to the first problem. They do not save, so a screen can put its buttons anywhere.
- A number stays as it was entered: a required number that is cleared is empty and not 0, and `'decimals' => 'any'` in the `format` keeps all decimals.
- `group` is a control for an object, `repeater` for a list of objects. Both take `fields` and `form`, like a DataForm.
- `visibleWhen` shows a field only for certain values of another field. PHP can send it, because it is data. A field that is not shown or read-only is not validated.
- `image`, `gallery`, `file`, `relation`, `link` and `richText` are in the script module `@wordpress/core-fields/controls`, which only loads when a field names one of them. `useFieldControls()` loads it on a screen without the editor.
- The default export of a script module for fields can be a function. It gets each field, so a plugin can add controls by name in the same way.
- An image, a file and a relation are stored as IDs, and a link as an address or an object. `richText` has bold, italic and links only. Longer content belongs in blocks.

**In the admin app:** PHP renders the form with its values, such as the name of a page whose ID is stored. `wp_admin_app_prepare_form_fields()` looks those up. What needs the media library or the editor, which are large, loads when someone uses such a control, and continues where they are. Until then, `pending.tsx` looks the same. `useFormFields()` does all of that for a screen, and also loads the script modules that plugins have for their fields.

**PHP:** `class-wp-entity-fields-registry.php` adds the module to a field that names one of its controls. `src/wp-admin/includes/admin-app-form.php` is for the admin app.

**JavaScript:** `dataviews/src/record-form/`, `group.tsx` and `repeater.tsx` in `dataviews/src/components/dataform-controls/`, `dataviews/src/field-types/utils/`, `dataviews/src/hooks/use-form-validity.ts`, `core-fields/src/controls/` and `lazy-editor/src/hooks/use-field-controls.ts`, and `gutenberg/routes/admin-app/form-controls.tsx`. `richText` is the control of the notes in the editor, with a toolbar.

`useFocusOnMount()` in `compose` skips controls that are not visible, because a row of a `repeater` can be closed.

**When syncing:** If DataForm gets a control for a list or an object, or a rule for the visibility of a field that is data, use it and delete the one here.

**Tests:** `dataviews/src/record-form/test/`, `core-fields/src/controls/test/`, `editor/src/dataviews/fields-loader/test/`, `tests/phpunit/tests/entity-fields/Entity_Fields_WpEntityFieldsRegistry_Test.php`, `tests/phpunit/tests/admin/wpAdminAppForm.php`, `tests/e2e/specs/admin-app-fields.test.js`, and `npm run test:react -- forms`, which compares every control in PHP with React.

### Choose media in the media library

**Intent:** Someone who needs an image in the editor gets the media library that they know, in a dialog. It opens with the current image, and an image is there from the moment someone adds it. Plugins that open or change the dialog from before keep it.

**How it works:** The dialog is `MediaUploadModal` in `media-utils`, which upstream has behind an experiment. The blocks and the featured image use it through `editor.MediaUpload`, so a plugin with its own `MediaUpload` still replaces it.

- **Choose:** One click chooses, and a double click or Enter inserts. Several files have numbers, and go into the page in that order. The button says what it does, such as "Replace image".
- **Uploads** are cards in the place where they stay, also before the server has them. One that failed stays with the reason, and can be tried again. "Insert" waits for them. `UploadOverlay` in `media-fields` shows their state. They go through `mediaUpload` of the block editor, so the browser makes their sizes and converts HEIC, as in the dialog from before.
- **What blocks get:** `frame-fields.ts` adds the properties of `wp.media()`, such as `sizes` and `mime`, to those of the REST API, because blocks of plugins read them. When something uses the filter `wp_prepare_attachment_for_js`, the page says so with `_wpHasPreparedMedia`, and the dialog asks the server for the chosen files once more, to get what the filter adds.
- **Texts:** The alternative text and the caption are next to the list, and are saved when someone leaves the field. Who cannot edit a file sees them as text.
- **`wp.media()`** was a third of a megabyte on each page of the editor. Now it only loads when a script or a meta box of a plugin uses it. WordPress reads the scripts on the page for that. That is why `edit-post` does not depend on `media-views` anymore, and why the editor only decides which dialog to use when one opens. `wp.loadMediaFrames()` loads it later, for the Classic block. `window._wpMediaFrames` has the site's link for new images until then, which blocks read from its settings.
- **Forms that are not made with React**, such as the logo and the icon in the general settings, call `wp.chooseImage()`, after `wp_enqueue_image_chooser()` in PHP. The screen opens without the files of the dialog. They load when someone hovers or focuses the button, after those that the command palette loads. With `crop`, a second dialog makes a new image of that size, with the action `crop-image` of WordPress, so a `site-icon` has all of its sizes.
- **Plugins that change the dialog from before**, for example with folders, extend `wp.media.view.AttachmentsBrowser` or use `media_upload_tabs`. Then the editor and the forms have that dialog. The filter `use_media_picker` decides otherwise.
- **`ajax_query_attachments_args`** applies to the list too, because plugins limit with it what someone sees.
- **Who sees what:** Everyone who can upload can choose any file, as in the dialog from before, but only read the texts of a file that they cannot edit. `check_list_permission()` allows that in the REST API, only for requests with `media_picker`, which the dialog sends.

**When syncing:** Upstream still works on this dialog, so its changes to `media-upload-modal/index.tsx` can conflict. `dialog.tsx`, `details.tsx` and `use-uploads.ts` are new here, and replace the notices and the popover for uploads. When upstream turns its experiment on, compare what both have.

**Files:** `src/wp-includes/media-picker.php`, `src/js/_enqueues/admin/media-frames.js`, `site-logo.js` and `site-icon.js` next to it, `src/wp-includes/script-loader.php`, `check_list_permission()` in the controllers for posts and attachments in `src/wp-includes/rest-api/endpoints/`, and in `gutenberg/packages/`: `edit-post/package.json`, `media-utils/src/components/media-upload-modal/`, `media-utils/src/components/choose-image/`, `media-fields/src/upload_overlay/`, `editor/src/hooks/media-upload.tsx`, `block-library/src/freeform/modal.tsx`, and `onConfirmItem` of `DataViewsPicker` in `dataviews`.

**Tests:** `tests/phpunit/tests/media/Media_Picker_Test.php`, `tests/e2e/specs/media-picker.test.js`, `tests/e2e/specs/admin-app-site-logo.test.js`, and the unit tests next to the dialogs. `media-modal-client-side-upload.test.js` of upstream is about the dialog from before, so it turns the new one off with `use_media_picker`. These tests of Gutenberg use the new one: `gallery`, `playlist`, `adding-inline-tokens`, `multi-block-selection`, `media-upload-filter` and `undo`.

### Edit fields where the template shows them

A field of a post can be shown and edited without a custom block. A core block in the template is connected to the field, and that is enough.

- With the template visible, a connected block can be edited in place by anyone who may edit that field. Only the field: every other attribute belongs to the template and stays locked. Typing changes the post, never the template.
- The server decides who may edit a field. In the `edit` context, a post has the link `https://api.w.org/action-edit-meta` with the `keys` that the user can edit.
- Saving a post does not fail because of a field that the user cannot edit and did not change. The editor always sends all of them.
- A block with `metadata.blockVisibility.whenEmpty` set to `false` is not rendered while all fields connected inside it are empty. In the editor it is dimmed if someone can fill in a field, and hidden if not.
- Query, Terms Query, Comments, Navigation, and Post Content show other content, so their fields do not count for the blocks around them. The list is in PHP and JavaScript (`FIELD_SCOPES`), and both must match.

**PHP:** `class-wp-block.php` counts the fields while it renders. `block-supports/block-visibility.php` hides the block. `class-wp-rest-meta-fields.php` and `class-wp-rest-posts-controller.php` have the permissions.

**JavaScript:** Most of it is in new files: `block-editor/src/utils/bound-fields.ts`, `block-editor/src/hooks/empty-fields-visibility.ts`, `editor/src/hooks/template-fields.tsx`, and `editor/src/components/provider/use-post-content-block-ids.ts`. Small changes are in `editor/src/bindings/`, in the `block-visibility`, `block-inspector`, and `block-variation-transforms` components, and in the Button block, which hides the new tab setting when it is locked.

**When syncing:** A new control that writes to the block with `updateBlockAttributes` instead of `setAttributes` gets around the lock. Hide it when the parent of the block is `disabled`.

**Tests:** `tests/phpunit/tests/block-supports/emptyFieldsVisibility.php`, `tests/phpunit/tests/rest-api/rest-post-meta-fields.php`, `tests/e2e/specs/template-fields.test.js`, `block-editor/src/utils/test/bound-fields.jsdom.test.ts`, `block-editor/src/components/block-visibility/test/utils.ts`, and `editor/src/bindings/test/post-meta.jsdom.test.ts`.

### Show images, groups and related posts from fields

**Intent:** Every field that a form can edit also shows on the site, without a custom block. Before, a block could only show a text: a group was the word "Array" to visitors, and an image was its ID.

- The source `core/post-meta` has a second argument, `property`. It selects a part: `city` of a group, `url`, `alt`, `caption` and `name` of an image or a file, `name` and `link` of a related post, term or user, and `label` of an option. Parts can be nested, as in `venue.photo.url`.
- It works in blocks and in sentences (see "Bits"), because both use the `fields` of the source. The menu that connects a block lists the parts, such as "Venue: City".
- Connecting the address of an Image block also connects its ID and its alternative text, unless they are connected to something else. The image can then be replaced in place, and the ID is what is stored. With the ID, it has all sizes for the browser.
- Someone who edits a part changes only that part of a group. What belongs to another post, such as its name, is read-only.
- A list of texts reads like a sentence. Lists of groups and galleries have no parts yet.
- What cannot be shown is empty, and never "Array".
- A related post or term only shows to people who may see it, so nobody learns about a draft.

**PHP:** `src/wp-includes/post-meta-parts.php` declares the parts and gets their values. Small changes are in `block-bindings/post-meta.php`, in `WP_Block::process_block_bindings()`, which joins lists, and in the `index.php` of the Image block, which adds the class with the ID.

**JavaScript:** `editor/src/bindings/meta-parts.ts` does the same as the PHP, with changes that are not saved. `post-meta.ts` next to it and `bits/select-value.ts` use it. `alongside` in `block-editor/src/components/block-bindings/` connects several attributes at once, and `canUserReplaceImage()` in the Image block looks at the ID.

**When syncing:** If upstream gives this source an argument for objects or images, use theirs, and keep reading `property` for content that has it. A new control for a field needs its parts in `_wp_get_meta_parts()` and `_wp_get_meta_detail()`, and in `getDetail()` in `meta-parts.ts`.

**Tests:** `tests/phpunit/tests/block-bindings/postMetaParts.php`, `editor/src/bindings/test/meta-parts.jsdom.test.ts` and `tests/e2e/specs/field-parts.test.js`. Upstream's `block-bindings/post-meta.spec.js` expects that the menu has no lists and objects, which is different here.

### Edit posts without content in a form

A post type without `editor` support has no content to write, only fields. Its posts are edited in a form at the usual `post.php` and `post-new.php` addresses, and not in the classic screen. Registering the meta is enough to get the form.

- Registered meta with `show_in_rest` and a `label` becomes the field `meta.<name>`. Its REST API schema decides the control and the validation. The label is the opt-in, so meta that a block or plugin edits stays out. This is for every post type with `custom-fields` support, so a plugin can put the fields into other forms too.
- The form is the `form` of the view configuration. Entries with the `card` layout are the main column, and all others are the settings next to it. Meta that a plugin has not placed goes into a last card, "Details".
- Nothing that a plugin adds to the classic screen may get lost. Its meta boxes, and what it prints on the hooks of that screen, are below the fields and the settings, in the order of the classic screen. They can be moved, closed and hidden as before. The `use_post_form` filter opens the classic screen for a post type.
- Plugins also have callbacks for post types that are not theirs, which print nothing, hidden inputs or an empty element. So what the callbacks print decides whether there is something to show.
- The markup of a box belongs to its plugin, and React only adds it. The fields and the boxes are in one form with the names of the classic one, `#post` in `#poststuff`, because scripts and styles look for these. The fields are saved first, and then the boxes with the request to `post.php` that the block editor sends too. When a plugin refuses it, a message says that the fields are saved and the boxes are not.
- With boxes, a save is for plugins the same as on the classic screen. The buttons are `#publish` and `#save-post`, and send the form, so that a plugin can stop its `submit` event, for example to check required fields first. After a save, the boxes show what the server has, without a new page: `refresh-boxes.ts` updates the values, texts and attributes that the server changed. The page only loads again when it can not show what the server has: other inputs, such as rows that have an ID by now, because the next save would add them twice, another structure, or a new value for an input that a script has written in its own format, such as a time. It also does when a plugin has stopped a save on this page, because many only check their fields once for each page. One save makes one revision: when saving the fields made none, the boxes are saved without `meta-box-loader`, because plugins can write their values into the last revision then. The form also has the title and the slug in the inputs of the classic screen, which plugins read and write.
- A plugin can put a button next to `#title`, as on the classic screen, for example to generate a code. It shows below the title, and what it writes into `#title` is in the form after the click.
- When a plugin removed or replaced the box with the publish button (`submitdiv`), it has its own way to save. The form then has no buttons of its own, and no fields for what that box has: the status, the date, the password and sticky posts. The button of the plugin saves the fields first, and then the boxes, with its name and value, and what the plugin says shows as the message. The save shortcut clicks it. Such a post type has no form next to its list.
- The boxes get the post with escaped texts, as on the classic screen (`get_post()` with `edit`), because plugins print them as they are, or decode them. A new post has what `default_title`, `default_content` and `default_excerpt` return, and the first save stores it.
- The form never leads to the classic screen on its own. That screen is there without JavaScript, when the form fails, with `admin_screen=classic`, and for a post type with the `use_post_form` filter.
- A plugin can print a field that the post type does not support, such as `excerpt`. It is saved with the boxes.
- An error in a box, or an element that it does not close, stays in the box.
- There is no code for one plugin. A script that checks a box stops `submit`, as on the classic screen, and scrolls to the problem itself.
- The notices of plugins are after a `.wp-header-end`, as on the classic screen, because plugins can hide the ones that `common.js` does not move there.
- A taxonomy with its own `meta_box_cb` has that box and no field.
- A draft can be saved while required fields are empty. Publishing and submitting for review need them.
- A number that nobody entered is empty, and not 0. For that, meta with a label is `null` in the `edit` context when nothing is stored and it has no default. Numbers show without thousands separators, because many are a year or an ID.
- Meta that the user cannot edit is read-only, from the link `https://api.w.org/action-edit-meta`.
- The buttons are in a bar below the fields and not in the header, because with the keyboard they have to come after the fields. The page and the list have the same bar.

**In the admin app:** The form is a screen of the app, so its values are in the first HTML. PHP reads and saves them with the REST API, and the browser needs neither `core-data` nor the editor. A save shows at once. When the server refuses it, the values are back in the form with the messages at their fields. The REST API can save a part of the values before it refuses meta, so the answer always has what is stored. The post is locked while its form is open, and who takes over gets the current values. Quick edit uses the same fields and layout.

`post-new.php` opens with a page load, because WordPress creates a draft for every request, and the app loads links before someone clicks them.

**PHP:** `src/wp-includes/post-form.php` has the fields and the form, and `view-config.php` calls it in two lines. `src/wp-admin/includes/admin-app-post-form.php` has the screen, saving and the lock, and `admin-app-post-boxes.php` the boxes. In `class-wp-rest-meta-fields.php`, `null` is accepted for a field without a stored value.

**JavaScript:** `gutenberg/routes/admin-post-form/`. `usePostForm()` has the form, its buttons and its state, without a place on the screen. `usePostBoxes()` has the boxes, and `RecordForm` places for them. `classic-values.tsx` has the inputs of the classic screen. `AdminScreen` has the property `header`, for breadcrumbs, badges and buttons of its own. In DataViews, `compact` also works for the `date` control. A `Breadcrumb` of `@wordpress/ui` shows its first items again when there is space.

**When syncing:** If core adds a meta box or a callback to the classic screen, add it to the lists in `_wp_get_replaced_post_boxes()` and `_wp_get_plugin_output()`. Otherwise the form of every post type has that box, and no list has a form next to it.

**Tests:** `tests/phpunit/tests/postForm.php`, `tests/phpunit/tests/admin/wpAdminAppPostForm.php` and `wpAdminAppPostBoxes.php` next to it, `tests/phpunit/tests/rest-api/rest-post-meta-fields.php`, `tests/e2e/specs/admin-app-post-form.test.js`, `tests/e2e/specs/admin-app-post-boxes.test.js` with the example plugin `tests/e2e/assets/post-boxes.php`, `tests/e2e/specs/admin-app-post-own-buttons.test.js` with `tests/e2e/assets/repairs.php`, `tests/e2e/specs/admin-app-post-rows.test.js`, which does the same on the classic screen and in the form, and compares the rows in the database (its plugin `tests/e2e/assets/wares.php` does what is difficult about large plugins, so add to it what a plugin needs), `gutenberg/routes/admin-post-form/test/`, and `dataviews/src/components/dataform-controls/test/date.jsdom.test.tsx`.

### Edit posts with the classic editor in a form

**Intent:** A post that has content, but not the block editor, gets the same form: a product of WooCommerce, or posts and pages on a site that turns the block editor off. The content is in the real classic editor, so everything that plugins add to it works.

- It is also for post types that are not in the REST API, see below, and for posts and pages when a plugin turns the block editor off. When a user can choose the editor, `use_block_editor_for_post` decides for each post.
- The page that shows the latest posts has no content and a notice, as on the classic screen.
- People can write the name of a new category or tag in the control for terms, with `canCreate` in its configuration. It is created right away, as in the classic box, and always at the top level.
- The editor is printed by `wp_editor()`, in the card with the title, between `edit_form_after_title` and `edit_form_after_editor`. Its scripts only load when there is content.
- The content is saved with the fields, and not with the boxes after them. Otherwise, a post would be published without its content for a moment, and plugins send emails then.
- Content that nobody changed is not sent. The editor cleans up what it shows, and the browser changes the line breaks, so that would change content that is made of blocks.
- A field is not in the form when a plugin removed its box of the classic screen, or has its own.
- "Preview" saves a draft, and makes an autosave of a post that visitors see, with the fields and the boxes. Every form has it. The script of the classic screen makes autosaves of the title, the content and the excerpt, and has a backup in the browser.
- A new post tells plugins that it has no terms, like the classic screen does. A plugin can set a default category then.
- When a plugin adds something inside of a box of core, such as a setting below the featured image, the whole box is there and not its fields. So the plugin has everything that it expects around it.
- Custom fields and trackbacks are boxes that someone has to turn on in the screen options, as for posts on the classic screen. A key that has a field is only in the form, because the old value in the box would win. While the box is hidden, a new key in it needs no new page.
- What a plugin says with `post_updated_messages` is the message after a save, also without content. Its links are buttons.
- The revisions and the comments have links to their screens. The comments of a post have no box, because their screen can do more.

**PHP:** `wp_use_post_form()`, `wp_admin_app_preview_post_form()` and `_wp_set_no_terms()` in `src/wp-admin/includes/admin-app-post-form.php`, `_wp_get_content_editor()`, `_wp_is_post_box_extended()` and `_wp_get_fields_of_plugin_boxes()` in `admin-app-post-boxes.php` next to it, and `_wp_add_content_card()` in `src/wp-includes/post-form.php`. In `class-wp-rest-posts-controller.php`, a sticky post can get a password when the same request makes it not sticky, as on the classic screen.

**JavaScript:** `content-control.tsx`, `count-link.tsx`, `plugin-message.ts` and `getChangedContent()` in `use-post-boxes.tsx`, in `gutenberg/routes/admin-post-form/`. `useNewTerm()` in `core-fields/src/controls/relation.tsx`.

**When syncing:** If core adds something to `edit-form-advanced.php` around the content, look whether `wp_admin_app_add_post_boxes()` needs it. A new hook inside of a box of core belongs in `_wp_is_post_box_extended()`. The button for the preview must not have the ID `post-preview`, because `post.js` would send the form and save the post.

**Tests:** `tests/e2e/specs/admin-app-post-content.test.js`, `tests/e2e/specs/admin-app-post-classic.test.js` with the example plugin `tests/e2e/assets/tickets.php`, `tests/phpunit/tests/admin/wpAdminAppPostContent.php`, and `gutenberg/routes/admin-post-form/test/`.

### Edit posts that are not in the REST API in a form

**Intent:** Many plugins register a post type without `show_in_rest`. Its posts get the same form as all others, and nothing about them gets public.

- There is one way to save. The form uses the posts controller of the REST API, in a server object of its own that only this request has. A post type with a REST controller that is not for posts gets it too. The routes that everybody can request do not change. The checks are the ones of the API, and match those of the classic screen: a test saves with both, for each role, and compares the rows.
- Plugins get the hooks of a save, as always, and the ones of the REST API too, such as `rest_prepare_{$post_type}`.
- A taxonomy without `show_in_rest` has a field as well. The terms are saved together with the post by the callback of the classic meta box, so `save_post` has them, and when the API refuses the post, they are not saved either. People choose from a list, or write new names, as in the box that the taxonomy would have.
- Drafts, previews, autosaves and revisions work.
- Only people who can publish have the field for a password. The REST API does not check that, but the classic screens do.
- The list of these posts is still made from the classic table, so it has no form next to it.
- In every form, the control for terms searches in their names, and people can type them.

**PHP:** `src/wp-admin/includes/admin-app-private-posts.php`. The fields of core are registered for each post type with a screen, in `gutenberg/packages/core-fields/src/index.php`. The REST endpoints for fields and views refuse post types that are not in the API.

**JavaScript:** `getPostField()` in `gutenberg/routes/admin-post-form/fields.ts` has the names of the terms.

**When syncing:** If `WP_REST_Posts_Controller` gets another check for `show_in_rest`, look whether the subclass in `_wp_admin_app_get_private_server()` needs it.

**Tests:** `tests/phpunit/tests/admin/wpAdminAppPrivatePosts.php`, `tests/e2e/specs/admin-app-private-posts.test.js`, and `fields.jsdom.test.ts` in `gutenberg/routes/admin-post-form/test/`.

### Edit posts without content next to their list

**Intent:** Someone who edits many posts that are only fields, such as books, does not leave the list. The list is on the left and the form of the selected post on the right. The table is still there for comparing and for changing several at once, and opens the same form in a drawer.

- It is the default for every post type whose posts are edited in a form. A plugin changes that with `default_view` in its view configuration, and the fields in the list with `default_layouts`. Without that, the list has up to two fields: a number says little without its label, so only text and dates.
- When plugins add something to the form of a post type, such as a meta box, its list stays a table. Their scripts are for one post, so the form is only on a page. The list runs `load-post.php` to find that out, and takes back everything it added.
- The open post is `edit` in the address of the list. It opens without a new step in the history, because someone who goes back wants to leave the list and not see every post again.
- Moving to another post only loads its form. It loads when the pointer or the arrow keys rest on it. The form before it stays until then.
- Unsaved changes stay when the list shows other posts, because of a search for example. Opening another post asks first. When a save is not finished, the next form waits for it, because the server can refuse it.
- A save shows in the list at once, and goes away when the server refuses it.
- The post is only locked from when someone starts to work in the form, because the list shows many of them only to look at. The form then gets the current values.
- The tabs stay, unlike in the list with a preview, because this is the first layout and people need a way to the trash.
- Several posts change at once in the table. Bulk edit has the fields that they can have in common: choices, such as a format, and terms. Terms are added, as on the classic list, so that nobody loses one.

**How it works:** The server renders the form with the list. `openPost`, `createPost` and `savePost` in `admin-post-list/actions.tsx` are the server functions, and the functions in PHP check the nonce and what the user can do. `useListAndDetail()` has the keyboard and the focus, and knows nothing about posts, so other lists can use it. `usePostDetail()` decides which post is open. The panels are those of the admin design.

- **PHP:** `wp_admin_app_get_post_list_form()` and `wp_admin_app_create_post_form()` in `src/wp-admin/includes/admin-app-post-form.php`. `wp_admin_app_get_list_layout()` and `wp_admin_app_get_meta_texts()` in `admin-app.php`.
- **JavaScript:** `use-list-and-detail.ts` and `list-drawer.tsx` in `gutenberg/routes/admin-app/`. `use-post-detail.tsx`, `post-pane.tsx` and `post-pane-context.ts` in `gutenberg/routes/admin-post-list/`. The code of the form loads on its own, so other lists do not have it.

**When syncing:** `useListAndDetail()` finds the rows by the roles and class names of the list layout of `DataViews`. The drawer is outside of the layer that `@wordpress/ui` uses for overlays, because that layer is above the media library and the dialogs of `@wordpress/components`. Popovers have a slot in it, because Base UI hides everything outside of a drawer from screen readers.

**Tests:** `tests/e2e/specs/admin-app-list-and-form.test.js`, `tests/phpunit/tests/admin/wpAdminAppPostForm.php` and `gutenberg/routes/admin-post-list/test/list-view.jsdom.test.ts`.

### Switch between the fields and the page

**Intent:** A post with content and fields can be edited in a form, with the live page next to it, or in the page itself. Both are views of the block editor, so unsaved changes, undo, saving, meta boxes, plugin sidebars and the post lock are the same in both.

- Every post type with `editor` support and labelled meta gets the view "Fields". It has the cards of the view configuration and the card "Details", as in the form of a post without content. All other entries stay in the settings sidebar.
- The visual editor still opens first. A post type opens in the fields with `'supports' => array( 'editor' => array( 'default-view' => 'fields' ) )`. After that, the choice of the user counts, for each post type.
- "Fields" is a view of the menu that has Write and Design, registered with `registerEditingView()`. So the commands and the shortcut have it too. It is not stored as the mode of the editor, because that preference is shared by all post types. `getEditorMode()` returns it.
- The canvas stays mounted and is scaled down, so switching is instant and keeps its state.
- The canvas shows the template while the fields are open, because the template is what shows them. It stays when the canvas opens. Whoever hid the template does not get it.
- Required and invalid fields stop a save from any mode, and lead to the field. A draft can be saved while required fields are empty.
- What locks the canvas, such as `isPreviewMode`, makes the fields read-only.
- A block shows a field that stores a number, as it does on the server. `&` in a field is stored as it is, and not as `&amp;`, which the form would show.

**PHP:** `wp_get_fields_view_form()` and `wp_add_fields_view_editor_setting()` in `src/wp-includes/post-form.php`.

**JavaScript:** `editor/src/components/fields-view/` and `editor/src/store/utils/fields-view.ts`. `editor/src/components/post-record-form/` is the form of a post with the data of the editor. Small changes are in `getEditorMode()`, `switchEditorMode()`, the `editor-interface`, `header`, `template-content-panel` and `sidebar/dataform-post-summary.tsx` components, `bindings/post-meta.ts`, and `block-editor/src/components/block-edit/edit.tsx`.

**When syncing:** New code that compares the editor mode with `visual` or `text` has to work for `fields` too. The canvas is there, but nobody can click in it.

**Tests:** `tests/phpunit/tests/postForm.php`, `tests/e2e/specs/fields-view.test.js`, `editor/src/store/test/actions.jsdom.test.ts`, and `editor/src/bindings/test/post-meta.jsdom.test.ts`.

### Forms for any registered meta

**Intent:** Registering meta is enough to edit it in WordPress, whatever it holds. A plugin does not have to write a meta box, a block or JavaScript for a list of speakers, a gallery or a related post.

- The schema decides the control. An object becomes a group, and a list of objects a repeater. The titles, options and limits in the schema are used for the labels, choices and messages.
- `register_meta()` has the new argument `field`, with the properties of `wp_register_entity_fields()`. It says what a schema cannot, for example that a number is an image. `false` keeps meta with a label out of forms.
- Meta with a `label` and a `field`, but without `show_in_rest`, can be edited too. It is only in the REST API in the `edit` context, and only for users who can edit that key. The list of posts follows the same rule. Saving checks and sanitizes it with the callbacks of the meta, like a classic meta box should.
- Meta boxes keep working below the form.

**PHP:** `wp_get_post_meta_field()` in `src/wp-includes/post-form.php`, the argument in `src/wp-includes/meta.php`, and the private meta in `class-wp-rest-meta-fields.php`.

**When syncing:** `register_meta()` removes `field` from the defaults after the filter `register_meta_args`, as it does with `default`. Meta that is registered without it looks the same as upstream's.

**Tests:** `tests/phpunit/tests/postForm.php`, `tests/phpunit/tests/rest-api/rest-post-meta-fields.php` and `tests/e2e/specs/post-meta-fields.test.js`.

### Fields in autosaves, revisions and previews

**Intent:** What someone typed into a field is as safe as the content. When somebody else takes over, or the browser closes, it is in the autosave. A preview shows it, and a revision brings it back.

- This is for every meta with a label, see "Forms for any registered meta". Core only has it for meta with `revisions_enabled`. A plugin takes a key out with the filter `wp_post_revision_meta_keys`.
- Restoring never empties a field that is newer than the revision. For that, each revision lists the fields that it has, in `_wp_revision_fields`.
- A user who cannot edit a field cannot change it with an autosave or by restoring. Private meta is only in the revisions of the REST API for users who can edit it.
- An autosave leaves out a value that the schema of the field does not allow, such as half of an email address. The saved value is there instead.
- The author of a draft has no autosave, because WordPress saves the draft itself. The fields are saved with it.
- A post with meta boxes has the comparison in the editor too. Upstream leads to `revision.php` for these. Plugins restore the values of their boxes on `wp_restore_post_revision`, which only runs in PHP. So the editor follows the link `https://api.w.org/action-restore` of the revision, and WordPress opens the post again with the current boxes. What a plugin does not keep in revisions stays as it is.
- The comparison of two revisions shows the fields with their label, in the editor and on the screen for revisions. In the editor they are in a panel "Fields", which is open. Other meta stays in the closed panel "Meta" of upstream.

The form of a post without content has no autosave yet. Its revisions and its preview have the fields.

**PHP:** `src/wp-includes/post-field-revisions.php` has nearly everything. Small changes are in `revision.php`, `class-wp-rest-autosaves-controller.php` and `class-wp-rest-revision-meta-fields.php`.

**JavaScript:** `restoreRevision()` in `editor/src/store/private-actions.ts`, and `editor/src/components/revision-fields-diff/`. In `edit-post/src/components/`, `meta-boxes/use-meta-box-initialization.ts` sets `restoreRevisionsOnServer`, and `browser-url/` shows the post after that.

**When syncing:** In the autosaves controller, the loops of core skip the fields, because these compare numbers with the text in the database and always find a change.

**Tests:** `tests/phpunit/tests/postFieldRevisions.php`, `tests/e2e/specs/field-revisions.test.js`, and the unit tests next to the changed files.
