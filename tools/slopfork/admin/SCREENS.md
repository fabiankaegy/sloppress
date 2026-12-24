# Every file of the admin

The goal is that React on the server shows every screen of the admin. This table has every file in `src/wp-admin/`, so that it is clear what is missing. `tests/phpunit/tests/admin/wpAdminAppInventory.php` fails when a file is not here, or when the state is not what the code does.

| State | What it means |
| --- | --- |
| done | The server renders the screen with React, with the lists and forms of the app. It opens from the menu, and works, without a page load. The classic screen is there when something fails |
| markup | The same, but inside the frame and the header, the content is still the markup of WordPress, with the design of the app. This is on the way to `done`, and does not count as finished |
| open | The classic screen |
| own app | Already an app in JavaScript, such as the block editor. It only needs the way in and out |
| no screen | Nobody sees it |
| setup | Runs before WordPress works, so it can not use React |

A screen with parts has one row. FORK.md says which parts of a screen are not converted.

| File | State | Notes |
| --- | --- | --- |
| `_index.php` | no screen | Part of `index.php` |
| `about.php` | markup | The header is React. The text belongs to the release, so it stays as WordPress prints it |
| `admin-ajax.php` | no screen | Answers requests |
| `admin-footer.php` | no screen | Part of the screens |
| `admin-functions.php` | no screen | Part of the screens |
| `admin-header.php` | no screen | Part of the screens |
| `admin-post.php` | no screen | Answers requests |
| `admin.php` | open | Loads WordPress. As `admin.php?page=`, it has the screens of plugins |
| `async-upload.php` | no screen | Answers requests |
| `authorize-application.php` | done | Without JavaScript, the answer to the form is the classic screen |
| `comment.php` | done |  |
| `contribute.php` | markup | The header is React. The text belongs to the release, so it stays as WordPress prints it |
| `credits.php` | markup | The header is React. The text belongs to the release, so it stays as WordPress prints it |
| `custom-background.php` | no screen | Only loads its class. The screen is `themes.php?page=` |
| `custom-header.php` | no screen | Only loads its class. The screen is `themes.php?page=` |
| `customize.php` | own app | The Customizer |
| `edit-comments.php` | done |  |
| `edit-form-advanced.php` | open | The classic form of a post. `post.php` and `post-new.php` load it |
| `edit-form-blocks.php` | own app | The block editor. `post.php` and `post-new.php` load it |
| `edit-form-comment.php` | no screen | Part of `comment.php` |
| `edit-link-form.php` | no screen | Part of `link.php` and `link-add.php` |
| `edit-tag-form.php` | no screen | Part of `term.php` |
| `edit-tags.php` | done |  |
| `edit.php` | done | The lists of posts. A few lists stay classic, see FORK.md |
| `erase-personal-data.php` | open |  |
| `export-personal-data.php` | open |  |
| `export.php` | open |  |
| `font-library.php` | own app |  |
| `freedoms.php` | markup | The header is React. The text belongs to the release, so it stays as WordPress prints it |
| `import.php` | open |  |
| `index.php` | done | The dashboard. Widgets of plugins keep their markup |
| `install-helper.php` | setup |  |
| `install.php` | setup |  |
| `link-add.php` | open |  |
| `link-manager.php` | open |  |
| `link-parse-opml.php` | no screen | Part of an importer |
| `link.php` | open |  |
| `load-scripts.php` | no screen | Answers requests |
| `load-styles.php` | no screen | Answers requests |
| `media-new.php` | done |  |
| `media-upload.php` | no screen | The dialog for files from before the media modal, in an `iframe` |
| `media.php` | no screen | Only redirects |
| `menu-header.php` | no screen | Part of the screens |
| `menu.php` | no screen | Part of the screens |
| `moderation.php` | no screen | Only redirects |
| `ms-admin.php` | no screen | Only redirects |
| `ms-delete-site.php` | open |  |
| `ms-edit.php` | no screen | Only redirects |
| `ms-options.php` | no screen | Only redirects |
| `ms-sites.php` | no screen | Only redirects |
| `ms-themes.php` | no screen | Only redirects |
| `ms-upgrade-network.php` | no screen | Only redirects |
| `ms-users.php` | no screen | Only redirects |
| `my-sites.php` | open |  |
| `nav-menus.php` | open |  |
| `network.php` | open |  |
| `options-connectors.php` | own app |  |
| `options-discussion.php` | done |  |
| `options-general.php` | done |  |
| `options-head.php` | no screen | Part of the screens |
| `options-media.php` | done |  |
| `options-permalink.php` | done |  |
| `options-privacy.php` | done |  |
| `options-reading.php` | done |  |
| `options-writing.php` | done |  |
| `options.php` | done |  |
| `plugin-editor.php` | markup |  |
| `plugin-install.php` | done | A tab that a plugin prints on its own keeps its markup |
| `plugins.php` | done |  |
| `post-new.php` | no screen | Loads the block editor or the classic form |
| `post.php` | done | The page of a file. For other posts, it loads the block editor or the classic form |
| `press-this.php` | no screen | Only loads the plugin with the same name |
| `privacy-policy-guide.php` | open |  |
| `privacy.php` | markup | The header is React. The text belongs to the release, so it stays as WordPress prints it |
| `profile.php` | done |  |
| `revision.php` | open |  |
| `setup-config.php` | setup |  |
| `site-editor.php` | own app |  |
| `site-health-info.php` | no screen | Part of `site-health.php` |
| `site-health.php` | open |  |
| `term.php` | done |  |
| `theme-editor.php` | markup |  |
| `theme-install.php` | markup |  |
| `themes.php` | done | Also has the background and the header, as `themes.php?page=` |
| `tools.php` | open |  |
| `update-core.php` | markup | An update of WordPress itself needs a page load. The fork has none |
| `update.php` | markup | The answer when something is installed |
| `upgrade-functions.php` | no screen | Part of the screens |
| `upgrade.php` | setup |  |
| `upload.php` | done |  |
| `user-edit.php` | done |  |
| `user-new.php` | done |  |
| `users.php` | done |  |
| `widgets-form-blocks.php` | own app | The widgets as blocks. `widgets.php` loads it |
| `widgets-form.php` | open | The classic widgets. `widgets.php` loads it |
| `widgets.php` | no screen | Loads one of the two widget screens |
| `network/about.php` | open |  |
| `network/admin.php` | open | Loads WordPress. As `admin.php?page=`, it has the screens of plugins |
| `network/contribute.php` | open |  |
| `network/credits.php` | open |  |
| `network/edit.php` | no screen | Answers requests |
| `network/freedoms.php` | open |  |
| `network/index.php` | done |  |
| `network/menu.php` | no screen | Part of the screens |
| `network/plugin-editor.php` | open |  |
| `network/plugin-install.php` | open |  |
| `network/plugins.php` | open |  |
| `network/privacy.php` | open |  |
| `network/profile.php` | open |  |
| `network/settings.php` | open |  |
| `network/setup.php` | open |  |
| `network/site-info.php` | open |  |
| `network/site-new.php` | open |  |
| `network/site-settings.php` | open |  |
| `network/site-themes.php` | open |  |
| `network/site-users.php` | open |  |
| `network/sites.php` | open |  |
| `network/theme-editor.php` | open |  |
| `network/theme-install.php` | open |  |
| `network/themes.php` | open |  |
| `network/update-core.php` | open |  |
| `network/update.php` | open |  |
| `network/upgrade.php` | open |  |
| `network/user-edit.php` | open |  |
| `network/user-new.php` | open |  |
| `network/users.php` | open |  |
| `user/about.php` | open |  |
| `user/admin.php` | open | Loads WordPress. As `admin.php?page=`, it has the screens of plugins |
| `user/contribute.php` | open |  |
| `user/credits.php` | open |  |
| `user/freedoms.php` | open |  |
| `user/index.php` | done |  |
| `user/menu.php` | no screen | Part of the screens |
| `user/privacy.php` | open |  |
| `user/profile.php` | open |  |
| `user/user-edit.php` | open |  |
