# Cascade layers

A theme can put its CSS into cascade layers, together with all CSS of WordPress. What you write then wins because of its layer. You need no `!important`, no doubled class names, and no special order of your files.

```php
add_action(
	'after_setup_theme',
	static function () {
		add_theme_support( 'css-layers' );
	}
);
```

Without this line, nothing changes for a theme.

## The four layers

A later layer wins over an earlier one, whatever the selectors are.

| Layer        | WordPress has here                                                                          | Your theme has here           |
| ------------ | ------------------------------------------------------------------------------------------- | ----------------------------- |
| `base`       | The variables of `theme.json`                                                               | Reset, elements, objects      |
| `blocks`     | The CSS of blocks and plugins, and the styles for the page and for elements in `theme.json` | Your CSS for blocks           |
| `components` | The styles for blocks in `theme.json` and in the Styles screen, and block styles            | Your components and templates |
| `utilities`  | What someone chose at a block, such as a color, and the margins that belong to a layout     | Your utilities                |

In each of these, WordPress writes into the sublayer `wp`, such as `blocks.wp`. CSS that is directly in `blocks` is always stronger than that. So `.wp-block-quote { … }` in `blocks` is enough to change a quote, and a color that someone chooses at the quote is still stronger.

## Load your CSS

One file can have several layers:

```php
add_action(
	'enqueue_block_assets',
	static function () {
		wp_enqueue_style( 'my-theme', get_theme_file_uri( 'frontend.css' ), array(), '1.0' );
	}
);
```

```css
@layer base {
	a {
		text-underline-offset: 0.2em;
	}
}

@layer components {
	.card {
		padding: 1.5rem;
	}
}
```

The hook `enqueue_block_assets` is for the site and for the editor.

A file can also be in one layer as a whole. The last argument then has the name of the layer, and a media query if you need one:

```php
wp_enqueue_style( 'my-reset', $src, array(), '1.0', array( 'layer' => 'base' ) );
```

This argument works without the support for `css-layers` too. A layer in such a file is inside of the layer of the file.

## A file for each block

A file with the name of a block is in the layer `blocks`, and only loads when the block is on the page. There is nothing to register:

```
styles/blocks/core/image.css
styles/blocks/my-plugin/card.css
```

If your build writes them to another folder, name it:

```php
add_theme_support( 'css-layers', array( 'block_styles' => 'dist/css/blocks' ) );
```

A file such as `image-rtl.css` replaces `image.css` in languages that are written from right to left. A child theme can replace a file of its parent.

## The space between blocks

`blockGap` in `theme.json` is the same for all blocks. Give a block another one in its file:

```css
.wp-block-heading {
	margin-block-start: 3.5rem;
}
```

The first block of a group still has no space above it, and blocks in a row or a grid have none either, because the margins of a layout are in `utilities`.

## Move an existing theme

1. Add the theme support, and put your old file into the layer in which WordPress has the CSS of blocks. The selectors decide there, as before:

    ```php
    wp_enqueue_style( 'my-theme', $src, array(), '1.0', array( 'layer' => 'blocks.wp' ) );
    ```

2. Move the reset into `base`, components into `components`, and utilities into `utilities`.
3. Move the CSS of one block after the other into its own file. You can remove `!important` and the classes that were only there to win.
4. Remove the old file when it is empty.

Keep this order. After each step, the site looks the same as before. If you move the buttons before a component that changes its buttons, the component loses.

**Do not leave the old file without a layer.** CSS without a layer is stronger than all layers, so its `a { color: red }` would win over the colors of the menu, and over the color that someone chose at a button. With `WP_DEBUG`, WordPress tells you about such a file. If you want one without a layer, give it an empty name: `array( 'layer' => '' )`.

## Good to know

- **`!important` turns the order around.** An important rule in `base` is stronger than one in `utilities`, and also stronger than one without a layer. A few rules in the CSS of blocks have it. Write yours in `base` if you have to win over one of them.
- **What people can change in Styles** belongs into `theme.json`. The font of all headings there is in `blocks`, so a font in your `styles/blocks/core/heading.css` wins over it.
- **Additional CSS** has no layer, so it is always the last word.
- **CSS of plugins** is in `blocks.wp`, unless the plugin names another layer.
- **A layer of your own** at the top level needs a place in the order. `add_filter( 'style_layers', … )` gets the list of names. You do not need this for a layer inside of one, such as `components.card`.
- A stylesheet with an attribute that an import can not have, such as `integrity`, stays a normal link. Write `@layer` into such a file.
