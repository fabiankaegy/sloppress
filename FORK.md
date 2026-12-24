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
| 14973 | KSES: Allow CSS color functions in inline styles | aaronrobertshaw | Left out: it loosens `safecss_filter_attr()`, which is security code. Pull request 62 of this repository has a stricter version, which waits for Fabian's review (seen at `5510d1c05a`) |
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

CI runs PHPUnit and the end-to-end tests on every pull request. Gutenberg's tests run locally with `npm run test:unit` and `npm run typecheck` in `gutenberg/`.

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
| Gutenberg is built from source | Upstream downloads a build, which replaces `gutenberg/`. Here that is the source, so nothing may download into it. | `tools/slopfork/build-gutenberg.js`, `Gruntfile.js`, `package.json`, `tools/gutenberg/download.js` |
| Generated files are not tracked | Every build and every upstream Gutenberg update changes them. | `tools/slopfork/untracked-paths.txt`, `.gitignore` |
| Upstream workflows are removed | They target upstream's infrastructure. The fork has its own. | `tools/slopfork/untracked-paths.txt` |
| Gutenberg builds with the `wp` prefix | Core calls the generated admin pages as `wp_*`, and `gutenberg_*` functions clash with the Gutenberg plugin. Upstream sets this name when it builds for core. | `wpPlugin.name` in `gutenberg/package.json` |
| No `prepare` script in Gutenberg | It installs git hooks, and fails because `gutenberg/` is not a repository. | `gutenberg/package.json` |
| React 19 | Core ships Gutenberg's React 19 build instead of React 18. That build keeps APIs that React 19 removed, such as `findDOMNode`, working for plugins. Drop this when upstream core does the same. | `tools/gutenberg/copy.js`, `Gruntfile.js`, `package.json`, `src/wp-includes/script-loader.php` |
| Test for missing functions | Core blocks are built from the Gutenberg source, which can call a function that core does not have. That is a fatal error when the block renders. | `Blocks_CoreBlockFunctionsExist_Test.php` |
| No core updates | WordPress.org would offer the official release as an update, which would replace the fork. | `src/wp-includes/slopfork.php`, `src/wp-settings.php` |
| Rotate, move, and scale blocks | Gutenberg's editor has these controls, but their PHP only runs in the plugin, and the core pull requests for it (see Ports) are not merged. Without it, the controls are hidden, `theme.json` ignores the values, and saving as an author removes them. Copied from `gutenberg/lib/`, so take over later changes from there, and take upstream's version when it arrives. | `block-supports/transform.php`, `transform` in `class-wp-theme-json.php` and `class-wp-style-engine.php`, `_wp_is_safe_transform_css()` in `kses.php`, all in `src/wp-includes/`; tests named `transform` in `tests/phpunit/tests/` |
| Color functions in safe CSS | The editor writes `rgba()` for inline text colors and shadows, and theme palettes contain `color-mix()`. Core removes both for users without `unfiltered_html`, and from every style that PHP creates. This allows only complete functions that match a fixed grammar. Gutenberg's copy in `lib/compat/wordpress-7.3/kses.php` allows more. When upstream has its own version, take it, and check that the values in the test for dropped declarations are still dropped. | `_wp_replace_css_color_functions()` in `src/wp-includes/kses.php`; `tests/phpunit/tests/kses/safecssFilterAttrColorFunctions.php` |

## Features

Add an entry with the intent, the files, and the tests that prove it works.

### Admin app: the lists of posts

**Intent:** The lists of posts, pages and the post types of plugins open and react without page loads, in the same place and at the same URLs as the classic screens. Everything a plugin adds to the classic list still shows up: columns, row actions, bulk actions, notices and menu items. When the app cannot show a request, or the user prefers it, the classic list does.

**How it works:** `edit.php` renders the `admin-app` page of the Gutenberg build in place of the list table. The page is a `@wordpress/boot` app whose routes are admin URLs, such as `/edit.php`. It handles clicks on links in the admin that lead to another of its screens. To open one, it requests the ordinary HTML of that URL, so the hooks of plugins run as usual, and applies what is different: scripts, styles, notices, body classes, the admin menu and the toolbar. Changes that scripts made to the page stay. It loads the page instead when a script could not work without that: an inline script that the page never ran, or a module with an import that is not in the import map. Scripts that wait for the page to load start right away, and what a script listens to on the whole page goes when its screen does. A screen that was open before shows right away, and a new version from the server replaces it.

Plugins extend the lists by name, as described under Extension points. A view that the URL of the classic list cannot express has its slug in the `view` argument. An action with the context `page-header` shows in the header of the screen, or in its menu when it is not primary. The hooks of the classic list also work, including to remove a column, a view or an action of core. A view that a plugin adds with a classic hook opens the classic list, because only the plugin knows what it shows.

While the app starts, the browser shows a copy of how the screen looked the last time. A form has none, because it can show a password. The copies are in `localStorage`, for one user, session and version of the app, and the login page deletes them.

Every post type that a plugin registers with a screen (`show_ui`) and the usual endpoint in the REST API (`show_in_rest`) has the app. These lists stay classic:

- A list that a plugin made its own: it replaced the class of the list table, or took out the title column, like WooCommerce does for products. The filters, the order and the quick edit of such a list only work with its own columns.
- The list of a user who cannot edit the posts of others, because the REST API leaves those out.
- A link with a filter that the app does not have, such as a month, and a view that a plugin adds with a classic hook.
- The other post types of core, which have screens of their own.

Large sites get less work for the database: the list of pages is flat above 5,000 pages, only the date can be sorted by above 100,000 posts, and a taxonomy with more than 250 terms has no filter.

- `src/wp-includes/admin-app.php`: the views of the classic lists, pages below their parent, and a fixed order for posts with the same date, in the REST API. The endpoint of WordPress counts the posts in most views. This adds the posts of the current user, and the statuses of plugins in the view of all posts. The login page also deletes the copies here. The Gutenberg plugin has its own version of the pages (`orderby_hierarchy`). When core gets it, delete this one.
- `src/wp-admin/includes/admin-app.php`: decides between the app and the classic list, and prepares the data that the app starts with. Two small branches in `src/wp-admin/edit.php` call it. The `use_admin_app_for_post_type` filter turns the app on or off for a post type.
- `src/js/_enqueues/admin/admin-app-snapshot.js`: keeps and shows the copies of the screens.
- `src/js/_enqueues/admin/admin-app-listeners.js`: keeps track of the listeners of scripts on the window, the document and the body.
- `src/wp-admin/includes/class-wp-admin-app-posts-list-table.php`: runs the hooks of the list table to find what plugins add.
- `src/wp-includes/class-wp-entity-actions-registry.php`: one more context for actions, `page-header`.
- `gutenberg/routes/admin-post-list/`: the screen. It uses the view and the query of `gutenberg/routes/post-list/`.
- `gutenberg/packages/boot/src/components/admin-app/`: requests screens and applies their documents to the page. `router.tsx` and `single-page.tsx` use it.
- `gutenberg/packages/wp-build/templates/page-wp-admin.php.template`: a filter to render a page on a screen that is not its own.

**Tests:** `tests/phpunit/tests/admin/wpAdminApp.php`, `tests/phpunit/tests/rest-api/adminAppLists.php`, `tests/e2e/specs/admin-app.test.js` with the example plugin `tests/e2e/assets/admin-app-extension.php`, the `test/` folders next to the JavaScript, and `router.browser.test.tsx` in boot. After a change to how screens open, also try it with a few large plugins, because their scripts are the hard part. The tests of the classic list open it with `posts_list=classic`. An upstream test that opens `edit.php` for posts or pages needs that argument as well.

### Create, validate, and update block markup on the server

PHP can create the markup of a block from its name, attributes, and inner blocks. It must be exactly what the editor saves, for every core block, and stay so when upstream changes a `save` function. So the build compiles these functions to PHP. Do not port them by hand.

PHP can also check markup, and must agree with the editor about which blocks are valid. For this, the build also compiles the older versions of the blocks (`deprecated`), and the filters that add attributes. Only the comparison itself is written by hand, because upstream almost never changes it.

PHP can also update outdated blocks, as if someone opened and saved the post in the editor. The `migrate` functions of the older versions are compiled too. Blocks that need no update keep their exact source. An update must never lose content or make a valid block invalid, so in these cases PHP does less than the editor:

- Attributes in the comment that no version knows are kept, because plugins add them.
- A block stays as it is when its new markup would be invalid, or would contain HTML that is nested incorrectly.
- Escaped HTML in an old list stays escaped. The editor turns some of it into real HTML, which is not safe on the server.

PHP can also check if blocks fit this site: whether each one is allowed where it is, whether the design tokens, block styles, layout types, and patterns exist that it uses, whether it does anything with its styles, whether the live values in its text exist, and whether a link or attribute runs a script. The editor opens such content without an error. The rules for nesting are written by hand, and must be the ones of `canInsertBlockType()`. Rules and block styles that only exist in JavaScript are not known in PHP. A name that is not registered is fine when a stylesheet of the site has CSS for it.

- **Build:** `tools/slopfork/block-save/` writes `src/wp-includes/blocks/save.php`, which is not tracked. `Gruntfile.js` runs it after the Gutenberg build.
- **PHP:** `WP_Block_Markup` in `class-wp-block-markup.php` is the only public class. Behind it are `class-wp-block-markup-creator.php`, `-validator.php` for the rules in `gutenberg/packages/blocks/src/api/parser/` and `validation/`, `-site-checker.php`, `-updater.php`, and `-tree.php`, which keeps the source of blocks that do not change. `class-wp-block-html-node.php` reads attributes from HTML, `class-wp-block-save-runtime.php` has what JavaScript does differently from PHP, and `class-wp-block-type-details.php` and `class-wp-block-design-tokens.php` have what blocks accept. The abilities `core/block-markup-create` and `core/block-markup-validate` are in `abilities/class-wp-abilities-block-markup.php`. Upstream files only load these: `wp-settings.php`, `abilities.php`.
- **Tests:** `blocks/wpBlockMarkup.php`, `blocks/wpBlockMarkupValidate.php`, and `blocks/wpBlockMarkupUpdate.php` use Gutenberg's own fixtures, `abilities-api/wpRegisterCoreBlockMarkup*Ability.php` test the abilities, and `tests/e2e/specs/block-markup.test.js`, `block-markup-validate.test.js`, `block-markup-update.test.js`, and `block-markup-site.test.js` compare with the real editor. `blocks/wpBlockMarkupSiteProblems.php` also fails when a core block has a new attribute for design tokens.

When a sync uses JavaScript that the compiler does not know, the build prints the block, file, and line, and leaves that block or version out. `test_every_core_block_is_supported` or `test_every_older_version_is_supported` then fails. Add the syntax to `compiler.js`, or the function to the runtime. The build stops when upstream adds a file with a save filter: review it, and add it to `FILTER_FILES` in `build.js`. When `block-markup-validate.test.js` fails after a sync, the comparison changed: port the change to the validator. When `block-markup-update.test.js` fails, look at the functions in the runtime that are written by hand, such as `migrate_to_list_v2()`, which uses the DOM in JavaScript.

Attributes come from users, and PHP can call strings as functions. Compiled code must only call unknown functions through `self::call()`.

### List blocks, patterns, and design tokens for agents

An agent needs to know what a site has before it can build content. Four read-only abilities return it, in the terms that `core/block-markup-create` takes, so that content uses the design of the site instead of new values.

- `core/block-types-query` lists the blocks. With `where.names`, it also returns their attributes, styles, and rules for inner blocks. This must match what `WP_Block_Markup::create()` accepts, so both use the same code. The paths in the `style` attribute come from the editor's own list, which the build adds to `save.php`.
- `core/patterns-query` lists the patterns of the theme, plugins, and users. With `where.names`, it also returns the content to insert, which is a reference for synced patterns. Outdated blocks in it are updated, and the first block gets the name of the pattern, as in the editor.
- `core/bits-query` lists the live values of the feature "Bits", with the HTML or address to put into a text. It reads the `fields` of all block bindings sources, so values from plugins and facts of the site appear on their own.
- `core/design-tokens-get` returns the presets of `theme.json`, with the value to use in a block. It reads them from `WP_Theme_JSON::PRESETS_METADATA`, so new types appear on their own.

Lists are short, and only have what people can insert. Anything else needs its name.

- **PHP:** `abilities/class-wp-abilities-block-catalog.php`, `class-wp-block-type-details.php`, `class-wp-block-pattern-content.php`, and `class-wp-block-design-tokens.php`. The upstream file `abilities.php` only loads it.
- **Tests:** `abilities-api/wpRegisterCoreBlockCatalogAbilities.php`, and `tests/e2e/specs/block-catalog.test.js`, which compares with the real editor. When upstream adds a type of preset, `test_tokens_work_in_the_style_attribute` fails until the type is in its list: check if `style` accepts it as `var:preset|type|slug`.

### Find and change single blocks of a post

An agent that changes one heading should not have to read and send the whole page. `core/content-blocks-query` searches for text in the titles and blocks of all posts that the user can edit, and returns a short part of the text and a reference for each block. `core/content-blocks-get` returns an outline of a post, with a reference for each block. `core/content-blocks-update` updates, inserts, moves, and removes blocks by their reference, and saves the post. Everything else keeps its exact source, and the changed blocks are what the editor saves. `core/content-blocks-undo` takes one of these changes back.

- Nobody overwrites someone else. A reference is made from the markup of the block, so it stops working when the block changes. A change also fails while the post is open in the editor, which would overwrite it with the next save.
- Changes to the same post run one after another, also the ones of `core/content-update` and `core/content-delete`. Core saves all fields of a post, so a new title would otherwise bring the old content back.
- Each change has a revision of core that says what changed, and the editor shows this in the list of revisions. The content before the change always has one too, so that undoing is exact. Undoing fails when the content changed again after it.
- Either all changes are saved, or none. Changes that add a problem are refused, but problems that are already there, or that come from a pattern, are not.
- The locks that people set in the editor also apply here.
- Updating a block with no attributes repairs it, like "Attempt recovery" in the editor.

- **PHP:** `WP_Block_Markup::read()`, `::search()`, and `::edit()`, with `class-wp-block-markup-editor.php`, and `abilities/class-wp-abilities-content-blocks.php`. The upstream file `abilities.php` only loads it. In the upstream file `abilities/class-wp-abilities-content.php`, the description of `core/content-query` sends agents to these abilities, because reading `content` is what costs them most, and updating and deleting use `run_alone()`. `default-filters.php` adds `summary` to the revisions in the REST API.
- **JavaScript:** the timeline in `gutenberg/packages/editor/src/components/post-revisions-timeline/` shows `summary`, which `private-selectors.ts` requests.
- **Tests:** `blocks/wpBlockMarkupEdit.php`, `abilities-api/wpRegisterCoreContentBlocksAbilities.php`, and `tests/e2e/specs/content-blocks.test.js`, which makes the same changes in the real editor, and several at the same time.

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

### Browsers load images in the size that the layout shows

**Intent:** In block themes, the `sizes` attribute of images comes from the layout around them, and not from the width of their file. Images in columns and grids load smaller files, and wide images are not blurry. The idea comes from the Enhanced Responsive Images plugin.

**How it works:** `WP_Block::render()` keeps the width of the current block in `WP_Block_Width::$current`. It starts at the template, so blocks in the post content know the template around them. Filters on `render_block_core/image`, `core/cover` and `core/post-featured-image` turn that width into `sizes`. The result still goes through the `wp_calculate_image_sizes` filter. Where the layout is not known exactly, the width is too large and never too small.

**When syncing:** `WP_Block::render()` has two additions, one that sets the width at the start and one that restores it after the last `render_block` filter. The class repeats a few facts from the styles of blocks: columns stack below 782 pixels, a cover is at least 430 pixels high, and at most 420 pixels wide when it floats.

**Files:** `src/wp-includes/class-wp-block-width.php`, `src/wp-includes/block-image-sizes.php`, `src/wp-includes/class-wp-block.php`.

**Tests:** `tests/phpunit/tests/blocks/Blocks_ImageSizes_Test.php`.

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
- Blocks in a slot behave as if they were outside of the pattern. The slots of a pattern that is a fixed part of another pattern stay closed.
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
- The Site Editor has the same cards, groups, and patterns, those of core and of the pattern directory too. Its "Navigation" group is the only extra one, because the inserter only offers these patterns for overlays. A pattern that cannot be edited opens its preview instead of doing nothing.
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

**PHP:** The views of `wp_block` and `wp_template_part` in `src/wp-includes/view-config.php`, the source in `block-patterns.php`, and `synced_content` in `class-wp-rest-block-patterns-controller.php`.

**JavaScript:** `block-editor/src/components/pattern-library/` has the grid, the tab, the modal, and the preview. `thumbnail.tsx` keeps the height of a card, and `estimate.ts` guesses it. `inserter/menu.tsx` uses them. The block editor cannot import from the packages above it, so `editor/src/components/provider/use-block-editor-settings.ts` passes in two private settings: `block-library/src/block/pattern-options-control.tsx` for the options, and `pattern-preferences.ts` for the favorites and the patterns that were used last. `getBlockPatterns` in `core-data` stores the content of synced patterns. The landing preview is `block-list/insertion-preview.tsx`, with the `insertionPreview` state in the store. `block-toolbar/change-design.tsx` opens the modal, where `use-replacement.ts`, `carry-content.ts`, and `carry-slots.ts` keep the content. `editor/src/components/start-page-options/` opens it for new pages, and no longer has its own list and styles. The Site Editor keeps DataViews, where `layout.aspectRatio: 'auto'` gives cards their own height (`dataviews-layouts/grid/use-masonry.ts`). The rest is in `edit-site/src/components/page-patterns/` and `sidebar-navigation-screen-patterns/`, and the mark is in `core-fields/src/shared/title/pattern-view.tsx`. The extensible Site Editor (`gutenberg/routes/pattern-list`) is not part of the build of the fork, so it does not have the new list.

**Tests:** `tests/e2e/specs/pattern-library.test.js`, everything in `block-editor/src/components/pattern-library/test/`, and `editor/src/components/provider/test/pattern-preferences.jsdom.test.ts`.

### Admin app: screens from their classic markup

**Intent:** Every other screen of the admin opens in the app too, with the same design, and without a second version of its data, permissions and hooks. Everything that a plugin prints on a screen still shows and works. Each user can go back to the classic screen, for one screen at a time.

**How it works:** The file of the screen, such as `users.php`, runs unchanged. What it prints stays on the page, hidden, and the app reads it: a list table becomes DataViews, the table of a form becomes a DataForm for each section, and anything else moves into the app as it is. A field of the DataForm changes the control of the original form, so scripts hear about it, and the form sends what it always sent. A row with more than a simple control keeps its own elements. Actions and forms send the same requests as before, with `fetch`, and the app shows the document that WordPress answers with.

The layout of a form is data in PHP: its sections, and which field is where. A field that no layout mentions, such as one of a plugin, shows in a section after them. The `admin_app_form_layout` filter puts it somewhere else. The `admin_app_screens` filter takes a screen out of the app.

The media library always prints its list table, also for a user who has the grid, because the list has the columns, filters and actions of plugins. The app shows it as a grid or as a table. The details of a file open next to it, and save by themselves. The screen of one file is the media editor of Gutenberg. What only the classic form has, such as a meta box, is in a tab of its own there. Cropping makes a new file, as in the block editor. A plugin that extends the JavaScript of the classic grid needs the classic screen.

The hidden markup keeps its size, because scripts skip elements without one. A row that the app does not show stays in the original form, which still sends it.

Scripts that work with the content of a screen run each time that it opens. A script file of a plugin only runs once, so a screen that needs it again is a page load.

Installed plugins have a switch, which follows the original link with a click, so a plugin can still ask why it goes. The app reads the installed themes from the data that `themes.php` prepares for its own script. The dashboard keeps the meta boxes of WordPress, and only looks different. The Screen Options and the help show in a dialog, which borrows their elements. A form that uploads a file, sends a download, or shows the progress of an update stays a page load, because the browser has to show the answer while it arrives. When a script of the screen set `window.onbeforeunload`, the app asks it before another screen opens.

The network admin and the user admin are apps of their own, because their URLs and menus are. A link from one to another is a page load. The lists of the network ask in a dialog before they change or delete something. After that, the app gets the page that WordPress asks on, and sends its form. A form next to a list, or next to another form, opens in a dialog from the header.

- `src/wp-admin/includes/admin-app-screens.php`: the list of screens, the choice of each user, and what the server prints for the app.
- `src/wp-admin/includes/admin-app-forms.php`: the layouts of forms. `admin-app-settings-forms.php` has the ones of the settings screens.
- `src/wp-admin/includes/admin-app-extensions.php` and `admin-app-tools.php`: what the markup of the plugins, themes and tools screens does not say.
- `src/wp-admin/includes/admin-app-media.php`: the list of the media library, and what its markup does not say.
- `gutenberg/routes/admin-media/`: the media library and the screen of one file. It uses the list of `admin-screen`, and the media editor through private APIs of the `editor`, `media-editor` and `media-utils` packages.
- `gutenberg/routes/admin-screen/`: reads the markup and draws it. `list-config.tsx` has what is special about each list, `screens/` has what is special about one screen, `content.scss` and `core-pages.scss` are the design of markup that the app shows as it is, and `dashboard.scss` the one of the dashboard.

**Tests:** `tests/phpunit/tests/admin/wpAdminAppScreens.php`, `tests/e2e/specs/admin-app-screens.test.js`, and the `test/` folder of the route. The end-to-end tests of upstream use the classic screens, because `playwright.config.js` sends a header that `tests/e2e/assets/classic-screens.php` looks for. Tests of the app turn it off with `test.use( { extraHTTPHeaders: {} } )`.

### Admin design

**Intent:** The toolbar, the admin menu and the backdrop of a screen are one frame in one color, and the screen is a sheet on it. Titles are large, labels are quiet, and the views of a list are tabs. The toolbar has the same design on the site. The menu and the toolbar keep their size.

**How it works:** Two stylesheets after those of core. The color of the frame is the first color of the color scheme of the user, so the schemes of core and of plugins all work. Paper and Stone are two more schemes, with a light frame. A classic screen, or one of a plugin, is a sheet in the frame too. The page around it still scrolls, because scripts of plugins listen to that.

- `src/wp-includes/admin-design.php`: the stylesheets, the colors and the two schemes.
- `src/wp-includes/css/admin-bar-design.css`: the toolbar. Some rules are for the items of WooCommerce and Yoast SEO, which draw their own boxes.
- `src/wp-admin/css/admin-design.css`: the menu, and what every screen of the app has. It changes the look of the Gutenberg packages from here, so that the packages stay the same as upstream.
- `gutenberg/packages/boot/src/components/root/_layout.module.scss`: the backdrop.

**Tests:** `tests/phpunit/tests/admin/wpAdminDesign.php`.

### DataViews and DataForm only render what changed

**Intent:** Selecting, hovering, searching and typing in a large list or form stay fast. Each change is also an open Gutenberg pull request, and is its own commit here. When upstream merges one, take upstream's version.

| Gutenberg pull request | Change | Tests |
| --- | --- | --- |
| gutenberg 88576 | Items keep their identity between renders. | `rendering.browser.test.tsx` in `gutenberg/packages/dataviews/src/dataviews/test/` |
| gutenberg 88577 | Only the items that an interaction changes render. | The same, and `interaction-benchmark.browser.test.tsx` |
| gutenberg 88579 | The items of the grid stay mounted when the number of columns changes. | The same |
| gutenberg 88578 | Only the fields that an edit can affect render. | `rendering.jsdom.test.tsx` in `gutenberg/packages/dataviews/src/dataform/test/` |

### One form for one item

**Intent:** A post, a term, a user and a group of settings are edited in the same form, on a page, in a drawer or in the block editor. It is built from the fields of DataForm, so there is no second way to describe a form, and there are controls for everything that a form in the admin usually needs.

- `useRecordForm()` and `RecordForm` show what is wrong next to each field, including what the server refused, and move the focus to the first problem. They do not save, so a screen can put its buttons anywhere.
- A number stays as it was entered: a required number that is cleared is empty and not 0, and `'decimals' => 'any'` in the `format` keeps all decimals.
- `group` is a control for an object, `repeater` for a list of objects. Both take `fields` and `form`, like a DataForm.
- `visibleWhen` shows a field only for certain values of another field. PHP can send it, because it is data. A field that is not shown or read-only is not validated.
- `image`, `gallery`, `file`, `relation`, `link` and `richText` are in the script module `@wordpress/core-fields/controls`, which only loads when a field names one of them. `useFieldControls()` loads it on a screen without the editor.
- The default export of a script module for fields can be a function. It gets each field, so a plugin can add controls by name in the same way.
- An image, a file and a relation are stored as IDs, and a link as an address or an object. `richText` has bold, italic and links only. Longer content belongs in blocks.

**PHP:** `class-wp-entity-fields-registry.php` adds the module to a field that names one of its controls.

**JavaScript:** `dataviews/src/record-form/`, `group.tsx` and `repeater.tsx` in `dataviews/src/components/dataform-controls/`, `dataviews/src/field-types/utils/`, `dataviews/src/hooks/use-form-validity.ts`, `core-fields/src/controls/` and `lazy-editor/src/hooks/use-field-controls.ts`. `richText` is the control of the notes in the editor, with a toolbar.

**When syncing:** If DataForm gets a control for a list or an object, or a rule for the visibility of a field that is data, use it and delete the one here.

**Tests:** `dataviews/src/record-form/test/`, `core-fields/src/controls/test/`, `editor/src/dataviews/fields-loader/test/` and `tests/phpunit/tests/entity-fields/Entity_Fields_WpEntityFieldsRegistry_Test.php`.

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

### Edit posts without content in a form

A post type without `editor` support has no content to write, only fields. Its posts are edited in a form at the usual `post.php` and `post-new.php` addresses, and not in the classic screen. Registering the meta is enough to get the form.

- Registered meta with `show_in_rest` and a `label` becomes the field `meta.<name>`. Its REST API schema decides the control and the validation. The label is the opt-in, so meta that a block or plugin edits stays out. This is for every post type with `custom-fields` support, so a plugin can put the fields into other forms too.
- The form is the `form` of the view configuration. Entries with the `card` layout are the main column, and all others are the settings next to it. Meta that a plugin has not placed goes into a last card, "Details".
- The classic screen stays for any post type that something is added to: a meta box, or output on one of the hooks of that screen. Nothing that a plugin shows there may get lost. The `use_post_form` filter overrides the decision.
- A draft can be saved while required fields are empty. Publishing and submitting for review need them.
- A number that nobody entered is empty, and not 0. For that, meta with a label is `null` in the `edit` context when nothing is stored and it has no default. Numbers show without thousands separators, because many are a year or an ID.
- Meta that the user cannot edit is read-only, from the link `https://api.w.org/action-edit-meta`.

**PHP:** `src/wp-includes/post-form.php` has the fields and the form, and `view-config.php` calls it in two lines. `src/wp-admin/includes/post-form.php` has the screen. In `class-wp-rest-meta-fields.php`, `null` is accepted for a field without a stored value.

**JavaScript:** The screen is `routes/post-form/`, and the form is `editor/src/components/post-record-form/`, which the drawer and the block editor use too. In DataViews, `compact` also works for the `date` control. A `Breadcrumb` of `@wordpress/ui` shows its first items again when there is space. The page template of `wp-build` has the filter `<page>-wp-admin_is_current_page`, which lets a page render at another address.

**When syncing:** If core adds a meta box or a callback to the classic screen, add it to the lists in `wp_has_custom_post_screen_output()`. Otherwise every post type falls back to the classic screen.

**Tests:** `tests/phpunit/tests/postForm.php`, `tests/phpunit/tests/rest-api/rest-post-meta-fields.php`, `tests/e2e/specs/post-form.test.js`, and `dataviews/src/components/dataform-controls/test/date.jsdom.test.tsx`.

### Open posts without content over their list

**Intent:** Posts that are edited in a form open in a drawer over their list in the admin app. Editing a few fields does not leave the list, and the list is up to date when the drawer closes. This is one screen of the admin app and one form, not a third way to edit a post.

- The open post is in the URL, as `edit=<ID>` or `edit=new`, so the back button and a shared link work. The links still lead to the page of the post, for a new tab.
- To open a post, the app requests its page with `admin_app=form`, and gets the data of the form as JSON. This locks the post, or creates the new one. Any other answer, such as the classic screen, loads the page.
- When a meta box keeps the classic screen of the post type, no drawer opens.
- Quick edit is the same drawer with the same form, validation and messages, for the settings of any post in the list. Cards are the content of a post and are left out. For several posts it shows what they have in common, and "Mixed" for the rest. Only what the user changes is saved.

**PHP:** `wp_replace_editor_with_post_form()` answers that request. `wp_is_new_post_form()` tells the list whether to open the drawer.

**JavaScript:** `admin-post-list/list-drawer.tsx` is the drawer, `post-drawer.tsx` puts the form of a post into it, and `quick-edit-drawer.tsx` quick edit. `post-form/use-post-form.tsx` has the form, for both the drawer and the page.

**When syncing:** The drawer is outside of the layer that `@wordpress/ui` uses for overlays, because that layer is above the media library and all dialogs of `@wordpress/components`. Popovers have a slot in it, because Base UI hides everything outside of a drawer from screen readers. Upstream's quick edit is in `post-list/quick-edit-modal.tsx`, which the admin app does not use: look there for new features.

**Tests:** `tests/phpunit/tests/postForm.php`, `tests/e2e/specs/post-form.test.js` and `tests/e2e/specs/admin-app.test.js`.

### Switch between the fields and the page

**Intent:** A post with content and fields can be edited in a form, with the live page next to it, or in the page itself. Both are views of the block editor, so unsaved changes, undo, saving, meta boxes, plugin sidebars and the post lock are the same in both.

- Every post type with `editor` support and labelled meta gets the view "Fields". It has the cards of the view configuration and the card "Details", as in the form of a post without content. All other entries stay in the settings sidebar.
- The visual editor still opens first. A post type opens in the fields with `'supports' => array( 'editor' => array( 'default-view' => 'fields' ) )`. After that, the choice of the user counts, for each post type.
- "Fields" is in the same menu as Write and Design, because `fields-view/index.tsx` registers it as an editing view. It is a third editor mode next to `visual` and `text`. It is not stored as the mode, because that preference is shared by all post types. `getEditorMode()` returns it.
- The canvas stays mounted and is scaled down, so switching is instant and keeps its state.
- The canvas shows the template while the fields are open, because the template is what shows them. It stays when the canvas opens. Whoever hid the template does not get it.
- Required and invalid fields stop a save from any mode, and lead to the field. A draft can be saved while required fields are empty.
- What locks the canvas, such as `isPreviewMode`, makes the fields read-only.
- A block shows a field that stores a number, as it does on the server. `&` in a field is stored as it is, and not as `&amp;`, which the form would show.

**PHP:** `wp_get_fields_view_form()` and `wp_add_fields_view_editor_setting()` in `src/wp-includes/post-form.php`.

**JavaScript:** `editor/src/components/fields-view/` and `editor/src/store/utils/fields-view.ts`. Small changes are in `getEditorMode()`, `switchEditorMode()`, the `editor-interface`, `header`, `mode-switcher`, `template-content-panel` and `sidebar/dataform-post-summary.tsx` components, `bindings/post-meta.ts`, and `block-editor/src/components/block-edit/edit.tsx`.

**When syncing:** New code that compares the editor mode with `visual` or `text` has to work for `fields` too. The canvas is there, but nobody can click in it.

**Tests:** `tests/phpunit/tests/postForm.php`, `tests/e2e/specs/fields-view.test.js`, `editor/src/store/test/actions.jsdom.test.ts`, and `editor/src/bindings/test/post-meta.jsdom.test.ts`.

### Write and Design modes

Upstream makes every pattern content-only on its own, with an "Edit pattern" button for each. That is too strict to write in, and hard to get out of. Here the whole page has a mode. **Write** is the default and protects the design, but not at the cost of the content. **Design** opens everything.

- **One switch for the page:** It is in the document toolbar, or in the Options menu when the toolbar has no space, as commands, and as a shortcut that goes to the next mode. It only shows when there is something to choose, which is when the page has a pattern, a template part or fields. The choice is remembered for each user. "Edit pattern" stays as a shortcut for one pattern. It only changes this one copy, so the sidebar says above "Edit original" of a synced pattern that its changes show up everywhere.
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

### React on the server

PHP 8.4 renders React 19 components to HTML that React hydrates, and runs React Server Components and server functions. There is no Node.js on the server: a build step compiles the JavaScript of components to PHP. How to use it is in `tools/slopfork/react/README.md`.

- **Output:** The HTML and the rows of server components are the same as those of React, byte for byte, because React in the browser reads both. When React changes in a sync, `npm run test:react` shows what is different. Change the PHP, not the expectations.
- **Renderer:** `src/wp-includes/react/` knows nothing about WordPress, apart from `Page.php`, `Blocks.php`, and `WordPress.php`, `I18n.php`, `Date.php` and `Http.php` in `Api/`. `Server/` makes HTML ("Fizz" in React), `Flight/` has server components, and `JS/` is the runtime for compiled code.
- **WordPress Playground:** Its PHP cannot use fibers. `Promise::async()` works without them there, but async components finish one after the other, so nothing streams. Compare speed and streaming only in native PHP.
- **WordPress:** `src/wp-includes/react.php` has the public functions. It loads in `src/wp-settings.php`. On older versions of PHP it does nothing.
- **Styles:** Packages such as `@wordpress/ui` add their styles when their JavaScript runs. `Page.php` puts them in the page as styles of WordPress. `data-wp-hash`, which `class-wp-styles.php` prints, tells `@wordpress/style-runtime` that they are there. The router needs that too, because it turns off all styles that the next page does not have.
- **Build:** `tools/slopfork/react/`. `npm run build:dev` also builds the script `wp-react-server`, with the task `build:react-server` in `Gruntfile.js`. Update `react-server-dom-webpack` together with React.
- **Parts:** Each client module is a file in PHP and in the browser, so that a page does not start code that it does not use. `index.php` of a build says what each one needs. Starting the code can take longer than rendering, so measure both, with OPcache.
- **Speed:** A table of `DataViews` creates 20,000 functions and reads 75,000 properties, so what `Rt.php`, `Obj.php` and `Func.php` do for each one decides how fast a page is. That is why `use function` is at the top of files, and why some constructors have no types. `Hooks::pause_garbage_collector()` is for apps that are most of a page. Compare CPU instructions, for example with `/usr/bin/time -l` on a Mac, because the time depends on what else runs.
- **Failures:** `boundary.js` keeps the HTML when a component fails in the browser, because the content matters more than its behavior. React would remove it. `turnOff()` in `dom.js` disables what does nothing then, and `Page::note()` tells people who can edit. `RootBoundary` is around an app, and `Boundary` around each block in the component of another one. PHP writes comments with `react-block:` around these, so that the browser can find their HTML.
- **Before React is ready:** `events.js` holds clicks and changes, and gives them to React later. Everything else on the page also gets them only then, so that nobody gets one twice. React does this only for hovering and focus. `isWaiting()` in `dom.js` reads React's private data, so look there first when a new version of React loses clicks.
- **Only the data:** With the header `X-WP-React-Rows`, screens of the admin have the data of components, but not their HTML. A router can use it when it does not need the HTML. Pages of the site ignore it, because they can be in a cache.
- **`@wordpress/date`:** `Api/Date.php` replaces it on the server, because Moment.js with all time zones is slow to start. It has to write the same as the package. `tests/react/language/date.mjs` compares them.
- **CI:** Uses PHP 8.4. Run the tests with that version too, because newer ones have functions that it does not.
- **JavaScript:** `JS/` follows the specification, because libraries depend on details such as property descriptors and iterators. `tests/react/test262.mjs` runs the official tests of the language and shows what is missing. Compare its numbers before and after a change to `JS/` or the compiler.
- **Languages:** `JS/Intl/` has all of `Intl`, with the ICU data of PHP's intl extension. The text has to be the same as in browsers, so compare with Chromium and not only with Node.js. `English.php` is for servers without the extension.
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
- **Live values:** `Blocks::bits()` fills in the bits in the texts and links of components, with the functions of `bits.php`. The filter for other blocks does not see them, because a component gets its texts as attributes. While those functions do not exist, it does nothing.
- **Blocks of others:** `replaceEdit` only replaces `edit`, and never `save`, so that posts stay valid.
- **Controls:** They are the ones of the block editor, where people expect them. An attribute with a `control` gets it in the toolbar, such as the heading level. Attributes with a `label` use the generated controls of Gutenberg in the sidebar. Custom ones are in the file that `editorControls` names. `generate-fields-from-attributes.ts` has a fix for them: a number with an `enum` stays a number. Drop it when upstream fixes this.
- **Tests:** `tests/e2e/specs/react-server.test.js`, `blocks.php` and `bits.php` in `tests/phpunit/tests/react/`, and `generate-fields-from-attributes.ts` in `gutenberg/packages/block-editor/src/hooks/test/`.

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
- **Lists:** `Repeat` in `item.jsx` keeps a list in one attribute. The toolbar changes the item with the cursor.
- **Posts:** `Query` renders the inner blocks again for each post, as the query loop does. `getPosts()` and `Query` only find published posts, because everyone who can edit posts can ask for any query.
- **Pages of posts:** `Pagination` has links with the page in the URL, as in the query loop. Its name there comes from the block and the query, so that nothing has to be saved for it. With `clientNavigation`, the Interactivity API changes the page, with the script of the query loop. `Blocks::add_region()` prepares the block for it. A small change in `query/view.ts` of the block library lets the script find it.
- **Controls:** An attribute names one as its `control`. Those in the sidebar need a small change in `generate-fields-from-attributes.ts`: an attribute can have its own `Edit`.
- **`innerProps`** has what supports with `__experimentalSkipSerialization` add, for blocks that have it on an element inside, such as a button.
- **Tests:** `tests/e2e/specs/react-server.test.js`, and `blocks.php` and `pagination.php` in `tests/phpunit/tests/react/`.

### Create and watch blocks

One command makes a block that works, and changes show up in the open editor. `tools/slopfork/react/FROM-ZERO.md` tries everything once, and `README.md` next to it is the guide for people who start with this. Follow the first one in a new clone when a command or a message in it changes.

- **`create.js`** creates the block and a plugin for it. `wp_register_react_app()` registers all block types of an app, so that the plugin is one line.
- **`watch.js` and `reload.js`:** The build of `--watch` has the URL of a small server on the computer of the developer. PHP only adds its script for people who can activate plugins. In the editor, a new component replaces the old one, so what people wrote stays. For that, `editor.jsx` keeps the current `edit` of each block.
- **`blocks.js`** compares components with their `block.json`, and writes types for TypeScript. `types/` has the types of what components import.
- **Errors:** A block with an error does not take the page with it. Developers see the reason in its place.
- **Tests:** `npm run test:react-build`, and `tests/e2e/specs/react-server.test.js`.

### Blocks of WordPress as components

`tests/react/demo/src/core/` has twelve blocks of WordPress as single components, to find out what primitives need. They are only a demo, and do not replace the originals.

- **Editing:** They have to feel like the originals, so what is missing goes into the primitives: `keyboard.js` for Enter and Backspace, `createMerge()` in `editor.jsx` to join two blocks, and `image-tools.jsx` for resizing and the media editor. That one is a private API, so `@wordpress/block-primitives` is in the list in `gutenberg/packages/private-apis/src/implementation.ts`.
- **No JavaScript that a page does not need:** `tests/e2e/specs/react-server.test.js` proves that a page with static blocks loads no React at all.

### Plugins can keep their own data about an image up to date

**Intent:** A plugin stores something for each image, like more file formats or a placeholder color, and creates it again whenever the files change. Before, plugins looked for `wp_update_image_subsizes()` and `wp_save_image()` in `debug_backtrace()`, and replaced both image editors with their own classes to read a color.

**How it works:** The filter `wp_generate_attachment_metadata` now applies every time the files of an image change. It also applies when an image has all sizes of core and somebody asks to create the missing ones, and with the contexts `edit` and `restore` in the image editor. `get_pixel_color()` of both image editors returns the color and the opacity of a pixel. After `resize( 1, 1, true )`, that is the average color.

**When syncing:** `wp_update_image_subsizes()` must not return early when no size is missing.

**Files:** `src/wp-admin/includes/image.php`, `src/wp-admin/includes/image-edit.php`, `src/wp-includes/class-wp-image-editor-gd.php`, and `src/wp-includes/class-wp-image-editor-imagick.php`.

**Tests:** `Image_GeneratedMetadataContexts_Test.php` and `Image_WpImageEditor_GetPixelColor_Test.php` in `tests/phpunit/tests/image/`, and `tests/e2e/specs/placeholder-color.test.js` with the example plugin `tests/e2e/assets/placeholder-color.php`.

### A guide shows every way to extend the editor, and its examples are tested

**Intent:** A plugin author finds all places for plugins on one page, and can copy a small example that works. An example that needs more than 17 lines means that the API is too complicated.

**How it works:** The guide is the only copy of the examples. The test reads the code from the Markdown file, builds it with `wp-scripts` like the guide says, and uses each plugin in the editor. A new section with code needs its own test.

**Files:** `gutenberg/docs/how-to-guides/extending-the-editor.md`, and the entries for it in `gutenberg/docs/` (`toc.json`, `manifest.json`, `how-to-guides/README.md`).

**Tests:** `tests/e2e/specs/extending-the-editor.test.js` with `tests/e2e/utils/documented-plugins.js`.

### Forms for any registered meta

**Intent:** Registering meta is enough to edit it in WordPress, whatever it holds. A plugin does not have to write a meta box, a block or JavaScript for a list of speakers, a gallery or a related post.

- The schema decides the control. An object becomes a group, and a list of objects a repeater. The titles, options and limits in the schema are used for the labels, choices and messages.
- `register_meta()` has the new argument `field`, with the properties of `wp_register_entity_fields()`. It says what a schema cannot, for example that a number is an image. `false` keeps meta with a label out of forms.
- Meta with a `label` and a `field`, but without `show_in_rest`, can be edited too. It is only in the REST API in the `edit` context, and only for users who can edit that key. Saving checks and sanitizes it with the callbacks of the meta, like a classic meta box should.
- Meta boxes keep working below the form.

**PHP:** `wp_get_post_meta_field()` in `src/wp-includes/post-form.php`, the argument in `src/wp-includes/meta.php`, and the private meta in `class-wp-rest-meta-fields.php`.

**When syncing:** `register_meta()` removes `field` from the defaults after the filter `register_meta_args`, as it does with `default`. Meta that is registered without it looks the same as upstream's.

**Tests:** `tests/phpunit/tests/postForm.php`, `tests/phpunit/tests/rest-api/rest-post-meta-fields.php` and `tests/e2e/specs/post-meta-fields.test.js`.

### Plugins have a place in the editor header, and can open revisions

**Intent:** A plugin shows the state of a post next to its title, adds a switch to the header, and opens or describes a revision. Before, plugins added their own elements to the header, clicked the revisions button with a script, and read the ID of the shown revision from a link.

**How it works:** `PluginDocumentBadge` appears in the document bar and, always, next to the title in the settings sidebar, like the page type badge of core. `PluginHeaderToggle` is a button next to the plugin sidebars. The options menu lists every toggle, the header only the first three, and none below 960 pixels. The actions `openRevisions()` and `closeRevisions()` and the selector `getCurrentRevisionId()` are public, and `PluginRevisionInfo` adds content to the sidebar of the revisions.

**When syncing:** `getCurrentRevisionId()` moved from `private-selectors.ts` to `selectors.ts`. If upstream makes actions for revisions public, use theirs.

**Files:** in `gutenberg/packages/editor/src/`: `components/plugin-document-badge/`, `components/plugin-header-toggle/`, `components/plugin-revision-info/`, `components/` (`document-bar`, `header`, `more-menu`, `post-card-panel`, `sidebar/post-revision-summary.tsx`), and `store/`.

**Tests:** `tests/e2e/specs/editor-header-plugins.test.js` with the example plugins `editor-header-tools.php` and `revision-summary.php` in `tests/e2e/assets/`, and the unit tests next to the components.

### Plugins can mark blocks and text in the canvas, and lock it for a review

**Intent:** A plugin puts a pin next to a block or highlights a sentence, for example for comments and writing advice, and stops changes while someone reviews. Before, plugins waited for the canvas iframe, added their own elements to it, and measured every block again after each change. They locked the content with CSS.

**How it works:** `PluginCanvasMark` marks a block, or the title. With `text` or `range` it also highlights text. CSS anchor positioning puts the pins next to their blocks, so nothing is measured. `highlighter.ts` paints text with the CSS Custom Highlight API and changes no content. Without marks, nothing is added to the canvas. `PluginContentLock` locks the title, the blocks, the settings, and Undo while it is rendered, and shows above the canvas why, and who can unlock it. The blocks use the preview mode that the revisions use. Controls of plugins keep working. A lock is only in the interface: the server has to check who may save.

**When syncing:** `getInsertBlockTypeDependants()` lists `isPreviewMode`, so that blocks cannot be added right after the mode changes, and `use-clipboard-handler.ts` does not paste in it. When upstream adds a control that edits the post outside of the canvas, it has to ask `isPostContentLocked()`. Meta boxes are `inert` and not `disabled`, because browsers do not save disabled fields. Comments of core (`collab-sidebar`) do not use the marks. If upstream makes a public component for pins or highlights, use theirs.

**Files:** in `gutenberg/packages/`: `editor/src/components/` (`plugin-canvas-mark`, `plugin-content-lock`, `content-lock-notice`, `collab-sidebar`, `commands`, `document-tools`, `editor-interface`, `post-actions`, `post-publish-panel`, `post-revisions-preview`, `post-taxonomies`, `post-text-editor`, `post-title/post-title-raw.tsx`, `provider/use-block-editor-settings.ts`, `sidebar`), `editor/src/store/`, `edit-post/src/components/meta-boxes/`, and in `block-editor/src/`: `store/utils.ts` and `components/writing-flow/use-clipboard-handler.ts`.

**Tests:** `tests/e2e/specs/canvas-marks.test.js` with the example plugins `long-sentences.php` and `review-lock.php` in `tests/e2e/assets/`, and the unit tests next to the changed files.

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
- **A site has its own facts, the site details:** a phone number, a price, an address. They are the option `site_details`, a list, and the source `core/site-details` has a field for each. They are edited on the General Settings screen, and a writer who may change settings can turn the selected text into one. The content refers to the key, which stays when the name changes.
- **Everything saved is untrusted.** Settings that a field does not declare are dropped, values are checked against their type, and core sanitizes what a source returns.

Files: `src/wp-includes/bits.php`, `src/wp-includes/class-wp-bits-processor.php`, `src/wp-includes/block-bindings/`, `WP_Block::get_block_bindings_source_value()`, `WP_Block_Bindings_Source::get_fields()`, and plain text for attributes in `WP_Block::process_block_bindings()`. The table for site details is `src/wp-admin/includes/site-details.php`.

In the editor: `gutenberg/packages/editor/src/components/bits/`, `hooks/bits.ts` and `bindings/fields.ts`, with the route `/wp-block-editor/v1/bit` for values from the server. It needs these changes in the packages below:

- `rich-text`: a format that is not editable can show other content than it saves (`getObjectContentKey`). The saved content stays on the element, in `data-rich-text-inner-html`. The caret works after such a format at the end of a line, Backspace removes it, and its text is part of `toPlainText()`.
- `block-editor`: the format option `selectObjectContentKey` selects that content, and the completer option `formatName` hides a completer where its format is not allowed. The setting `dynamicLinksKey` adds suggestions and a preview to `LinkControl`.
- `blocks`: `fields` of a block bindings source.
- `block-library`: `src/bits/`, the module for relative dates on the site.

Tests: `tests/phpunit/tests/bits/`, `tests/phpunit/tests/rest-api/rest-bits-controller.php`, `tests/e2e/specs/bits.test.js`, `tests/e2e/specs/bits-site-details.test.js`, `gutenberg/packages/editor/src/components/bits/test/`, `bindings/test/fields`, `gutenberg/packages/block-library/src/bits/test/`, and in `gutenberg/packages/rich-text/` `delete`, `to-dom` and `to-plain-text`.

### Plugins can add actions to a field

**Intent:** A plugin adds a button like "Suggest a title" to the title, the slug, the excerpt, or its own field. Before, plugins searched the page for the input or the popover, waited for it with a `MutationObserver`, and put their own React app next to it.

**How it works:** A field has `actions`, each with a `label` and a `callback` that returns the new value. `wp_update_entity_fields()` adds a script module with them to a field of core, and the actions of several plugins add up. `DataForm` shows them below the control, with a loading and an error state, so they work in the sidebar and in every other form. The title has no form in the canvas, so a toolbar shows its actions while it has the focus. In a template, they are in the toolbar of the Title block.

**When syncing:** `resolveFieldsConfig()` lets the last module win for every other property of a field, but keeps the `actions` of all modules. The dialogs to rename a post and a block do not use fields, so they have no actions.

**Files:** in `gutenberg/packages/`: `dataviews/src/components/dataform-field-actions/`, `dataviews/src/` (`components/dataform-layouts/regular/`, `field-types/index.tsx`, `types/field-api.ts`), `editor/src/components/post-title-actions/`, `editor/src/hooks/post-title-actions.tsx`, and `editor/src/` (`components/post-title/index.tsx`, `components/sidebar/dataform-post-summary.tsx`, `dataviews/fields-loader/`).

**Tests:** `tests/e2e/specs/field-actions.test.js` with the example plugin `tests/e2e/assets/suggest-fields.php`, and the unit tests next to `dataform-field-actions` and `fields-loader`.
