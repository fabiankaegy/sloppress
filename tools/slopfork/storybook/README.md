# Storybook for themes and plugins

Shows every component of a theme or plugin: as visitors see it, as people edit it, and what is different between the two.

```bash
cd src/wp-content/plugins/goats
npm run storybook
```

There is nothing to install or configure, and no WordPress has to run. `npm run create:react-block` adds this command to a new plugin. In a theme or plugin that you have already, add it to the `scripts` in `package.json`, with the path to this folder:

```json
"storybook": "node ../../../../tools/slopfork/storybook/cli.js"
```

It finds the components through the `build` script in the same file. A theme with synced patterns and no components needs no `build` script. Use `npm run storybook -- -p 6007` for another port.

## Stories that are there already

Each component has a story for its default, each option, each block style, too much content, and no content. They come from what the component says about itself:

| From | In Storybook |
| --- | --- |
| Attributes with an `enum`, or of the type `boolean` | A story for each choice, and a control |
| `RichText`, `Image` and the other primitives in the component | Examples of texts, images, links, dates and icons |
| `children`, `template` and `allowedBlocks` | Example blocks |
| `styles` and `supports` | Stories for the styles, and controls for colors and the width |
| Options, texts and slots of a synced pattern | Stories for each option, for the fewest and the most items, and controls |

A block with a `parent` has no stories of its own. It is in those of its parent.

## Site and editor

The first menu in the toolbar switches between the site, the editor, and both.

- **Site:** PHP renders a real page with the styles, fonts and layout of the theme. Then React starts in the browser.
- **Editor:** This is the post editor. What you write there is also in the controls and on the site.

The panel "Site and editor" says what looks different: the place and size of texts and images, where lines end, and how texts look. It names each cause once, and not what follows from it. Hints for missing content, such as "Upload", are no difference. If a component has its own, add the attribute `data-editor-hint` to that element.

The other menus change the style variation of the theme and the direction of the text. "Copy as block markup" copies a story with everything that you changed.

## Your own stories

Write them in a file next to the component, in the usual format of Storybook. That is `blocks/card/card.stories.tsx` for a block, and `patterns/hero.stories.tsx` for a pattern, which imports `./hero.php`.

```tsx
import { expect } from 'storybook/test';
import { Block, type Meta, type Story } from '@wordpress/storybook';
import Card from './view';

export default { component: Card, args: { title: 'Goats' } } satisfies Meta< typeof Card >;

export const Nested: Story< typeof Card > = {
	render: () => (
		<Block name="goats/card" title="Outside">
			<Block name="core/paragraph" content="Text" />
		</Block>
	),
	async play( { canvas } ) {
		await expect( canvas.getByText( 'Text' ) ).toBeVisible();
	},
};
```

- **The default export is also for the stories that are there already.** So better examples in its `args` are in all of them.
- **`args`** are the attributes of the block. What you leave out has the example.
- **`render`** can only have blocks, because WordPress renders them. `<Block>` is any block, with its attributes as props. In JavaScript, `<Card title="Outside">` works, too.
- **`play`** and the panel "Accessibility" look at the page of the site.

If a difference between the site and the editor is right, say why. It does not count then:

```tsx
parameters: { siteAndEditor: { intended: 'The editor shows an example of the pagination.' } }
```

Use an object for only some of them, with the names from the panel: `intended: { color: 'It is red, so that everybody sees it.' }`.

## Test all stories

```bash
npm run storybook:test
```

This opens every story in a browser, also those that nobody wrote. A story fails if

- PHP or the browser reports an error,
- its `play` function fails,
- it is not accessible,
- it looks different in the editor, and the story does not say why that is right.

The result has each cause once, with the stories that have it. To try only some stories, add a part of their title: `npm run storybook:test -- card`. With `-- --browser firefox` or `webkit`, it uses another browser.

In a project from before, the script is `node …/tools/slopfork/storybook/cli.js test`. The browser has to be installed once: `npx playwright install chromium`, in `gutenberg/storybook`.

**Pictures:** With `-- --pictures`, stories also have to look like the last time. The first time, this saves a picture of each one in `tests/pictures/`, and `--update` saves them again. Next to a picture that changed, there is one ending in `.different.png` that shows where. Pictures from another computer are always a bit different, because it draws letters in another way. So make them where you compare them, such as in CI.

**A component that cannot pass:** Add `tags: [ '!test' ]` to its default export, with a comment that says why.

**CI:** `github-workflow.yml` next to this file is for the repository of a theme or plugin. Copy it to `.github/workflows/stories.yml`, and change the first lines.

## List the components, also for agents

```bash
npm run storybook:list
npm run storybook:list -- card
```

The first one prints a line for each component. The second one prints everything about those with "card" in their title: what they are for, their props with all values, what their slots accept, and the block markup to insert. That is what an agent needs to use a component that exists, instead of writing another one. `--json` prints the same as data, with the markup of every story.

New plugins have an `AGENTS.md` that says so. While Storybook runs, `/manifests/components.json` has the same list in Storybook's own format, for tools that read that. On a site, the abilities `core/block-types-query` and `core/patterns-query` list what is there.

## How it works

Storybook is a dependency of `gutenberg/storybook`, so nothing here adds to the installation. It is another Storybook than the one of Gutenberg, which has the packages for the interface.

| File | Purpose |
| --- | --- |
| `cli.js` | The command |
| `project.js` | The theme or plugin: its build, its PHP, and what is in it |
| `stories.js`, `samples.js` | The stories that nobody wrote, and their content |
| `php.js`, `php/` | WordPress for one request at a time |
| `editor.js` | The post editor without its bars |
| `vite.js`, `config/` | What this adds to Storybook |
| `test.js` | The command that tests all stories |
| `list.js` | The list of components |
| `preview/` | The site and the editor in a story, and `compare.mjs` |

- **WordPress** consists of the files of core with a database of its own, which `php/fixtures.php` fills with six posts, three images and a page. This is in `~/.cache/wordpress-storybook`, and it is safe to delete it. Nothing is written to core or to the project.
- **PHP** is the one of this computer, in version 8.4 or later with SQLite. `PHP` can have another command, such as one with Docker.
- **WebAssembly:** With `WP_STORYBOOK_PHP=wasm`, the PHP of WordPress Playground runs the same files, about six times slower. Its packages are not a dependency yet, so `WP_PLAYGROUND_DIR` has to name a folder that has them.
- **Tests:** `npm run test:storybook`.
