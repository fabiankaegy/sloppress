# Storybook for themes and plugins

Shows every block, pattern and template part of your project: as visitors see it, as people edit it, and what is different between the two. It works with themes and plugins that you have already. You write no stories, set up no WordPress, and need no database.

## Your first story

In the folder of your project, which can be one theme, one plugin, or a repository with several of them:

```bash
npm install --save-dev @sloppress/storybook
npm run build
npx wp-storybook
```

> The package is not on npm yet. Until then, create the file with `npm pack` in this folder, and install that: `npm install --save-dev ./sloppress-storybook-0.1.0.tgz`.

Open http://localhost:6006. The first start takes about half a minute, because it loads WordPress. If the computer has no PHP, it loads that too. On the left is a group for each theme and plugin, with everything in it.

Then add the commands to your `package.json`, so that everybody in the team has the same:

```json
{
	"scripts": {
		"storybook": "wp-storybook",
		"storybook:test": "wp-storybook test",
		"storybook:build": "wp-storybook build"
	},
	"storybook": {
		"start": "npm start"
	}
}
```

`storybook.start` is the command that builds your project while you work. Storybook then runs it for you, and shows its errors in the story. If you start it yourself, leave this out.

**Is something missing?** `npx wp-storybook list` prints what it finds, and why something does not work.

**No story loads?** The page says why. After an update of the package, Storybook starts again on its own.

## What has stories already

| In your project | Stories |
| --- | --- |
| Blocks with `render.php`, or with `edit` and `save` | The default, one for each `enum` value, `boolean`, block style and variation in `block.json`, too much content, and no content. Attributes are controls. |
| Patterns in `patterns/` | One |
| Synced patterns with options and slots | One for each option, for the fewest and the most items, with controls |
| Blocks with a `parent` or `ancestor` | The same as other blocks, shown inside of that one, and listed below it |
| Templates and template parts | One, with a menu, posts, and a page to show |
| Block styles for blocks of WordPress, from PHP or `theme.json` | One for each style |
| Style variations of the theme | A menu in the toolbar, for all stories |
| React components without a block, such as a shared button, in `.tsx` files | The default, and one for each choice and `boolean` in their TypeScript props, with the styles of the theme |

The examples come from the `example` in `block.json`. Without one, they are guessed from the names and types of the attributes: `imageId` gets an image, and `heading` a short text. An `example` is worth it, because the inserter of WordPress shows it too.

**These have none:**

- Patterns that a plugin registers without a file in `patterns/`.
- Variations that only exist in JavaScript.
- Blocks without a `block.json`.
- React components in `.js` and `.jsx` files, because nothing says what their props are, and those next to a `block.json`, because they are a part of that block. You can write stories for all of them.

## While you build

You can start with an empty file. Create `blocks/ferry/block.json`, and a story shows up that says what belongs in it. The same goes for a pattern. A restart is never necessary.

When something is wrong, the reason is in the place of the story: an error in PHP with its file, line and code, or the error of your build. It goes away when you have fixed it.

## What a team does with it

**Review by link.** This writes a Storybook that is only files:

```bash
npx wp-storybook build
```

Put the folder `storybook-static` on any web server with https, in any folder, such as the preview of a pull request. It needs no PHP. Everybody sees each story as WordPress renders it, and blocks with JavaScript work. The editor and the controls are not in it. `--variations` adds each style variation of the theme. Add the folder to `.gitignore`.

**Tests in CI.** `npx wp-storybook test` opens every story in a browser and fails when something is wrong, see "Test all stories". Copy [`github-workflow.yml`](github-workflow.yml) to `.github/workflows/stories.yml`. It tests each pull request, and has the Storybook for the review as a download. Other CI systems need the same five commands.

**Start in an old project.** Many stories will fail the first time, and the reasons are usually real. Add `tags: [ '!test' ]` to what you cannot fix now, and the tests are useful from the first day.

## Settings

All of them are optional, in `storybook` in the `package.json`:

| Setting | Purpose |
| --- | --- |
| `start` | The command that builds your project and watches it |
| `sources` | The folders of themes and plugins, if not all of them should have stories: `[ "themes/harbor" ]` |
| `needs` | Folders of others that have to be active, such as a parent theme or a plugin whose blocks a pattern uses |
| `theme` | The folder name of the theme to use, if there are several |
| `wordpress` | A version such as `"7.2"`, a folder, or a ZIP file or its URL |

Without `wordpress`, it uses the WordPress around your project if there is one, and otherwise loads WordPress 7.2. It never changes that WordPress or its database. What Git ignores is not a part of your project, so plugins from elsewhere have no stories.

**Tested with:** WordPress 7.2, and the WordPress of this repository. Others may work, but nobody has tried them.

**What it loads,** and only when it is missing:

| What | From | How it is checked |
| --- | --- | --- |
| WordPress 7.2 | wordpress.org | SHA-256, which is a part of this package |
| SQLite Database Integration 3.2.1, so that WordPress needs no database server | wordpress.org | SHA-256, which is a part of this package |
| PHP 8.4 as WebAssembly, `@php-wasm/node` 3.1.72 | npm | The checksums in `php-wasm-lock.json`, also for its dependencies |

Another version or ZIP file that you name in `wordpress` is only checked if its address ends in `#sha256=…`. All of this is in `~/.cache/wordpress-storybook`.

**Plugins that a theme needs:** Patterns with blocks of another plugin have an error until its folder is in `needs`. Plugins are activated in the example site, so they can create their options and tables there.

## Site and editor

The first menu in the toolbar switches between the site, the editor, and both.

- **Site:** PHP renders a real page with the styles, fonts and layout of the theme, and their scripts run.
- **Editor:** This is the post editor. What you write there is also in the controls and on the site.

The panel "Site and editor" says what looks different: the place and size of texts and images, where lines end, and how texts look. It names each cause once, and not what follows from it. Hints for missing content, such as "Upload", are no difference, and neither are the examples that the editor shows in every template, such as page numbers. If a component has its own, add the attribute `data-editor-hint` to that element.

The other menus change the style variation of the theme, the direction of the text, dark or light mode, and the language.

- **Dark mode** is `prefers-color-scheme` in the CSS and JavaScript of your project. "Your system" is what your computer has.
- **Languages** are those that your project has translations for, as `.mo` or `.l10n.php` files in `languages/`. The texts of WordPress itself stay in English, unless your WordPress has them in `wp-content/languages`.

"Copy as block markup" copies a story with everything that you changed.

**"Save as story"** keeps it as a story of its own. Change something in the editor or in the controls, and give it a name. The story goes into a file next to the component, or into the one that is there, with only what you changed.

## Your own stories

Write them in a file next to the component, in the usual format of Storybook. That is `blocks/card/card.stories.tsx` for a block, and `patterns/hero.stories.tsx` for a pattern, which imports `./hero.php`. For a block, import its `block.json` as the `component`.

```tsx
import { expect } from 'storybook/test';
import { Block, type Meta, type Story } from '@sloppress/storybook';
import card from './block.json';

export default { component: card, args: { title: 'Goats' } } satisfies Meta;

export const Nested: Story = {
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

- **React components without a block:** When you write stories for one, it has only these. Without them, Storybook makes up a value for each required prop: the first choice, or the name of the prop as a text. An optional `children` gets a text too, if its type allows one. For some, nobody can, such as a function that returns an element. The same goes for a type that is wrapped in another one, such as `Extended< Props, 'div' >`, because reading that needs a type checker. The story then says so, and `wp-storybook test` skips it. What a component imports has to be installed, also packages such as `@wordpress/element` that your build leaves out.
- **The default export is also for the stories that are there already.** So better examples in its `args` are in all of them.
- **`args`** are the attributes of the block. What you leave out has the example.
- **`render`** can only have blocks, because WordPress renders them. `<Block>` is any block, with its attributes as props.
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

The browser has to be installed once: `npx playwright install chromium`.

**Pictures:** With `-- --pictures`, stories also have to look like the last time. The first time, this saves a picture of each one in `tests/pictures/`, and `--update` saves them again. Next to a picture that changed, there is one ending in `.different.png` that shows where. Pictures from another computer are always a bit different, because it draws letters in another way. So make them where you compare them, such as in CI.

**A component that cannot pass:** Add `tags: [ '!test' ]` to its default export, with a comment that says why.

## List the components, also for agents

```bash
npm run storybook:list
npm run storybook:list -- card
```

The first one prints a line for each component. The second one prints everything about those with "card" in their title: what they are for, their props with all values, what their slots accept, and the block markup to insert. That is what an agent needs to use a component that exists, instead of writing another one. `--json` prints the same as data, with the markup of every story.

New plugins have an `AGENTS.md` that says so. While Storybook runs, `/manifests/components.json` has the same list in Storybook's own format, for tools that read that. On a site, the abilities `core/block-types-query` and `core/patterns-query` list what is there.

## In the repository of WordPress

There is nothing to install here. The command is `node tools/slopfork/storybook/cli.js`, in the folder of a theme or plugin. It uses the WordPress in `src/`.

## How it works

| File | Purpose |
| --- | --- |
| `cli.js` | The command |
| `sources.js`, `wordpress.js` | Find the themes and plugins of a project, and WordPress |
| `project.js`, `watch-build.js` | What is in the project, its builds, and its errors |
| `stories.js`, `samples.js`, `components.js` | The stories that nobody wrote, and their content |
| `php.js`, `php-wasm.js`, `php/` | WordPress for one request at a time |
| `editor.js` | The post editor without its bars |
| `vite.js`, `config/` | What this adds to Storybook |
| `test.js`, `list.js`, `static.js` | The other commands |
| `save.js` | Writes a new story into a file |
| `preview/` | The site and the editor in a story, and `compare.mjs` |

- **WordPress** consists of the files of core with a database of its own, which `php/fixtures.php` fills with six posts, three images and a page. This is in `~/.cache/wordpress-storybook`, and it is safe to delete it. Nothing is written to core or to the project.
- **PHP** is the one of this computer, if it can run WordPress and has SQLite. `PHP` can have another command, such as one with Docker. Otherwise, the PHP of WordPress Playground runs the same files. It finds the same, but takes about five times as long. `WP_STORYBOOK_PHP=wasm` uses it always.
- **Dependencies:** In this repository, they are the ones of `gutenberg/storybook`, so that there is only one version. That is another Storybook, with the packages for the interface.
- **Tests:** `npm run test:storybook`.
