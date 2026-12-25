# Add a screen to the admin app

Every new screen of the admin is one of this app. PHP puts its data into the page, so React draws it without a request, and other screens open without a page load. A test fails when new code in WordPress uses `admin-header.php`, `add_settings_field()`, `WP_List_Table` or `.form-table`. Plugins can use all of these as before.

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

The URL is `tools.php?page=notes`. The function in `data` returns an array with everything that the component needs, such as the notes. It ends up in the page as JSON, so return only what this user can see. It runs again after each change. The app checks the capability before it calls the function.

A screen that WordPress has already, with a file of its own, keeps its address: `'file' => 'font-library.php'` shows the app in place of what the file prints. The file still checks what the user can do, and its entry in the menu stays.

Core has a function for this in the file of the feature, on the `admin_menu` hook.

## 2. Render it

Add the component to `pages.ts`, by the slug. Its prop `screen` is what the function in `data` returned:

```tsx
export function NotesScreen( { screen }: { screen: NotesData } ) {
	const admin = useAdminScreen( screen );
	return <AdminScreen admin={ admin }>…</AdminScreen>;
}
```

The components in `pages.ts` are in one script, with the dashboard and the other screens that are not lists. A screen with much code has a script of its own, which only loads there: add a package like `gutenberg/packages/admin-app-fonts/`, whose `index.ts` calls `registerBundle( 'page-notes', NotesScreen )`, and name it in PHP with `'script' => 'wp-admin-app-notes'`. The stylesheet of the package has the same handle, and needs an entry in `wp_default_styles()`.

`AdminScreen` has the frame, the header, the notices and the messages. What to put in it:

- **A list:** `DataViews`. Keep the page, the search and the filters in the URL with `admin.navigate( url )`, and read them from `$_GET` in PHP. `admin-post-list/` does that.
- **A form:** `useRecordForm()` and `RecordForm` from `@wordpress/dataviews`. `admin-post-list/quick-edit.tsx` does that, also with errors for a field that come from the server.
- **A form with meta boxes:** `MetaBoxForm` in `meta-boxes/`, with the boxes from `wp_admin_app_read_meta_boxes()`. `links/link-screen.tsx` does that. One form is around both panels, so a box of a plugin can be in each. Give the component of a box in `components`, by its ID. A box without one keeps its markup. The values of the fields are in `useFormValues()`, and a control that is no input of the browser, such as a switch, needs a `ValueField` with its name.
- **The header:** Data from PHP can have a `primaryAction`, which is the button with a plus, `links`, and a `description` when there is something to say. The prop `actions` has more buttons. `navigation` has the views of a list, or the parts of a screen. Give a view its number as `count`, not in the label. One with a count of 0 only shows while it is open. Call the first one "All". `count` is the text next to the title, such as "Showing 20 of 300 items" from `getItemCount( 20, 300 )`. A screen for one item, such as the form of a post, has the property `header` instead, with breadcrumbs, badges and its own buttons.
- **Two or three things next to each other:** Panels, see below. Do not draw a line in one surface.
- **A notice:** `admin.showMessage( text )` for what is only interesting now. Anything else is an admin notice in PHP, or `Notice` from `@wordpress/ui`.
- **The rest:** `@wordpress/ui` first, then `@wordpress/components`. The design comes with them. Styles of a screen are in `style.css`, with the `--wpds-*` variables.

### Panels

Each panel is a surface of its own on the frame, and scrolls on its own. The content of `AdminScreen` is the first one, with the title of the screen and the main button. The prop `panels` has the others, one or two:

```tsx
const [ isOpen, setIsOpen ] = useState( false );

<AdminScreen
	admin={ admin }
	width="list"
	panels={
		<AdminPanel
			title={ note.title }
			hasPadding
			footer={ <SaveButton /> }
			isOpen={ isOpen }
			onClose={ () => setIsOpen( false ) }
		>
			<NoteForm note={ note } />
		</AdminPanel>
	}
>
	<DataViews … />
</AdminScreen>
```

- **`isOpen` is for narrow windows.** Without room for all panels, the last one that is open shows alone, with a button to go back that calls `onClose`. With room, all of them show. The styles decide that, not JavaScript, so nothing jumps when the screen opens. Do the same for anything that is only for one of the two cases: the class `admin-app__only-narrow` hides an element when there is room.
- **The way in:** When nothing in the first panel opens the other one, give `actions` a button with `opensPanel: true`. It only shows when the panel has no room, like "Add Category" on a phone.
- **Buttons of the header** are `actions` with `isPrimary: true`. `variant: 'primary'` is for the main one, such as the one that saves, and `hasPlus: true` for one that adds something. `footer` is what stays at the bottom of the first panel. When the title is more than text, `AdminScreen` has `title`, and `AdminPanel` has `heading`.
- **`canClose`** is for a panel that people open and close, such as the details of a file. It also goes away when there is room, and closes with its button or Escape. Leave it in `panels` with `isOpen={ false }`, so that the focus can go back to where it was.
- **`width`:** `list` (320 to 420 pixels) for a list with a preview, `navigation` (300 to 340) for a tree, and `details` (356) for a few fields next to a wide list. The default is the rest of the room. The one of the first panel is a prop of `AdminScreen`.
- **A list with a preview,** such as posts, styles or a menu, is always the same two panels: `width="list"` on `AdminScreen`, and an `AdminPanel` for the rest of the room. Both headers have the same height, so do not add a description there. `hasHeader={ false }` gives the preview all of the panel. The header with the way back still shows without room for two panels. Put what is in the preview into one component, such as `PreviewCanvas` in `../admin-post-list/`, without a `key`: it keeps the last item until the next one is there.
- **Three panels** are only for something that belongs to what is in the second one, such as the settings of a menu item. They need 1200 pixels. With less, the first one is behind the button to go back.

`panels` can come and go. The content keeps its state.

## 3. Change something

Register a function in PHP. Its `permission_callback` **checks the capability**, because anyone can send the request. The app checks the nonce.

```php
add_action( 'admin_init', function () {
	wp_register_admin_app_function( 'my-plugin/remove-note', array(
		'callback'            => 'my_remove_note',
		'permission_callback' => fn() => current_user_can( 'manage_options' ),
	) );
} );
```

`callFunction( 'my-plugin/remove-note', id )` calls it, and returns what it returns. The answer also has the new data of the screen. A function that changes nothing has `'is_readonly' => true`, and then the screen stays as it is. When the REST API already has the change that you need, use that instead.

`admin.change()` waits for it, and shows what went wrong. To show the result before the server answers, use `useOptimistic()`:

```tsx
const [ notes, hideNote ] = useOptimistic( screen.notes, ( all, id ) => all.filter( ( note ) => note.id !== id ) );

admin.change( async () => {
	hideNote( id );
	await callFunction( 'my-plugin/remove-note', id );
	return __( 'Note removed.' );
}, __( 'The note could not be removed.' ) );
```

What `hideNote()` did lasts as long as the change. When the answer is there, the list is the one of the server. When PHP returns a `WP_Error`, the note is back, and the second text shows with the message of the error behind it.

## 4. Leave it

`navigate()` and links ask before unsaved changes are lost, when a listener for `beforeunload` calls `event.preventDefault()`. That also works for page loads. Code that replaces a form in another way calls `canLeave()` first. `replaceAddress( url )` changes the URL without a request, such as for the item that is selected.

## How plugins extend it

Follow "Extension points" in `FORK.md`. For fields, columns, actions and views, use `wp_register_entity_fields()`, `wp_register_entity_actions()` and the `get_entity_view_config_…` filters in the function that returns the data, like the list of posts does. For anything else, that function applies a filter with the data of the screen. The hooks of the admin, such as `admin_notices`, `admin_enqueue_scripts` and `load-{$hook}`, work on these screens too.

## Before you open the pull request

Run `npm run build:dev`, add a test to `tests/e2e/specs/` that works with the screen, and add the screen to your entry in `FORK.md`.
