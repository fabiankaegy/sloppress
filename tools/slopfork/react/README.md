# React on the server

Renders React 19 components in PHP 8.4, without Node.js on the server. Server components run in PHP and can use every PHP function. Client components get HTML from PHP, and React continues with it in the browser.

`tests/react/demo/` is a plugin that uses everything here.

## Build an app

The default export of the entry is a server component:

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

Build the directory with all blocks at once, and register it:

```bash
npm run build:react-app -- src/blocks --out build/blocks --name my-plugin/blocks
```

```php
add_action( 'init', function () {
	wp_register_react_app( __DIR__ . '/build/blocks' );
	register_block_type( __DIR__ . '/src/blocks/tabs' );
} );
```

To replace what a block of someone else looks like on the site, a `block.json` with its `name` and `component` is enough. Posts and the editor stay as they are, and without PHP 8.4 the block renders as before.

| Prop | Content |
| --- | --- |
| `attributes` | All attributes, also those that are only in the HTML of the post. Rich text is HTML, for `dangerouslySetInnerHTML`. |
| `blockProps` | The attributes for the outermost element, such as `className` and `style`. They include what the supports of the block and `render_block` filters add. |
| `children` | One item for each inner block, no matter whether React or PHP renders it. |
| `innerBlocks` | The `name` of each item in `children`, and its `attributes` if it has a component. |
| `context` | The block context that `usesContext` asks for. |

- The component is a server component, unless its file has `'use client'`. Both get HTML from PHP. The browser only loads JavaScript for client components that are on the page.
- Nested blocks are one React tree, even if there are blocks from PHP in between. So they can share a React context if they are in the same app.
- The page has no additional elements around blocks, so the styles of themes work.
- Props of client components are in the page, where everyone can read them. This includes all attributes of the block.
- `viewScript` and `viewScriptModule` of the block do not load, because the component replaces them.
- When a component removes a block from the page and adds it again, scripts from PHP blocks in it do not run again. Use `hidden` instead.

`<Blocks post={ id } />` from `@wordpress/react-server` renders the content of a post in a server component, also as a part of the tree.

## Use it anywhere else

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
| `build.js` | Bundles an app three times, for server components, for the HTML of client components, and for the browser. |
| `compiler.js`, `scope.js` | Compile JavaScript to PHP. |
| `actions.js` | Moves functions with `'use server'` out of components. |
| `runtime.js`, `island.js` | Continue in the browser, between two comments in the page. `build-runtime.js` builds them as `wp-react-server`. |
| `extract-runtime.js` | Copies the small inline scripts of React to PHP. Run it after React changes. |

`npm run test:react` runs the same components with React and with PHP, and compares the results.
