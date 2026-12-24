# React in WordPress, from zero

One React component is a block: people edit it in the editor, PHP renders it on the site, and the browser only gets JavaScript for the parts that need it. This page makes such a block, lets visitors do something with it, breaks it, and changes it from another plugin.

You need Node.js, in the version of `.nvmrc`. Step 2 starts a site, if you have none.

## 1. Create a block

Once, in the folder of the fork. It takes about two minutes:

```bash
npm ci && npm run build:dev
```

Then:

```bash
npm run create:react-block -- trail/walk
```

There is a new plugin in `src/wp-content/plugins/trail`. The component is `blocks/walk/view.tsx`, and the attributes are in the `block.json` next to it. The command also tells how much JavaScript visitors load for the block: none.

## 2. See it

If your site runs from `src/`, activate the plugin "Trail". Otherwise, start a site in WordPress Playground:

```bash
cp -Rc src "$TMPDIR/sloppress"
npx @wp-playground/cli@latest server --port=9500 --php=8.4 --login --mount-before-install="$TMPDIR/sloppress:/wordpress" --mount="$PWD/src/wp-content/plugins/trail:/wordpress/wp-content/plugins/trail"
```

It prints many lines about files that exist already, which is fine. When it says "Ready!", open http://127.0.0.1:9500/wp-admin/plugins.php. You are logged in. Activate "Trail", and add the block "Walk" to a new post. Write a title in it, publish the post, and view it.

## 3. Change it

In another terminal:

```bash
cd src/wp-content/plugins/trail
npm start
```

Now change something in `view.tsx`, for example:

```tsx
<section { ...blockProps }>
	<p>🥾 Walk of the week</p>
```

Save the file. The open editor and the page show it at once.

## 4. Let visitors do something

A visitor can cheer for the walk, and PHP counts. That needs three small files in `blocks/walk/`, because each runs in another place.

`cheers.tsx` runs in PHP, so it can call every function of WordPress:

```tsx
import { get_post_meta, get_the_ID } from 'wordpress';
import { cheer } from './actions';
import { CheerButton } from './cheer-button';

export function Cheers() {
	const post = get_the_ID();
	const cheers = Number( get_post_meta( post, 'cheers', true ) || 0 );
	return <CheerButton cheers={ cheers } action={ cheer.bind( null, post ) } />;
}
```

`cheer-button.tsx` has `'use client'`, so it also runs in the browser:

```tsx
'use client';

import { useTransition } from 'react';

export function CheerButton( { cheers, action }: { cheers: number; action: () => Promise< void > } ) {
	const [ isPending, startTransition ] = useTransition();
	return (
		<button type="button" disabled={ isPending } onClick={ () => startTransition( action ) }>
			👏 { cheers }
		</button>
	);
}
```

`actions.ts` has `'use server'`. The browser calls these functions, and they run in PHP. **Everyone can call them, with any arguments**, so check them:

```ts
'use server';

import { refresh } from '@wordpress/react-server';
import { get_post_meta, get_post_status, update_post_meta } from 'wordpress';

export async function cheer( post: number ) {
	if ( get_post_status( post ) !== 'publish' ) {
		throw new Error( 'There is no such post.' );
	}
	update_post_meta( post, 'cheers', Number( get_post_meta( post, 'cheers', true ) || 0 ) + 1 );
	refresh();
}
```

In `view.tsx`, add `import { Cheers } from './cheers';` and put `<Cheers />` after `{ children }`.

Reload the post and click the button. The number goes up without a new page, and it is still there after a reload. The terminal says how much JavaScript the block needs now. `view.tsx` and `cheers.tsx` are not a part of it.

## 5. Break it

**A mistake that the build can find:** Write `attribute="titel"` in `view.tsx`. The terminal and the browser say which attribute you probably meant. Nothing on the site changes until you fix it.

**A mistake that only happens on the site:** Put this at the start of `Cheers()`:

```tsx
throw new Error( 'The counter is broken.' );
```

The rest of the page still works. You see a note in the place of the block, with its name, the message, and a link to edit the post. Visitors see nothing there. To check that in Playground, log out twice, because it logs you in again the first time. Then remove the line.

## 6. Change it from another plugin

Blocks with components have the same filters as all others. Save this as `trail-badge.php` in the folder for plugins, and activate it. For the site from step 2, that is `$TMPDIR/sloppress/wp-content/plugins/`, because it runs from a copy:

```php
<?php
/* Plugin Name: Trail Badge */

add_filter( 'render_block_trail/walk', fn ( $html ) => $html . '<p class="badge">Checked by the trail club</p>' );
```

The button still works, because React continues with the changed HTML.

A component can also go around any block, for example the quotes of WordPress. In `src/wp-content/plugins/trail`, create `blocks/quote/block.json`:

```json
{ "name": "core/quote", "filter": "file:./view.tsx" }
```

And `blocks/quote/view.tsx`:

```tsx
export default function Quote( { children }: { children: React.ReactNode } ) {
	return (
		<figure>
			{ children }
			<figcaption>Heard on the trail</figcaption>
		</figure>
	);
}
```

Every quote on the site has the caption now, and still no JavaScript.

## What does not work

- **PHP:** Rendering needs PHP 8.4 or newer, with `dom`, `mbstring` and `zlib`. On other servers, your block only shows the blocks inside of it, and quotes look as before.
- **WordPress Playground:** Its PHP has no fibers, so async components run one after the other, and pages do not stream.
- **No `window` in PHP:** A component that needs the browser while it renders is not in the HTML. It appears when its JavaScript runs.
- **Not all of JavaScript:** There is no `eval()`, `with`, `Atomics`, `Temporal` or WebAssembly in PHP.
- **Speed:** PHP needs about 50 ms for 11,000 components, and Node.js 4 ms.

## Where to go from here

- [README.md](README.md): images, settings, and more that people can edit in place.
- [REFERENCE.md](REFERENCE.md): everything else, such as navigation, streams, `fetch()`, languages, and how it works.
