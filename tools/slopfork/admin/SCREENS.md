# Every file of the admin

The goal is that React on the server shows every screen of the admin. This table has every file in `src/wp-admin/`, so that it is clear what is missing. `tests/phpunit/tests/admin/wpAdminAppInventory.php` fails when a file is not here, or when the state is not what the code does.

| State | What it means |
| --- | --- |
| done | The server renders the screen with React, with the lists and forms of the app. It opens from the menu, and works, without a page load. The classic screen is there when something fails |
| done, release text | The same, for the screens about WordPress. The header, the tabs and the design are React. The text is the markup of the release, because it is different in each one |
| markup | The same as `done`, but inside the frame and the header, the content is still the markup of WordPress, with the design of the app. This is on the way to `done`, and does not count as finished |
| open | The classic screen |
| own app | Already an app in JavaScript, such as the block editor. It only needs the way in and out |
| no screen | Nobody sees it |
| setup | Runs before WordPress works, so it can not use React |

A screen with parts has one row. FORK.md says which parts of a screen are not converted.

| File | State | Notes |
| --- | --- | --- |
| `_index.php` | no screen | Part of `index.php` |
| `about.php` | done, release text |  |
| `admin-ajax.php` | no screen | Answers requests |
| `admin-footer.php` | no screen | Part of the screens |
| `admin-functions.php` | no screen | Part of the screens |
| `admin-header.php` | no screen | Part of the screens |
| `admin-post.php` | no screen | Answers requests |
| `admin.php` | open | Loads WordPress. As `admin.php?page=`, it has the screens of plugins |
| `async-upload.php` | no screen | Answers requests |
| `authorize-application.php` | done | Without JavaScript, the answer to the form is the classic screen |
| `comment.php` | done |  |
| `contribute.php` | done, release text |  |
| `credits.php` | done, release text |  |
| `custom-background.php` | done | The screen is `themes.php?page=custom-background`, for a theme that supports it. |
| `custom-header.php` | done | The screen is `themes.php?page=custom-header`, for a theme that supports it. The step that crops an image keeps its markup |
| `customize.php` | own app | The Customizer. It is not React |
| `edit-comments.php` | done |  |
| `edit-form-advanced.php` | open | The classic form of a post. The app has its own form for posts without the block editor, so this one is only for a plugin that asks for it, and when the app does not work |
| `edit-form-blocks.php` | own app | The block editor. `post.php` and `post-new.php` load it |
| `edit-form-comment.php` | no screen | Part of `comment.php` |
| `edit-form-template.php` | own app | The block editor for templates. `post.php` loads it |
| `edit-link-form.php` | no screen | Part of `link.php` and `link-add.php` |
| `edit-tag-form.php` | no screen | Part of `term.php` |
| `edit-tags.php` | done | The terms of every taxonomy, also when a plugin sorts them by dragging |
| `edit.php` | done | The lists of posts, of every post type with a screen, also patterns and navigation menus. One that a plugin sorts with SortableJS, or saves with a button, stays classic |
| `erase-personal-data.php` | done |  |
| `export-personal-data.php` | done |  |
| `export.php` | done |  |
| `font-library.php` | done | A page of the app at the address of the file. See `admin-app-fonts.php` |
| `freedoms.php` | done, release text |  |
| `import.php` | done |  |
| `index.php` | done | The dashboard. Widgets of plugins keep their markup |
| `install-helper.php` | setup |  |
| `install.php` | setup |  |
| `link-add.php` | done | Boxes of plugins keep their markup |
| `link-manager.php` | done | Only there when a plugin turns the links on |
| `link-parse-opml.php` | no screen | Part of an importer |
| `link.php` | done | Boxes of plugins keep their markup |
| `load-scripts.php` | no screen | Answers requests |
| `load-styles.php` | no screen | Answers requests |
| `media-new.php` | done |  |
| `media-upload.php` | no screen | The dialog for files from before the media modal, in an `iframe`. It has the design of the app, and the markup of WordPress and plugins |
| `media.php` | no screen | Only redirects |
| `menu-header.php` | no screen | Part of the screens |
| `menu.php` | no screen | Part of the screens |
| `moderation.php` | no screen | Only redirects |
| `ms-admin.php` | no screen | Only redirects |
| `ms-delete-site.php` | done | The link in the email opens the classic answer |
| `ms-edit.php` | no screen | Only redirects |
| `ms-options.php` | no screen | Only redirects |
| `ms-sites.php` | no screen | Only redirects |
| `ms-themes.php` | no screen | Only redirects |
| `ms-upgrade-network.php` | no screen | Only redirects |
| `ms-users.php` | no screen | Only redirects |
| `my-sites.php` | done | What plugins add keeps its markup |
| `nav-menus.php` | open | Opens `themes.php?page=navigation`. `admin_screen=classic` still shows it, for boxes of plugins that only work there |
| `network.php` | done | Only shows with `WP_ALLOW_MULTISITE` |
| `options-connectors.php` | done | The screen "Connections", at the address of the file. See `admin-app-connections.php` |
| `options-discussion.php` | done |  |
| `options-general.php` | done |  |
| `options-head.php` | no screen | Part of the screens |
| `options-media.php` | done |  |
| `options-permalink.php` | done |  |
| `options-privacy.php` | done |  |
| `options-reading.php` | done |  |
| `options-writing.php` | done |  |
| `options.php` | done |  |
| `plugin-editor.php` | done |  |
| `plugin-install.php` | done | A tab that a plugin prints on its own keeps its markup. The page with the details of a plugin only shows in a frame, and its address opens the drawer |
| `plugins.php` | done |  |
| `post-new.php` | no screen | Loads the block editor or the form of a post |
| `post.php` | done | The page of a file. For other posts, it loads the block editor or the form of a post |
| `press-this.php` | no screen | Only loads the plugin with the same name |
| `privacy-policy-guide.php` | done |  |
| `privacy.php` | done, release text |  |
| `profile.php` | done |  |
| `revision.php` | done | The block editor has a view of its own |
| `setup-config.php` | setup |  |
| `site-editor.php` | own app | Its code does not run. The address leads to the screen that has the same part now |
| `site-health-info.php` | no screen | Part of `site-health.php` |
| `site-health.php` | done |  |
| `term.php` | done |  |
| `theme-editor.php` | done |  |
| `theme-install.php` | done | What a plugin prints on a tab of its own keeps its markup |
| `themes.php` | done | Also has the background and the header, as `themes.php?page=` |
| `tools.php` | done |  |
| `update-core.php` | done | An update of WordPress itself needs a page load. The fork has none |
| `update.php` | done | The answer when something is installed. The form for the credentials, and what a plugin installs on its own, keep their markup |
| `upgrade-functions.php` | no screen | Part of the screens |
| `upgrade.php` | setup |  |
| `upload.php` | done |  |
| `user-edit.php` | done |  |
| `user-new.php` | done |  |
| `users.php` | done |  |
| `widgets-form-blocks.php` | own app | The widgets as blocks. `widgets.php` loads it |
| `widgets-form.php` | no screen | Part of `widgets.php` |
| `widgets.php` | done | The classic widgets. For widgets as blocks, it loads `widgets-form-blocks.php`. The form of one widget, for the accessibility mode of WordPress, stays classic |
| `network/about.php` | done, release text |  |
| `network/admin.php` | open | Loads WordPress. As `admin.php?page=`, it has the screens of plugins |
| `network/contribute.php` | done, release text |  |
| `network/credits.php` | done, release text |  |
| `network/edit.php` | no screen | Answers requests |
| `network/freedoms.php` | done, release text |  |
| `network/index.php` | done |  |
| `network/menu.php` | no screen | Part of the screens |
| `network/plugin-editor.php` | done |  |
| `network/plugin-install.php` | done |  |
| `network/plugins.php` | done |  |
| `network/privacy.php` | done, release text |  |
| `network/profile.php` | done |  |
| `network/settings.php` | done |  |
| `network/setup.php` | done | Loads `network.php` |
| `network/site-info.php` | done |  |
| `network/site-new.php` | done |  |
| `network/site-settings.php` | done |  |
| `network/site-themes.php` | done |  |
| `network/site-users.php` | done |  |
| `network/sites.php` | done |  |
| `network/theme-editor.php` | done |  |
| `network/theme-install.php` | done |  |
| `network/themes.php` | done |  |
| `network/update-core.php` | done |  |
| `network/update.php` | done |  |
| `network/upgrade.php` | done | Updates the databases of a few sites after another |
| `network/user-edit.php` | done |  |
| `network/user-new.php` | done |  |
| `network/users.php` | done |  |
| `user/about.php` | done, release text |  |
| `user/admin.php` | open | Loads WordPress. As `admin.php?page=`, it has the screens of plugins |
| `user/contribute.php` | done, release text |  |
| `user/credits.php` | done, release text |  |
| `user/freedoms.php` | done, release text |  |
| `user/index.php` | done |  |
| `user/menu.php` | no screen | Part of the screens |
| `user/privacy.php` | done, release text |  |
| `user/profile.php` | done |  |
| `user/user-edit.php` | done |  |
