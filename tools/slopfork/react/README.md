# Blocks with one React component

One React component is the block on the site and what people edit in the editor. PHP renders it, without Node.js on the server, and the site only loads JavaScript for the parts that need it.

To try everything once, from the first command to a filter of another plugin, follow [FROM-ZERO.md](FROM-ZERO.md).

## Make a block

You need Node.js, and a site that runs this fork. Run this in the folder of the fork, after `npm ci && npm run build:dev`:

```bash
npm run create:react-block -- goats/card
```

This creates the plugin `goats` in `src/wp-content/plugins/`, with the block `card`. For another folder, add `--dir ~/goats`. Activate the plugin, and add the block "Card" to a post.

Then let the build watch your files:

```bash
cd src/wp-content/plugins/goats
npm start
```

Change `blocks/card/view.tsx` and save. The open editor shows the new version right away, and what you wrote in it stays. Pages of the site load again by themselves. If there is a mistake, the browser and the terminal tell you which one.

## In your own project

For a theme or plugin outside of this repository, the same tools are a package:

```bash
npm install --save-dev @sloppress/react @sloppress/storybook
npx wp-react create goats/card
```

> The packages are not on npm yet. Until then, run `npm pack` in this folder and in `../storybook`, and install these files.

`wp-react build` builds `blocks/` of the current folder into `build/`, and `--watch` does it after each change. The site needs the WordPress of this repository, because only that can render the components. Storybook needs it, too: name a ZIP file of it, or its URL, as `wordpress` in `storybook` in the `package.json`.

What a component imports from `@wordpress/…` has to be installed, apart from `components`, `i18n`, `icons` and `ui`, which are a part of the package.

## See it in Storybook

```bash
npm run storybook
```

This shows all blocks of the plugin, on the site and in the editor, without a WordPress of your own. Nobody has to write stories: each option has one already. More is in the [README of Storybook](../storybook/README.md).

## Try it on a site

No site yet? This starts one with your plugin at http://127.0.0.1:9500:

```bash
cp -Rc src "$TMPDIR/sloppress"
npx @wp-playground/cli@latest server --port=9500 --php=8.4 --login --mount-before-install="$TMPDIR/sloppress:/wordpress" --mount="$PWD/src/wp-content/plugins/goats:/wordpress/wp-content/plugins/goats"
```

It says that it cannot unzip files that exist already, which is fine.

## What is in it

| File | Purpose |
| --- | --- |
| `blocks/card/block.json` | The name, the attributes and what the block supports |
| `blocks/card/view.tsx` | The component |
| `blocks/card/style.css` | Styles for the site and the editor |
| `goats.php` | One line that registers everything in `build/` |

```tsx
export default function Card( { attributes, blockProps, children }: BlockProps< 'goats/card' > ) {
	return (
		<section { ...blockProps }>
			<RichText attribute="title" tagName={ `h${ attributes.level }` } placeholder={ __( 'Title', 'goats' ) } />
			{ children }
		</section>
	);
}
```

- `blockProps` has the classes and styles of the block. They go on the outermost element.
- `RichText` is text that people edit in place. On the site, it is only the heading.
- `children` are the blocks that people add inside. Leave it out if there should be none.
- `attributes` has the types from the `block.json`.

## Add an image

Add an attribute to the `block.json`:

```json
"photo": { "type": "object" }
```

Then use it in the component:

```tsx
<Image attribute="photo" />
```

That is all: people can upload an image or choose one, replace it, and describe it. There is also `Link`, `Icon`, `DateTime`, `Video`, `Audio`, `Repeat` for lists, and `Query` for posts, with `Pagination` for its pages.

## Add a setting

What people cannot edit in place gets a control. With a `label`, that is one in the sidebar. `control` chooses another one of WordPress, here the color panel:

```json
"isNew": { "type": "boolean", "label": "Show that it is new" },
"accent": { "type": "string", "label": "Accent", "control": "color" }
```

```tsx
{ attributes.isNew && <strong style={ { color: attributes.accent } }>New</strong> }
```

The open editor asks you to load the page again after a change to the `block.json`.

## Make it interactive

The site loads no JavaScript for the block so far, and the build says so. If a part needs some, such as a button with state, put it into its own file that starts with `'use client'`:

```tsx
'use client';

import { useState } from 'react';

export function Like() {
	const [ count, setCount ] = useState( 0 );
	return <button onClick={ () => setCount( count + 1 ) }>♥ { count }</button>;
}
```

`import { Like } from './like'` in `view.tsx`, and use `<Like />`. Now the site loads React and this file, but not the rest of the block.

## Use PHP

Components without `'use client'` run in PHP, so they can call every function of WordPress. For a block that people edit, do that in another file:

```tsx
import { get_bloginfo } from 'wordpress';

export const SiteName = () => <strong>{ get_bloginfo( 'name' ) }</strong>;
```

## Another block

```bash
npm run create:react-block -- goats/quote
```

Before you publish the plugin, run `npm run build` in its folder and include `build/`.

Everything else is in [REFERENCE.md](REFERENCE.md).
