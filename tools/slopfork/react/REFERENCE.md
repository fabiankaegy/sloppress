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

import { useState } from 'react';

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
| `blockProps` | The attributes for the outermost element, such as `className` and `style`. They include what the supports of the block add. |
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
- When a component removes a block from the page and adds it again, PHP blocks in it that use the Interactivity API start again. Other scripts do not. Use `hidden` to keep a block as it is.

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
- **The image of the post:** "Use featured image" makes an `Image` show the featured image of the post around the block, for example of each post in a query. It has the alternative text of the media library then. It does not work for images in lists.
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
- **Agents** can create and change these blocks with the abilities of WordPress, such as `core/content-blocks-update`. They get the attributes from `core/block-types-query`, also how an `Image` shows the featured image, so a `label` or `description`, an `enum`, and `items` for lists tell them what to write. An `enum`, `minimum` and `maximum` are checked, and `allowedFormats={ [ 'core/bold' ] }` too if the list is written in the component. The build finds out which attribute is a text, an image or a link, but only for primitives with an `attribute` in the file of the component.
- **When attributes change:** What a post has for an attribute that is gone, or a value that does not fit anymore, such as one that is not in `enum`, stays saved with the block. If the attribute comes back, so does its content. The sidebar shows the texts in it, so that people can copy or delete them. The component in the editor does not get these values.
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

## Change blocks of others

All filters for blocks work, no matter whether PHP or React renders the block. React continues with the changed HTML in the browser, and state and event handlers still work.

| To change | Use |
| --- | --- |
| Attributes, before the block renders | `render_block_data` |
| Context | `render_block_context` |
| HTML | `render_block` and `render_block_{name}` |
| What is around a block, with a component | `filter` in a `block.json` |
| The whole block | `component` in a `block.json` |

### Filters in PHP

A filter gets the complete HTML of server components:

```php
add_filter( 'render_block_my-plugin/posts', function ( $html ) {
	$tags = new WP_HTML_Tag_Processor( $html );
	while ( $tags->next_tag( 'H2' ) ) {
		$tags->add_class( 'has-large-font-size' );
	}
	return $tags->get_updated_html() . '<p>More next week.</p>';
} );
```

Client components run again in the browser, so a filter cannot change what they render themselves. It sees them as elements with the attributes and children that they get, and can change both:

```html
<wp-react-block data-wp-react="…" class="tabs" id="faq"><p>Text</p></wp-react-block>
```

The attributes are `className`, `id`, `style`, `role`, `data-*` and `aria-*`, from the props or from `blockProps`. A component has to pass them on to an element, or changes have no effect. Client components without attributes are between two comments, so that `next_tag()` finds the first element in them.

Filters for the whole content, such as `the_content`, are too late: they get the HTML of client components, and React does not know what they change.

### Filters in React

A component can go around any block. Name the block, and the component as its `filter`:

```json
{
	"name": "core/code",
	"filter": "file:./copy-code.jsx"
}
```

```jsx
import { CopyButton } from './copy-button'; // Has 'use client'.

export default function CopyCode( { attributes, children, context, name } ) {
	return (
		<div className="copy-code">
			{ children }
			<CopyButton />
		</div>
	);
}
```

Build and register it like components for blocks. There is no need to call `register_block_type()`.

- It is a server component, unless its file has `'use client'`. The block is in `children`.
- It comes after all filters in PHP. If several plugins add one to the same block, the first one is on the inside.
- It is in the same tree as the components in the block and around it.
- It does not render if the block shows nothing.
- A client component only gets the `attributes` and `context` of blocks that have a component, because others do not expect that these are public. Use a server component, and pass on what the browser needs.
- It changes the site, but not the editor.

## Go to another page

The router of the Interactivity API also updates React components, so a page can change without loading as a new document. The enhanced pagination of the Query block works with components inside of it, around it, or both. Components that are on both pages keep their state.

A client component can go to another page itself:

```jsx
'use client';

import { useNavigation } from '@wordpress/react-server';

export function Next( { href, children } ) {
	const { navigate, isPending } = useNavigation();
	return (
		<div aria-busy={ isPending }>
			{ children }
			<a href={ href } onClick={ ( event ) => { event.preventDefault(); navigate( href ); } }>Older posts</a>
		</div>
	);
}
```

The server renders the whole block again for the new address, for example with `get_query_var()`, and React applies what is different. `tests/react/demo/src/blocks/archive/` is a list with a search and pages.

| Name | Purpose |
| --- | --- |
| `navigate( url, options )` | Opens a page of this site. The options are those of `actions.navigate()` in `@wordpress/interactivity-router`, such as `replace: true`. |
| `prefetch( url )` | Loads a page before someone opens it. |
| `isPending` | Whether a page that this component opened is not ready yet. |
| `url` | The address of the page, without its hash. |

- These parts of a page change: router regions, and the outermost block around a component with `useNavigation()` or around a router region. Everything else stays.
- Give items in a list a `key`, such as the ID of the post. Then they keep their state when they move.
- A block with a component supports this unless its `block.json` has `"interactivity": { "clientNavigation": false }` in `supports`. A PHP block that calls `wp_render_react_app()` has to set it to `true`.
- To and from documents of `wp_stream_react_app()`, the browser loads the page as usual.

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

Import CSS files in any component to add them to the stylesheet of the app. Its handle is `react-my-plugin-posts`. The classes of a CSS module only apply to the components that import it:

```jsx
import styles from './card.module.css';

const Card = ( { children } ) => <section className={ styles.card }>{ children }</section>;
```

Components of `@wordpress/ui`, `@wordpress/components` and other packages bring their styles with them. They are in the page before the first paint, and only in pages that use the app. Packages whose styles WordPress does not have, such as `@wordpress/dataviews`, add them to the stylesheet of the app.

### What a page loads

Each file with `'use client'` that a server component imports is a part of its own, in PHP and in the browser. A page only loads the parts that are on it, with the scripts, styles and translations that these need, so a build can have many components. `import()` splits a part further: PHP and the browser load that code when it runs.

When a server function returns a component that is not on the page yet, what it needs comes with it. The CSS files of an app are always one stylesheet, and an app that renders the whole document loads all parts, because most of it is not rendered when the browser starts.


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
- Arguments and results can have files, blobs, buffers, typed arrays and streams, and so can the props of client components. An upload is a `File`: `await file.arrayBuffer()` has its bytes, and a function of PHP gets a buffer as a string. The limits of PHP for uploads also count for typed arrays from the browser.
- The browser never sees the message of an error. It is in the error log.
- A client component can also import a server function. It updates the app that the user just used, also from a portal such as a modal.

A result can arrive in parts, for example a text that an AI service writes. Return a `ReadableStream` or an async generator, and the browser gets each part as soon as it is there:

```jsx
'use server';

import { get_post_field } from 'wordpress';

export async function summarize( post ) {
	const response = await fetch( 'https://ai.example.org', { method: 'POST', body: get_post_field( 'post_content', post ) } );
	return response.body.pipeThrough( new TextDecoderStream() );
}
```

```jsx
for await ( const part of await summarize( post ) ) {
	setText( ( text ) => text + part );
}
```

The other way around, the browser sends a stream when it is complete.

## Requests and other web APIs

Components and server functions have the same APIs as in the browser and in Node.js:

- `fetch()`, `Request`, `Response`, `Headers`, `FormData`, `URL` and `URLSearchParams`
- all streams, with `CompressionStream` and `TextDecoderStream`
- `Blob`, `File`, `TextEncoder`, and `TextDecoder` for all encodings
- `AbortController`, `EventTarget`, `MessageChannel` and `structuredClone()`
- `crypto.randomUUID()`, `crypto.getRandomValues()`, `crypto.subtle.digest()`, `performance`, timers and `console`, which writes to the error log
- `renderToString()` and `renderToStaticMarkup()` from `react-dom/server`

`fetch()` belongs to the HTTP API of WordPress:

- The filters `pre_http_request`, `http_request_args` and `http_response`, the action `http_api_debug`, `WP_HTTP_BLOCK_EXTERNAL` and the proxy settings work as in `wp_remote_get()`. When something uses `http_response` or `http_api_debug`, such as a plugin for debugging, a response is complete before the component gets it.
- All requests of an app run at the same time. Without the extension `curl`, they run one after the other.
- A relative URL such as `/wp-json/wp/v2/posts` belongs to the site. The request has no cookies, so it comes from nobody who is logged in. Use a function of PHP instead, which is also faster.
- A request fails after 30 seconds without new data. Change that with `http_request_timeout`, or use `AbortSignal.timeout()`.
- If the URL comes from a user, a server could reach something that is not public. Check it with `wp_http_validate_url()`, or return `true` from `http_request_reject_unsafe_urls`.

What a server component passes to a client component is in the page, where everyone can read it. The same goes for the props of an app.

## Before React is ready

People can use the page as soon as they see it. What they do with a component before its code is there is not lost:

- **At once:** what the browser does itself. Links open, `<details>` opens, fields change, and forms with a server function are sent.
- **As soon as React is there:** `onClick`, `onChange`, `onInput`, `onToggle` and `onSubmit` run, in the same order. `onClick` and `onSubmit` run once for each time, and the others once for each field, with its last value. Other events, such as `onKeyDown`, do not run for what happened before.

`event.preventDefault()` has no effect on a link or checkbox then, because it is too late.

## When something fails

- **On the server:** If a component of a block throws, only that block is missing, and there is a warning in the log. If a `filter` throws, the block shows without it. People who can edit the page see a note there, and administrators also the message. A client component can still work in the browser, for example because it needs `window`. React renders it there then, but it is not in the HTML. `wp_render_react_app()` and `wp_stream_react_app()` throw the error, so that your code can decide.
- **In the browser:** If a component throws or does not load, the last HTML stays on the page until the server sends something new. Links and forms with a server function still work. Other buttons and fields are disabled, so that nobody tries to use them, and people who can edit the page see a note. This stops the block and what is in it. The blocks around it and next to it continue. In an app that is not a block, it stops the whole app. Use an error boundary to show something else, or to stop less.
- **Navigation:** If a component of the next page does not load, the browser opens that page as a new document.

## Write components in PHP

```php
use function WordPress\React\{await, fetch, h, suspense};

$weather = function ( array $props ) {
	$response = await( fetch( "https://example.org/{$props['city']}" ) ); // Other components continue meanwhile.
	return h( 'p', array( 'className' => 'weather' ), $response['status'] );
};
echo WordPress\React\App::render( suspense( 'Loading…', h( $weather, array( 'city' => 'Berlin' ) ) ) )['html'];
```

## Languages

`Intl`, `toLocaleString()` and similar functions work on the server, for all languages that PHP knows. If the code does not say which language it wants, it gets the one of the page, in PHP and in the browser. For that, the build adds the language to these calls in files for the browser, because JavaScript would take the one of the visitor. Otherwise a German page could say "20 von 5,015", and React would render it again, because the HTML of the server is different.

The time zone on the server is the one of the site, but a browser takes the one of the visitor. So a client component has to get it from a server component:

```jsx
export default function Event( { date } ) {
	const { timeZone } = new Intl.DateTimeFormat().resolvedOptions();
	return <Countdown date={ date } timeZone={ timeZone } />;
}
```

`dateI18n()` and the other functions of `@wordpress/date` use the language and time zone of the site in both places, so a client component can call them directly.

Texts of `@wordpress/i18n` come from the translations of PHP. If those do not have a text, it comes from the files for scripts, also those of `wp_set_script_translations()`.

The data comes from the ICU library of PHP. Browsers have their own version of it, so some texts can still be different, mostly in rare languages or when the ICU of the server is old. Put `suppressHydrationWarning` on the element if that happens.

## Limits

- PHP needs the extensions `dom`, `mbstring` and `zlib`, `curl` for `fetch()` with several requests at the same time, and `intl` for `Intl`. Without `intl`, such as in WordPress Playground, dates, numbers and prices are always in English, and everything else in `Intl` fails with an error. With `gmp`, calculating with a `BigInt` that has hundreds of digits is faster.
- The server components of a block are complete before the next block renders. Requests of different blocks run one after the other, and those in one block at the same time.
- WordPress returns titles and excerpts as HTML, but React escapes text. Use `html_entity_decode()`.
- Compiled code has no DOM. If a library for client components needs it while it renders, the component is not in the HTML, and only works in the browser.
- `crypto.subtle` only has `digest()`, and there are no `WebSocket`, `Worker` or `WebAssembly`. A `CompressionStream` cannot use Brotli.
- A block is complete before the page continues, so a stream in its props is too. Streams arrive in parts in documents of `wp_stream_react_app()` and in results of server functions.
- Code cannot become code while it runs, so there is no `eval()` or `new Function()`. `with`, sloppy mode, `Atomics`, `SharedArrayBuffer`, `ShadowRealm` and `Temporal` are also missing.
- All numbers are floats, as always in JavaScript. A whole number above 2^53, such as an ID from another service, loses its last digits, also when PHP passes it to a component. Pass it as text.
- PHP is slower than Node.js at this: 11,000 components take about 50 ms instead of 4 ms.
- Without JavaScript, repeated fields of a form need `[]` at the end of their name, as always in PHP.

## How it works

| File | Purpose |
| --- | --- |
| `create.js` | Creates a block, and a plugin for it. |
| `watch.js`, `reload.js` | Build again when a file changes, and show that in the browser. |
| `blocks.js` | Finds blocks and mistakes in them, and writes the types of their attributes. |
| `types/`, `tsconfig.json` | Types for everything that components can import. |
| `build.js` | Bundles an app for server components, for the HTML of client components, for the browser, and for the editor. |
| `server-versions/` | Faster versions of buttons, checkboxes, menus and tooltips for the HTML, where nothing reacts to a click. |
| `primitives/` | `@wordpress/block-primitives`: `site.jsx` and `editor.jsx`, which also registers the blocks in the editor. `php.jsx` asks PHP for components. |
| `compiler.js`, `scope.js` | Compile JavaScript to PHP, one class for each file. |
| `lazy.js` | Finds what compiled code only creates when something reads it. |
| `actions.js` | Moves functions with `'use server'` out of components. |
| `runtime.js`, `island.js`, `boundary.js` | Continue in the browser, between two comments in the page. `build-runtime.js` builds them as `wp-react-server`. |
| `events.js` | Keeps what people do before that. PHP puts it into the page together with the first component. |
| `web/`, `build-web.js` | The streams, which are JavaScript that `build-web.js` compiles to `stream-classes.php`. Run it after a change there or in the compiler. |
| `dom.js` | What these share: finding what React rendered, and turning off what failed. |
| `runtime-modules.js` | Loads client components, with the scripts and styles that they need. |
| `interactivity.js` | Runs the directives of the Interactivity API on elements that React renders. |
| `extract-runtime.js` | Copies the small inline scripts of React to PHP. Run it after React changes. |

`npm run test:react` runs the same components with React and with PHP, and compares the results. `npm run test:react-build` tests the build. `npm run test:test262` runs the official tests of JavaScript, from a clone of [test262](https://github.com/tc39/test262), and lists what is missing. `npm run test:wpt` does the same with the [tests of the web platform](https://github.com/web-platform-tests/wpt). They look for the clones in `test262` and `wpt`, or where the variables `TEST262` and `WPT` say.

Every built-in class, such as `Map` or `URL`, is a PHP class in `src/wp-includes/react/src/JS/` that extends `Builtin` and lists its methods. `Realm` creates the constructors and prototypes when code uses them.
