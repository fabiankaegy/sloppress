# Screens instead of the Site Editor

The Site Editor is an application of its own inside the admin: it has its own frame, menu, lists, save button and addresses. The rest of the admin is now one application, so the Site Editor becomes a few ordinary screens in it, in the ordinary menu. This file lists everything the Site Editor has today, and where each part goes.

Rules for all of them:

- PHP renders the screens, with the parts that the other screens of the admin use. `gutenberg/routes/admin-screen/README.md` is the guide. Only two things run in the browser alone, because they are a live canvas: the block editor, and the preview in Styles. The frame, the header and the lists around them still come finished from the server.
- There is one block editor. A template, a template part, a pattern and a navigation menu open in the editor of posts, and its back button leads to the list that they came from.
- The rights do not change. Everything here needs `edit_theme_options`, except for patterns, which need the same rights as posts, as today.
- No screen loads the scripts of the editor, except for Styles and the editor itself.

## Menu

Below Appearance:

| Block theme | Classic theme | Address |
| --- | --- | --- |
| Themes | Themes | `themes.php` |
| Styles | Style Book, if the theme has editor styles or a `theme.json` | `themes.php?page=styles` |
| Templates, with the tab Template parts | Template parts, if the theme supports `block-template-parts` | `themes.php?page=templates`, with `type=wp_template_part` |
| Patterns | Patterns | `themes.php?page=patterns`, with `group`, `category` or `pattern` |
| Navigation | Navigation, in place of Menus | `themes.php?page=navigation`, with `menu=<id>` or `menu=classic-<id>` |
| Fonts | Fonts | `font-library.php` |

Navigation replaces the screens for menus of blocks and for classic ones, because a menu is the same thing for the person who edits it. `nav-menus.php` leads to it. The classic screen stays at `nav-menus.php?admin_screen=classic`, for boxes of plugins that only work there.

Pages are in Pages. The title, tagline, icon and logo are in Settings → General. There is no entry "Editor" or "Design".

Template parts are a tab of Templates and not of Patterns: a template part is a piece of a template, belongs to the theme, and is opened by people who work on templates.

Templates is a page of its own, and not `edit.php?post_type=wp_template`. The same is true for Patterns, because most of them are code. `edit.php?post_type=wp_block` leads to it, and `posts_list=classic` still shows the old list. Most templates are files of the theme and not posts, so the query, the columns and the bulk actions of `edit.php` cannot show them. Its post types also keep `show_ui` off, because plugins use that to find the post types that need settings of theirs.

## Addresses

A template that nobody changed is a file and has no numeric ID. Its ID is `theme//slug`, and it stays the same when someone saves, resets or saves again. So the address of the editor always has that ID:

    post.php?post_type=wp_template&template=twentytwentyfive//home&action=edit

A synced pattern from a file has such an address too, with its name: `post_type=wp_block&template=my-theme/hero`.

`post.php?post=123&action=edit` leads there if 123 is a template. The argument `post` keeps being a number, because plugins expect one.

`site-editor.php` only redirects. `wp_get_site_editor_replacement()` has this table, and arguments of plugins stay:

| Old address | New address |
| --- | --- |
| `site-editor.php`, `p=/` | Templates. In a classic theme: Style Book, or else Patterns |
| `p=/styles`, `path=/wp_global_styles`, with `section` or `preview=stylebook` | Styles, with the same section or the Style Book |
| `p=/stylebook` | Styles, with the Style Book |
| `p=/template`, `postType=wp_template`, `path=/wp_template` | Templates |
| `p=/wp_template/<id>`, `postType=wp_template&postId=<id>` | The editor |
| `p=/pattern`, `postType=wp_block`, `path=/patterns`, with `categoryId` or `search` | Patterns, with the same category or search |
| `p=/pattern&postType=wp_template_part`, `path=/wp_template_part/all` | Template parts, with the area from `categoryId` |
| `p=/wp_block/<id>`, `p=/wp_template_part/<id>`, and the forms with `postType` and `postId` | The editor |
| `p=/navigation`, `path=/navigation` | Navigation |
| `p=/wp_navigation/<id>` | Navigation with that menu, or the editor with `canvas=edit` |
| `p=/page`, `p=/page/<id>`, `postType=page` | Pages, or the page in the editor |
| `p=/identity` | `options-general.php` |
| Any of these with `wp_theme_preview=<theme>` | The same, with that argument |
| `canvas=edit` | Ignored. A screen or the editor is the whole address |

The links in core change to the new addresses, so that nobody goes through a redirect: `_edit_link` of the four post types and of `wp_global_styles`, the toolbar, the Welcome panel, `themes.php`, `theme-editor.php`, `theme.php`, `ajax-actions.php`, `class-theme-installer-skin.php`, the notice for the Customizer in `script-loader.php`, "Manage patterns" in the editor, and the commands in `core-commands`.

"Edit site" in the toolbar opens the template of the page that is open.

## Screens of the Site Editor

| Today | New place |
| --- | --- |
| Home, with a preview of the site | Gone. Each entry of its menu is a screen now. |
| Site hub, with the title, the link to the site and the command palette | The toolbar has all three. |
| Save hub in the sidebar | Gone. Each screen saves its own changes. In the editor, saving lists what else a change touches, as for posts. |
| Identity | Settings → General. The logo is new there. |
| Styles | Styles |
| Style Book, also for classic themes | A view of the preview in Styles |
| Revisions of the styles | A section of Styles, which shows a revision in the preview |
| Pages, and a page in the editor | Pages. Editing a page with its template around it is "Design" in the editor of posts. |
| Navigation, and one menu | Navigation. It opens the main menu, and its title switches to the others. |
| Patterns, by category | Patterns. The categories are a filter. Tabs have what a pattern is: component, page, favorite, or from the site. |
| Template parts, by area | The tab Template parts of Templates. The area is a filter. |
| Templates, by author, and "Active templates" | Templates. The author is a filter. |
| Adding a template | A dialog on Templates, with the same choices: a kind of page, one post, one term, or a custom template. |
| Adding a pattern, a category, or importing a pattern from a file | Actions in the header of Patterns |
| Resetting a template, deleting, duplicating, renaming, exporting a pattern | Actions of the lists and of the editor. The actions of the editor for these post types exist already. |

## Features of its editor

| Today | New place |
| --- | --- |
| The panel Styles next to the canvas | Stays in the editor for templates, and for posts that show their template |
| Going from a template to a template part and back | The editor of posts can do it already |
| Export of the theme | The menu of Templates |
| Reset of the styles | The menu of Styles |
| Additional CSS | A section of Styles |
| Welcome guides for the styles and the templates | The guide for the styles stays in the editor. The one for the Site Editor itself is gone. |
| Settings: `siteUrl`, `postsPerPage`, `defaultTemplateTypes`, `defaultTemplatePartAreas`, `supportsTemplatePartsMode` | The editor of posts gets them for templates |
| Undo and redo across templates | Stays within the editor |
| Asking before someone leaves with unsaved changes | The editor and Styles |

A preview of a theme that is not active opens Styles with `wp_theme_preview`, with "Activate" in the header. Only this screen shows that theme. Leaving it ends the preview, so nobody edits the templates of the wrong theme by accident.

## What plugins use

I looked at 19 popular plugins, such as WooCommerce, Jetpack, Elementor and Yoast SEO, to see what they use of the Site Editor. The numbers in the table are from them.

| Today | Decision |
| --- | --- |
| `enqueue_block_editor_assets`, `enqueue_block_assets` | Works. The first one runs in the editor and on Styles. |
| `allowed_block_types_all`, `block_editor_settings_all` and other filters with a `WP_Block_Editor_Context` | Works. The context is still named `core/edit-site` for a template, a template part, a navigation menu and the styles. It now also has the post. |
| The store `core/edit-site`. Google Site Kit, Jetpack, WooCommerce and WPForms check if it exists, to know that someone edits a template. WooCommerce registers some blocks only then. | Works with a notice. The editor of these post types registers a small store with that name. Selectors answer from the editor, and actions do what the editor can do. |
| `wp.editor.PluginSidebar`, `PluginDocumentSettingPanel` and the others | Works, as for posts |
| `wp.editSite.PluginSidebar`, `PluginMoreMenuItem`, `PluginSidebarMoreMenuItem`. None of them uses these. | Works with the notice that they have since 6.6. They show in the editor of templates, and the ones of `wp.editPost` in that of posts, so a plugin that has both does not show twice. |
| `wp.editSite.PluginTemplateSettingPanel`. No plugin uses it. | Works with the notice that it has since 6.6, as `wp.editor.PluginDocumentSettingPanel` |
| Scopes `core/edit-site` in `core/interface` and `core/preferences`. Jetpack opens the sidebar with block settings that way. | Works. Those stores already treat it as `core`. |
| `load-site-editor.php`. One plugin uses it. | Works with a notice. It runs when the editor opens a template, and on Styles. |
| `admin_print_styles-site-editor.php` and similar hooks | Gone. The new screens have hooks of their own, such as `load-appearance_page_templates`. |
| `$pagenow` is `site-editor.php`, or the base or ID of the screen is `site-editor`. Seven plugins check one of them. | The screen of the editor for templates still has that base and ID, and `$_REQUEST` has `postType` and `postId`. WooCommerce loads the styles of an old template that way, and Jetpack its AI sidebar. `$pagenow` is `post.php` now. |
| The script and style `wp-edit-site` as a dependency | Works. In the editor of templates, the script is an empty one that depends on `wp-edit-post`, which has what plugins use. |
| `wp.editSite.initializeEditor()` | Gone |
| `site_editor_no_javascript_message` | Gone. `block_editor_no_javascript_message` is for the editor. |
| Links to `site-editor.php`. Six plugins have some. | Work, through the redirects |

## Order

One draft pull request for each:

1. This plan.
2. The editor of posts opens templates and template parts that are only files.
3. Templates, with template parts.
4. Patterns. The thread that redesigns the pattern library owns the list and its filters.
5. Navigation.
6. Styles, with the Style Book, the revisions and the preview of a theme.
7. Fonts on the server, and Connectors in the same way.
8. The logo in Settings → General.
9. The redirects, and the links and commands of core.
10. The end of `site-editor.php` as an application, with an entry in `FORK.md` about what is not used anymore. `gutenberg/packages/edit-site` and the `site-editor-v2` routes stay as they are, so that the daily sync has no conflicts there.

Speed is measured before and after for each: how long a screen takes to open, and how much JavaScript it loads.
