# Reference

The details of what `README.md` introduces. `tests/react/demo/` is a plugin that uses everything here.

## Render blocks

A React component can render any block: your own, those of WordPress, and those of other plugins. Name it in a `block.json`:

```json
{
	"name": "my-plugin/tabs",
	"title": "Tabs",
	"component": "file:./view.jsx"
}
```

```jsx
'use client';

export default function Tabs( { attributes, blockProps, children, innerBlocks, context } ) {
	const [ active, setActive ] = useState( 0 );
	return (
		<div { ...blockProps }>
			{ innerBlocks.map( ( { attributes }, index ) => (
				<button key={ index } onClick={ () => setActive( index ) }>{ attributes.title }</button>
			) ) }
			{ children[ active ] }
		</div>
	);
}
```

One app has all blocks of a directory. The build finds them by their `block.json`, and `wp_register_react_app()` registers those that have a `title`:

```bash
npm run build:react-app -- src/blocks --out build/blocks --name my-plugin/blocks
```

```php
add_action( 'init', fn () => wp_register_react_app( __DIR__ . '/build/blocks' ) );
```

To replace what a block of someone else looks like on the site, a `block.json` with its `name` and `component` is enough. Posts and the editor stay as they are, unless you add [`replaceEdit`](#replace-the-editor-of-another-block), and without PHP 8.4 the block renders as before.

| Prop | Content |
| --- | --- |
| `attributes` | All attributes, also those that are only in the HTML of the post. Rich text is HTML, for `dangerouslySetInnerHTML`. |
| `blockProps` | The attributes for the outermost element, such as `className` and `style`. They include what the supports of the block and `render_block` filters add. |
| `innerProps` | The same for an element inside, from supports with `"__experimentalSkipSerialization": true`. If that is `layout`, put them on the element around `children`. |
| `children` | One item for each inner block, no matter whether React or PHP renders it. |
| `innerBlocks` | The `name` of each item in `children`, and its `attributes` if it has a component. |
| `context` | The block context that `usesContext` asks for. |
| `setAttributes` | Only in the editor. |

- The component is a server component, unless its file has `'use client'`. Both get HTML from PHP. The browser only loads JavaScript for client components that are on the page.
- Nested blocks are one React tree, even if there are blocks from PHP in between. So they can share a React context if they are in the same app.
- The page has no additional elements around blocks, so the styles of themes work.
- Props of client components are in the page, where everyone can read them. This includes all attributes of the block.
- `viewScript` and `viewScriptModule` of the block do not load, because the component replaces them.
- When a component removes a block from the page and adds it again, scripts from PHP blocks in it do not run again. Use `hidden` instead.

### Edit blocks in place

`@wordpress/block-primitives` is a different module on each side. In the editor, `RichText` is the one of the block editor, with its toolbar. On the site, it is only the `<h3>`, or nothing if there is no text. The site never loads code of the editor.

| Primitive | In the editor | On the site | Its value |
| --- | --- | --- | --- |
| `RichText` | Text with the toolbar for formats | The element in `tagName` | HTML |
| `Image` | Upload, media library or URL, "Replace" and "Edit image" in the toolbar, alternative text in the sidebar | `<img>`, with `srcset` and lazy loading from WordPress | `{ id, url, alt, width, height }` |
| `Video`, `Audio` | The same, without a text | `<video>`, `<audio>` | `{ id, url }` |
| `Link` | The link control in the toolbar and with ⌘K, around editable content | `<a>` | `{ url, opensInNewTab }` |
| `Icon` | The icon library | `<span>` with the SVG | The name, such as `core/bell` |
| `DateTime` | The date picker in the toolbar | `<time>` in the language of the site | A date |
| `Repeat` | A list that people edit in place, see below | Its items | An array |
| `Query` | The inner blocks for each post, see below | The same | `{ postType, perPage, … }` |
| `Pagination` | An example with editable texts, see below | Links to the other pages of a `Query` | The same as for the `Query` |

```jsx
<Image attribute="photo" className="my-card__photo" />
<Link attribute="link" className="wp-element-button">
	<RichText attribute="linkText" tagName="span" placeholder="Add text…" />
</Link>
```

- **Attributes:** `RichText`, `Icon` and `DateTime` are a `string`, `Repeat` is an `array`, and the others are an `object`, such as `"photo": { "type": "object" }`. The build tells if one has another type. Other props are for the element, such as `controls` of a video.
- **Nothing to show:** Without a file or a text, there is no element on the site. The same goes for a `Link` that only has a `RichText`, if that is empty. To leave out even more, check for `setAttributes`, which only the editor has: `if ( ! attributes.text && ! setAttributes ) { return null; }`.
- **More than one:** Give each a `label`, such as `label="Before"`, so that people know which one a control is for.
- **Images:** `size` is the size to use, by default `large`. With `alt`, the component decides about the alternative text, and there is no control for it. As in all blocks, images have a `width` and a `height`, so they need `height: auto` in your CSS. If a client component only adds an image later in the browser, it has no `srcset`. `focalPoint` lets people choose the part that is always visible, and `placeholder={ false }` hides the placeholder if there is no image.
- **Images that people can resize:** `<Image attribute="photo" resizable { ...innerProps } />` has handles. They change the same width as the field in the sidebar, so the block needs `"supports": { "dimensions": { "width": true, "__experimentalSkipSerialization": true } }`, which puts the width into `innerProps`. It does not work for images in lists.
- **Links:** Without a URL, an `optional` link is only its content. If the only text in a link is empty, it gets the title of the page that people choose.
- **Keyboard:** Enter at the end of a text goes to the next text or inner block, and after the last one it adds a block. Shift+Enter adds a line, unless the text has `disableLineBreaks`. Backspace in an empty block removes it. Lists have [their own keys](#lists).
- **Blocks with one text, such as buttons:** With `"supports": { "splitting": true }`, Enter adds another block of the same kind or divides the text, and Backspace joins two of them. In a group that only has such blocks (`allowedBlocks`), Enter in an empty one goes on after the group. It needs only one attribute with text.
- **Titles that open something:** A click on a text in a `<summary>`, or in a button with `aria-expanded`, opens what belongs to it, but does not close it, so that people can place the cursor.
- **Icons:** `size` is 24 by default. An icon with an `aria-label` is an image for screen readers, and all others are hidden from them.
- **Dates:** `format` is one of PHP, by default that of the site.
- **Live values:** Texts and links can have a bit, such as the title of the post, as in every other block. The attributes that a component gets have its current value, which is as safe as that of a paragraph. A component with PHP functions shows the saved value in the editor.
- **Which value:** `attribute` is the name of an attribute of the block. For anything else, use `value` and `onChange`, for example for the attributes of inner blocks: `<RichText value={ item.attributes.title } onChange={ ( title ) => item.setAttributes( { title } ) } />`. A client component inside of a server component does not know its block, so it always needs a `value`.
- **`setAttributes`:** The component and the items in `innerBlocks` have it, but only in the editor. Only call it in functions that run in the editor, such as `onChange`.
- **Inner blocks:** People can add blocks where the component puts its `children`. Without `children`, the block cannot have any. `allowedBlocks` and `template` go in the `block.json`.
- **State, effects and context** work in the editor as they do on the site. Server functions do nothing there.
- **In the post:** Attributes are in the comment of the block, and inner blocks are saved as always. There is no HTML of the component that could get out of date. This also means that without the plugin or PHP 8.4, only the inner blocks are on the page.
- A block with an `editorScript` keeps its own `edit`. So do blocks of someone else, unless you replace it.

#### Lists

```jsx
<Repeat attribute="events" label="Event" tagName="ul">
	{ ( event, index ) => (
		<li>
			<Icon attribute="icon" />
			<RichText attribute="title" tagName="strong" disableLineBreaks />
		</li>
	) }
</Repeat>
```

- In `Repeat`, `attribute` is the name of a property of the item.
- The toolbar has a menu with the name in `label`, to move, add, duplicate and delete items. Enter in a text with `disableLineBreaks` adds an item, and Backspace in an empty one removes it. Several images at once fill several items.
- Without items there is one to start with, unless the list is `optional`. `orientation="horizontal"` changes the names in the menu.
- An item can have another `Repeat`, such as a submenu.
- Properties with a `label` in `"items": { "type": "object", "properties": { … } }` are the settings of the current item in the sidebar.
- Use inner blocks instead if people should add different things, or if each item has styles of its own.

#### Posts

```jsx
<Query attribute="query">{ ( post, blocks ) => <li><a href={ post.url }>{ post.title }</a>{ blocks }</li> }</Query>
```

`Query` renders the inner blocks for each post. In the editor, people edit those of one post, and the others are previews. It only works in server components, and has published posts only. `getPosts( query )` from `@wordpress/react-server` returns the posts for a component that uses PHP.

```jsx
<Pagination attribute="query">
	<PreviousPage attribute="newer"><span aria-hidden="true">← </span></PreviousPage>
	<PageNumbers midSize={ 2 } />
	<NextPage attribute="older"><span aria-hidden="true"> →</span></NextPage>
</Pagination>
```

`Pagination` is the navigation for the `Query` with the same attribute. If there is only one page, there is none.

- `PreviousPage` and `NextPage` have the text in their `attribute`, or "Previous Page" and "Next Page" without one. Their children are next to the text, for an arrow. `midSize` is how many numbers there are on each side of the current one.
- The page is in the URL, so links work without JavaScript.
- With `clientNavigation`, the browser only replaces the block, as in the query loop: it keeps the rest of the page, and moves the focus to the first link in `.wp-block-post-template`. The block needs one element around the posts and the navigation. Links load a new page if a block in it does not support this, or runs React in the browser.
- For the look of the theme, use the classes of WordPress, as in the block "Query Loop (React)" of the demo.

#### Controls

An attribute gets a control of WordPress, where people know it from other blocks. With only a `label`, that is one for its type in the sidebar. Others have a name:

```json
"level": { "type": "integer", "enum": [ 2, 3, 4 ], "default": 3, "control": "headingLevel" },
"accent": { "type": "string", "label": "Accent", "control": "color" }
```

| `control` | Where | Value |
| --- | --- | --- |
| `headingLevel` | Toolbar | A number. The levels are in `enum`. |
| `justification`, `verticalAlignment`, `contentPosition` | Toolbar | Such as `left`, `top` or `center center` |
| `color` | Color panel | For `style`: `var(--wp--preset--color--…)`, or the color |
| `spacing` | Dimensions panel | For `style`: `var(--wp--preset--spacing--…)`, or a size |
| `range` | Settings | A number between `minimum` and `maximum`, in steps of `step` |
| `post`, `term` | Settings | An id, or several if the `type` is `array`. `postType` and `taxonomy` say of what. |
| `query` | Settings | What `Query` and `getPosts()` need |

Text alignment, width, colors of the whole block and more come from its supports, as always.

For everything else, name a second file in the `block.json`: `"editorControls": "file:./controls.jsx"`. Only the editor loads it, so it can import every package of the editor. Use the controls of `@wordpress/block-editor` where there is one, so that people find what they know from other blocks.

```jsx
import { BlockControls, BlockVerticalAlignmentControl } from '@wordpress/block-editor';

export default function Controls( { attributes, setAttributes } ) {
	return (
		<BlockControls group="block">
			<BlockVerticalAlignmentControl value={ attributes.position } onChange={ ( position ) => setAttributes( { position } ) } />
		</BlockControls>
	);
}
```

It gets `attributes`, `setAttributes`, `context`, `innerBlocks`, `clientId` and `isSelected`.

#### Icon of the block

`"icon": "core/quote"` in the `block.json` is one of `@wordpress/icons`, and `"icon": "file:./icon.svg"` your own.

#### Components that use PHP

A component that imports `wordpress` can be a part of a block that people edit:

```jsx
<section { ...blockProps }>
	<RichText attribute="title" tagName="h3" />
	<LatestPosts count={ attributes.count }>
		<RichText attribute="note" tagName="p" />
	</LatestPosts>
</section>
```

In the editor, PHP renders `LatestPosts` when its props change. The text in it is still editable, because elements stay in the browser.

- It has to be in another file than the component of the block. The build finds out itself which components need PHP, also if they only use a function from a file that does.
- Its props can be data and elements, but not functions.
- **Everyone who can edit posts can ask for it with any props.** So check in the component what people are allowed to see, like in a server function.
- It sees the post as it was saved last.
- To let PHP render the whole block instead, add `"supports": { "autoRegister": true }`. People can then only change it in the sidebar.

#### Replace the editor of another block

With `"replaceEdit": true` next to the `name` and `component`, the component also replaces the editor of a block of WordPress or of another plugin. That includes its controls, so add your own with `editorControls`. The block still saves the same HTML, so posts are valid, with and without your plugin.

`<Blocks post={ id } />` from `@wordpress/react-server` renders the content of a post in a server component, also as a part of the tree.

## Other apps

An app can also be one component that renders anywhere, such as in a shortcode or a template. The default export of the entry is a server component:

```jsx
import { get_posts } from 'wordpress';
import { LikeButton } from './like-button'; // Has 'use client'.
import { like } from './actions'; // Has 'use server'.

export default function Posts( { count } ) {
	return get_posts( { numberposts: count } ).map( ( post ) => (
		<article key={ post.ID }>
			<h2>{ post.post_title }</h2>
			<LikeButton action={ like.bind( null, post.ID ) } />
		</article>
	) );
}
```

```bash
npm run build:react-app -- src/app.jsx --out build/posts --name my-plugin/posts
```

Import CSS files in any component to add them to the stylesheet of the app. Its handle is `react-my-plugin-posts`.

```php
add_action( 'init', fn () => wp_register_react_app( __DIR__ . '/build/posts' ) );

// In a shortcode, a widget or a template. Without client components, the browser loads no JavaScript.
echo wp_render_react_app( 'my-plugin/posts', array( 'count' => 5 ) );

// As the whole document, if the app renders `<html>`. What is in a `<Suspense>` follows when it is ready.
wp_stream_react_app( 'my-plugin/page' );
```

WordPress adds classes to `<body>` in the browser, so give it `suppressHydrationWarning`.

## Server functions

Functions with `'use server'` run in PHP when the browser calls them, or when a form with them is sent, even without JavaScript.

- **Everyone can call them, with any arguments.** This includes arguments from `bind()` and variables of the component around them. Check them, and check what the user is allowed to do.
- Calls from other sites are refused, so there is no need for a nonce.
- `refresh()` from `@wordpress/react-server` renders the app again after the function. In the browser, it does so at any time.
- `wp_safe_redirect()` works.
- The browser never sees the message of an error. It is in the error log.

What a server component passes to a client component is in the page, where everyone can read it. The same goes for the props of an app.

## Write components in PHP

```php
use function WordPress\React\{await, client, fetch, h, suspense};

$weather = function ( array $props ) {
	$response = await( fetch( "https://example.org/{$props['city']}" ) ); // Other components continue meanwhile.
	return h( 'p', array( 'className' => 'weather' ), $response['status'] );
};
echo WordPress\React\App::render( suspense( 'Loading…', h( $weather, array( 'city' => 'Berlin' ) ) ) )['html'];
```

## Errors

A block with an error is not on the page, but the rest of the page is. The reason is in the error log. It is also in the place of the block if `WP_DEBUG_DISPLAY` is on, or while `--watch` runs, for people who can activate plugins.

## Limits

- PHP needs the extensions `dom`, `intl`, `mbstring` and `zlib`, and `curl` for `fetch()`.
- WordPress returns titles and excerpts as HTML, but React escapes text. Use `html_entity_decode()`.
- Compiled code has no DOM, streams, typed arrays, `eval()` or `with`. Its regular expressions run with PCRE. Libraries for client components work as long as they do not need these while they render.
- PHP is slower than Node.js at this: 11,000 components take about 50 ms instead of 4 ms.
- Without JavaScript, repeated fields of a form need `[]` at the end of their name, as always in PHP.
- CSS modules are not supported.

## How it works

| File | Purpose |
| --- | --- |
| `create.js` | Creates a block, and a plugin for it. |
| `watch.js`, `reload.js` | Build again when a file changes, and show that in the browser. |
| `blocks.js` | Finds blocks and mistakes in them, and writes the types of their attributes. |
| `types/`, `tsconfig.json` | Types for everything that components can import. |
| `build.js` | Bundles an app for server components, for the HTML of client components, for the browser, and for the editor. |
| `primitives/` | `@wordpress/block-primitives`: `site.jsx` and `editor.jsx`, which also registers the blocks in the editor. `php.jsx` asks PHP for components. |
| `compiler.js`, `scope.js` | Compile JavaScript to PHP. |
| `actions.js` | Moves functions with `'use server'` out of components. |
| `runtime.js`, `island.js` | Continue in the browser, between two comments in the page. `build-runtime.js` builds them as `wp-react-server`. |
| `extract-runtime.js` | Copies the small inline scripts of React to PHP. Run it after React changes. |

`npm run test:react` runs the same components with React and with PHP, and compares the results. `npm run test:react-build` tests the build.
