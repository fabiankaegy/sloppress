# How a screen of the admin is built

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

- **A list:** `AdminList` from `@wordpress/routes-admin-app/list`, which is `DataViews` with the rules that all lists have. Tell it what to say when it has nothing (`emptyTitle`, `emptyText`), and how to add the first item (`emptyAction`). It decides when the search and the filters show. On a phone, an item has its title first, and then at most two values. Say which with `phoneFields`: the ones that people look for, such as the status and the date. Otherwise, these are the first two columns. `getPhoneUnit` says what a number counts, such as "posts". Keep the page, the search and the filters in the URL with `admin.navigate( url )`, and read them from `$_GET` in PHP. `admin-post-list/` does that.
- **A form:** `useRecordForm()` and `RecordForm` from `@wordpress/dataviews`. `admin-post-list/quick-edit.tsx` does that, also with errors for a field that come from the server.
- **A form with meta boxes:** `MetaBoxForm` in `meta-boxes/`, with the boxes from `wp_admin_app_read_meta_boxes()`. `links/link-screen.tsx` does that. One form is around both panels, so a box of a plugin can be in each. Give the component of a box in `components`, by its ID. A box without one keeps its markup. The values of the fields are in `useFormValues()`, and a control that is no input of the browser, such as a switch, needs a `ValueField` with its name.
- **The header:** Data from PHP can have a `primaryAction`, which is the button with a plus, `links`, and a `description` when there is something to say that the screen does not show. The text of its link is "Learn more", so it does not take a line of its own. The prop `actions` has more buttons. `navigation` has the views of a list, or the parts of a screen. Give a view its number as `count`, not in the label. One with a count of 0 only shows while it is open. Call the first one "All". `count` is the text next to the title, such as "Showing 20 of 300 posts" from `getItemCount( 20, 300, itemWords )`. `AdminList` gets the same `itemWords`. `badges` is for what is about one item, such as "Draft".
- **The buttons of the header on a phone:** Only the most important one stays, so that there is room for the title: the one that opens the other panel, or the one with the plus. A button that saves (`variant: 'primary'`) stays next to it, because people have to see it. The others move into the menu on their own.
- **Two or three things next to each other:** Panels, see below. Do not draw a line in one surface.
- **After saving:** The button says "Saved" until something changes, and `change()` returns `{ content, isVisible: true }`. The text is then only read out, because a message would repeat the button. This is for every result that shows in its place, such as a switch or the state on a card. Without that, return the text, and it is a message.
- **A notice:** `admin.showMessage( text )` for what is only interesting now. Anything else is an admin notice in PHP, or `Notice` from `@wordpress/ui`.
- **A question before an action:** `ConfirmDialog`, with the texts from `questions.ts`. The title is the question, such as "Delete “Notes”?", the text says what is going to happen, and the button names the action, such as "Delete 3 categories", never "OK" or "Yes". The list knows the word for its items (`itemWords`). It starts with the focus on "Cancel", which has no color, so that only the button that deletes is red. Set `focusOnMount="firstContentElement"` on every dialog (`modalFocusOnMount` for an action), so that people can type or answer at once. An action in a list has its own dialog with `RenderModal`, so use `QuestionForm` in it, and the question as its `modalHeader`. Do not ask when "Undo" works: a message with "Undo" is faster for everyone. The exception is something that visitors notice at once, such as moving the homepage to the trash.
- **Nothing to show:** `Empty`, with a title, a sentence and the next step. It is also for something that did not load, with "Try again".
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
	<AdminList … />
</AdminScreen>
```

- **`isOpen` is for narrow windows.** Without room for all panels, the last one that is open shows alone, with a button to go back that calls `onClose`. With room, all of them show. The styles decide that, not JavaScript, so nothing jumps when the screen opens. Do the same for anything that is only for one of the two cases: the class `admin-app__only-narrow` hides an element when there is room.
- **The way in:** When nothing in the first panel opens the other one, give `actions` a button with `opensPanel: true`. It only shows when the panel has no room, like "Add category" on a phone.
- **Buttons of the header** are `actions` with `isPrimary: true`. `variant: 'primary'` is for the main one, such as the one that saves, and `hasPlus: true` for one that adds something. `footer` is what stays at the bottom of the first panel. When the title is more than text, `AdminScreen` has `title`, and `AdminPanel` has `heading`.
- **`canClose`** is for a panel that people open and close, such as the details of a file. It also goes away when there is room, and closes with its button or Escape. Leave it in `panels` with `isOpen={ false }`, so that the focus can go back to where it was.
- **`isEmpty`** says that an open panel only has a hint, such as "Click a file to see its details". Without room for two panels, the first one shows then, and not the hint.
- **`width`:** `list` (320 to 420 pixels) for a list with a preview, `navigation` (300 to 340) for a tree, and `details` (356) for a few fields next to a wide list. The default is the rest of the room. The one of the first panel is a prop of `AdminScreen`.
- **A panel that a button opens,** and that is not there before, has `takesFocus`. Otherwise it can be many steps away for somebody who uses the keyboard. A list with its details does not have it, because people go on in the list.
- **A list with a preview,** such as posts, styles or a menu, is always the same two panels: `width="list"` on `AdminScreen`, and an `AdminPanel` for the rest of the room. Both headers have the same height, so do not add a description there. `hasHeader={ false }` gives the preview all of the panel. The header with the way back still shows without room for two panels. Put what is in the preview into one component, such as `PreviewCanvas` in `../admin-post-list/`, without a `key`: it keeps the last item until the next one is there. The line between the two can be dragged, and the width is remembered for each user and screen (`divider.tsx`), so do not set one.
- **Three panels** are only for something that belongs to what is in the second one, such as the settings of a menu item. They need 1200 pixels. With less, the first one is behind the button to go back.

`panels` can come and go. The content keeps its state.

### Design

All screens are one design, so a screen never needs its own version of something. When a part is missing here, add it to `../admin-app/`, and use it on the other screens too.

- **One edge:** The title, the tabs, the search and the first column start 24 pixels from the edge of the panel. The parts do that on their own, so do not add a margin around them.
- **Text** has seven styles. Use `font: var(--wp-admin-text-label)`, and not a size or a weight:

  | Style | For |
  | --- | --- |
  | `title` | The title of a screen. `AdminScreen` has it. |
  | `section` | The title of a section |
  | `heading` | The title of a card or a group of fields |
  | `label` | The name of a field, an item of a list, a tab |
  | `body` | Everything else |
  | `small` | What explains something else |
  | `code` | Code and keys |

- **Colors, spaces and corners** are `--wpds-*` variables. Red is only for what is broken, or what deletes something.
- **Buttons:** One is `primary`, the one that most people came for, and only that one has the color of the scheme. All others have a neutral outline, on every screen and also with the class `button` of WordPress, so several of them stay quiet. What saves is at the end of the footer, and what deletes is at its start.
- **What is special about an item** is a `Badge` from `@wordpress/ui`, or the class `admin-app__badge` in markup from PHP.
- **Take away first:** No help that repeats a label, no control that has nothing to work on, and no second title.

Look at the screen when it is empty, when nothing matches, with one item and with a thousand, on a phone, at 200 % zoom, in a right-to-left language, and with texts that are 40 % longer, like German.

### Adding something

Where the form for a new item is depends on the form:

- **A panel next to the list** when the list and the form help each other, such as for categories and tags. People see what is there while they name the new one, and can add several.
- **A dialog** when the editor opens after it, such as for patterns and templates. It only asks for what the editor needs to start.
- **A screen** for a long form, such as for users.

### Forms

Every form looks the same, on a page and in a panel, no matter whether it is for settings, a new item, or one that exists.

- **Sections, no cards.** A section has its heading at the start, one sentence below it that says what it is for, and the fields next to it. On a phone, and in a panel, the fields are below the heading. A line is between two sections. A short form in a panel, such as the one to add a category, needs no sections.
- **Fields** have their label above them, and what explains them below. Two short ones that belong together, such as a first and a last name, share a line. A field is as wide as what goes into it: a text has the whole width, a choice or a password half of it, and a number has room for its digits, with what it counts next to it (`unit` in the layout of a classic form). An address or a format in a text is quiet text, and not in a gray box.
- **A switch** is for something that is on or off. A checkbox is for picking several, or for agreeing to something. The switch of a classic form is a checkbox that looks like `Switch` of `@wordpress/ui`, with the same size and the same distance to its label (`admin-app__toggle`). A test compares both.
- **Long explanations of WordPress** get a shorter one in `wp_admin_app_shorten_texts()`, with the same facts. It only looks for the exact text of WordPress, and only in English, so translations and the texts of plugins stay.
- **A required field** says "(required)" after its label. A star would need a text that explains it.
- **One footer,** in the color of the panel, with a line above it. It stays in view. `AdminPanel` has it as `footer`, and the class `admin-app__form-footer` is for a form that is the whole page. Do not add styles for the buttons in it.
- **"Save" is always at the end** and the only primary button. It waits until something is different, and says "Saved" afterwards. A form for something new says what it adds there, such as "Add category".
- **What deletes is at the start,** as red text in the normal weight: a tertiary button with `isDestructive`, as the first child. Everything else that someone can do with the item is in the menu of the header.
- **The title of an item is its name,** and a link before it leads back to the list: "Categories / Design", or "Users / Add user" for a new one. On a phone, the link is an arrow. PHP gives the link as `parent`, see `wp_admin_app_get_item()`. A form in a panel or a dialog says what it does, such as "Add category".
- **Errors** are next to the field that they are about, and the focus goes to the first one.

### Words

- Sentence case: "Add category", also for titles and buttons. Names stay as they are, such as Site Health.
- One word for each action: "Add", "Save", "Move to trash", "Restore", "Delete permanently", "Empty trash". "Delete" is for what has no trash, and "Remove" for what still exists somewhere else.
- A title says what is there, such as "Users". It does not repeat the menu above it: "General", and not "General settings".
- Use a text that WordPress has when there is one, because it has a translation then: "Enabled" and not "On", "Open in new tab" and not "New tab". Capitals do not matter. A new sentence stays English in other languages until someone translates it.
- A sentence is in one language. When a translated word goes into a new sentence, such as the name of a post type, add a short form of the sentence to `WP_SHORT_TEXTS` in `src/wp-includes/script-translations.php`.
- Labels that WordPress prints go through `wp_admin_app_get_label()`. The rest is in the [copy guide](../../docs/contributors/documentation/copy-guide.md).

### What a check finds

`npm run lint:css` fails for a color, a space of more than 2 pixels, a corner or a text that is not from the design system. The rules are in `tools/stylelint/admin-app.js`. For an exception, put the reason next to it: `/* stylelint-disable-next-line color-no-hex -- It is on top of a picture. */`. `test/integration/admin-app-design.test.js` fails for a screen with its own header or its own `DataViews`. It also fails when two screens style the same class name. All styles are in one file, so start a name with the one of its screen.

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

For a change of many items, `runInSteps( ids, run )` sends 50 at a time, and shows how many are done. With more than one step, it belongs into `admin.changeInBackground()`, because React opens no other screen during `change()`. `use-post-changes.ts` in `../admin-post-list/` does both.

## 4. Leave it

`navigate()` and links ask before unsaved changes are lost, when a listener for `beforeunload` calls `event.preventDefault()`. That also works for page loads. Code that replaces a form in another way calls `canLeave()` first. `replaceAddress( url )` changes the URL without a request, such as for the item that is selected.

## How plugins extend it

Follow "Extension points" in `FORK.md`. For fields, columns, actions and views, use `wp_register_entity_fields()`, `wp_register_entity_actions()` and the `get_entity_view_config_…` filters in the function that returns the data, like the list of posts does. For anything else, that function applies a filter with the data of the screen. The hooks of the admin, such as `admin_notices`, `admin_enqueue_scripts` and `load-{$hook}`, work on these screens too.

### Actions in the header

A plugin adds an action to the header of any screen with `wp_register_screen_actions()`, also of one that a plugin has registered with `wp_register_admin_app_page()`. The second argument is the ID of the screen (`get_current_screen()->id`), such as `edit-comments`, `users`, `dashboard` or `settings_page_site-facts`.

```php
add_action( 'init', function () {
	wp_register_script_module( 'acme/comments', plugins_url( 'comments.js', __FILE__ ) );
} );

add_action( 'wp_entity_actions_api_init', function () {
	wp_register_screen_actions(
		'acme',
		'edit-comments',
		array(
			array(
				'id'                  => 'acme/automate',
				'label'               => __( 'Automate…', 'acme' ),
				'permission_callback' => fn() => current_user_can( 'moderate_comments' ),
			),
			array(
				'id'    => 'acme/rules',
				'label' => __( 'Rules', 'acme' ),
				'href'  => 'options-general.php?page=acme-rules',
			),
		),
		'acme/comments'
	);
} );
```

```js
// comments.js
export default {
	'acme/automate': {
		callback: ( items, { registry, onActionPerformed } ) => {},
	},
};
```

- **The format is the one of `wp_register_entity_actions()`,** and so is the registry. `RenderModal` in place of `callback` opens a dialog. The script module only loads when someone uses the action.
- **An action is in the menu ⋮.** With `isPrimary`, it is a button next to the menu, with its `icon` (see `wp_get_icon()`). The main button of a screen is always the one of WordPress. On a phone, all of them are in the menu. The command palette has them too.
- **`href` is for a link,** which needs no script: an address of the web, or a file of the admin.
- **`permission_callback`** decides whether the browser gets the action. What the action does on the server has to check it again, because anyone can send that request.
- A link with the class `page-title-action`, which older plugins print on a screen of WordPress, is still a button in the header.

## Before you open the pull request

Run `npm run build:dev`, add a test to `tests/e2e/specs/` that works with the screen, and add the screen to your entry in `FORK.md`.
