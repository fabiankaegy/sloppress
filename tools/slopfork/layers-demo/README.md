# Layers demo

A small journal, to try [cascade layers](../../../gutenberg/docs/how-to-guides/themes/cascade-layers.md). It is a normal block theme without a build, and works on any site. `layers-demo-before` next to it is a child theme that shows the same page without layers.

| | Before | With layers |
| --- | --- | --- |
| Files | One, on every page | One for each thing, and those of blocks only with their block |
| `!important` and doubled classes | 3 | 0 |
| Who wins | The longest selector, or the last file | The later layer |

## The folders

| Folder in `assets/css` | Layer |
| --- | --- |
| `settings`, `tools`, `generic`, `elements`, `objects` | `base` |
| `blocks/core/image.css` and others, by the name of the block | `blocks`, without any code |
| `components`, `templates` | `components` |
| `utilities` | `utilities` |

`frontend.css` has one line for each file, with its layer.

## Try it

Copy both folders to `wp-content/themes`, and activate "Layers demo". Its front page needs no content.

1. Choose another background for a card in the editor. It wins over `components/card.css`, which has only one class.
2. Change `--space-heading` in `settings/rhythm.css`. All headings move, but not the first one in a card.
3. Choose another color for quotes in Styles. It wins over the CSS of the theme, and a color at one quote wins over that.
4. Write `.wp-block-image img { border-radius: 0; }` into `blocks/core/image.css`. Nothing else is necessary.
