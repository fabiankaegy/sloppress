# Add a screen to the admin app

Every new screen of the admin is one of this app. PHP renders it with React, so the first HTML has the content. In the browser, React continues with it, and other screens open without a page load. A test fails when new code in WordPress uses `admin-header.php`, `add_settings_field()`, `WP_List_Table` or `.form-table`. Plugins can use all of these as before.

The folder `example/` is a complete screen, a list of notes. Its PHP is in `tests/e2e/assets/admin-app-example.php`, and `tests/e2e/specs/admin-app-example.test.js` tests it.

## 1. Register it in PHP

```php
add_action( 'admin_menu', function () {
	wp_register_admin_app_page( 'notes', array(
		'parent'     => 'tools.php',
		'title'      => __( 'Notes' ),
		'capability' => 'manage_options',
		'data'       => 'get_data_for_the_notes',
	) );
} );
```

The URL is `tools.php?page=notes`. The function in `data` returns an array with everything that the component needs, such as the notes and a nonce. It runs again after each change. The app checks the capability before it calls the function.

Core has a function for this in the file of the feature, on the `admin_menu` hook.

## 2. Render it

Add the component to `pages.ts`, by the slug. It runs only on the server, so it can call PHP functions, which it imports from `wordpress`. It gives the data and the server functions to a client component:

```tsx
export function Notes( { screen }: { screen: NotesData } ) {
	return <NotesScreen screen={ screen } serverFunctions={ { ...serverFunctions } } />;
}
```

The file of the client component starts with `'use client'`. It renders on the server and in the browser:

```tsx
export function NotesScreen( { screen, serverFunctions }: Props ) {
	const admin = useAdminScreen( screen );
	return <AdminScreen admin={ admin }>…</AdminScreen>;
}
```

`AdminScreen` has the frame, the header, the notices and the messages. What to put in it:

- **A list:** `DataViews`. Keep the page, the search and the filters in the URL with `admin.navigate( url )`, and read them from `$_GET` in PHP. `admin-post-list/` does that.
- **A form:** `useRecordForm()` and `RecordForm` from `@wordpress/dataviews`. `admin-post-list/quick-edit.tsx` does that, also with errors for a field that come from the server.
- **Tabs and buttons in the header:** The props `navigation` and `actions`. Data from PHP can have a `primaryAction`, `links` and a `description`.
- **A notice:** `admin.showMessage( text )` for what is only interesting now. Anything else is an admin notice in PHP, or `Notice` from `@wordpress/ui`.
- **The rest:** `@wordpress/ui` first, then `@wordpress/components`. The design comes with them. Styles of a screen are in `style.css`, with the `--wpds-*` variables.

The first render has to be the same on the server and in the browser. So do not read `window`, the time or a random number while rendering.

## 3. Change something

A server function is in a file that starts with `'use server'`. It calls a function of PHP, which **checks the nonce and the capability itself**, because anyone can send the request. `refresh()` sends the new screen with the answer.

```ts
export async function removeNote( nonce: string, id: string ) {
	my_remove_note( nonce, id );
	refresh();
}
```

`admin.change()` runs it. To show the result before the server answers, use `useOptimistic()`:

```tsx
const [ notes, hideNote ] = useOptimistic( screen.notes, ( all, id ) => all.filter( ( note ) => note.id !== id ) );

admin.change( async () => {
	hideNote( id );
	await removeNote( nonce, id );
	return __( 'Note removed.' );
}, __( 'The note could not be removed.' ) );
```

What `hideNote()` did lasts as long as the change. When the answer is there, the list is the one of the server. When PHP throws an exception, the note is back, and the second text shows. PHP only sends the text of an exception in development, so return what the user can do about it, like quick edit does.

## 4. Leave it

`navigate()` and links ask before unsaved changes are lost, when a listener for `beforeunload` calls `event.preventDefault()`. That also works for page loads. Code that replaces a form in another way calls `canLeave()` first. `replaceAddress( url )` changes the URL without a request, such as for the item that is selected.

## 5. Movement

A new screen gets the movement between screens without any code. When a panel opens or closes, change the state in `movePanels()`, from `../admin-app`:

```tsx
<Button onClick={ () => movePanels( () => setIsOpen( ! isOpen ) ) } />
```

Tabs, filters, sorting, search and pages of a list do not move. When something else has to, use the design tokens for motion, and keep it usable from the first frame.

## How plugins extend it

Follow "Extension points" in `FORK.md`. For fields, columns, actions and views, use `wp_register_entity_fields()`, `wp_register_entity_actions()` and the `get_entity_view_config_…` filters in the function that returns the data, like the list of posts does. For anything else, that function applies a filter with the data of the screen. The hooks of the admin, such as `admin_notices`, `admin_enqueue_scripts` and `load-{$hook}`, work on these screens too.

## Before you open the pull request

Run `npx grunt build:admin-app`, add a test to `tests/e2e/specs/` that works with the screen and also looks at it without JavaScript, and add the screen to your entry in `FORK.md`.
