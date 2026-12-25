# Admin app

The screens of the WordPress admin, as the script `wp-admin-app` and its stylesheet. The code is in `gutenberg/routes/admin-screen/`, `admin-app/`, `admin-post-list/` and `admin-media/`. `gutenberg/routes/admin-screen/README.md` says how to add a screen.

This is a package, because `@wordpress/build` makes only modules of routes. A module runs after the whole page, with all scripts of plugins, and the screen would be empty until then.
