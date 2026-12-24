# Extending the editor

These are the places where a plugin can add something to the editor, without searching the page for its elements. Each has a small, complete example.

| To do this                                                           | Use                                                |
| -------------------------------------------------------------------- | -------------------------------------------------- |
| [Add a control to a block's panel](#add-a-control-to-a-blocks-panel) | `registerInspectorControl()`                       |
| [Add a step before publishing](#add-a-step-before-publishing)        | `register_post_status()` and `PluginPublishAction` |
| [Show the state of a post](#show-the-state-of-a-post)                | `PluginDocumentBadge`                              |
| [Add a switch to the header](#add-a-switch-to-the-header)            | `PluginHeaderToggle`                               |
| [Mark a block or its text](#mark-a-block-or-its-text)                | `PluginCanvasMark`                                 |
| [Check the content](#check-the-content)                              | `registerContentCheck()`                           |
| [Stop changes during a review](#stop-changes-during-a-review)        | `PluginContentLock`                                |
| [Open and describe revisions](#open-and-describe-revisions)          | `openRevisions()` and `PluginRevisionInfo`         |
| [Add a button to a field](#add-a-button-to-a-field)                  | `actions` of a field                               |
| [Keep data about an image](#keep-data-about-an-image)                | `wp_generate_attachment_metadata`                  |

## Before you start

The JavaScript examples go into `src/index.js`. Build them with [`wp-scripts build`](/packages/scripts/README.md), and load the result in the main file of the plugin. PHP examples go below this code:

```php
<?php
/**
 * Plugin Name: My Plugin
 */

add_action( 'enqueue_block_editor_assets', function () {
	$asset = require __DIR__ . '/build/index.asset.php';
	wp_enqueue_script( 'my-plugin', plugins_url( 'build/index.js', __FILE__ ), $asset['dependencies'], $asset['version'], true );
} );
```

Everything here changes what people see, not what they may do. Check on the server who may publish or change a post.

## Add a control to a block's panel

The control appears next to the block's own controls, and `attributes` adds its attribute to the block. In a panel with an options menu, the menu can show and reset the control.

```jsx
import { registerInspectorControl } from '@wordpress/block-editor';
import { ToggleControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

registerInspectorControl( 'my-plugin/sponsored', {
	blockTypes: [ 'core/button' ],
	panel: 'advanced',
	label: __( 'Sponsored', 'my-plugin' ),
	attributes: { isSponsored: { type: 'boolean', default: false } },
	edit: ( { attributes, setAttributes } ) => (
		<ToggleControl
			label={ __( 'Sponsored link', 'my-plugin' ) }
			checked={ attributes.isSponsored }
			onChange={ ( isSponsored ) => setAttributes( { isSponsored } ) }
		/>
	),
} );
```

The attribute does not change the saved HTML. Use it when WordPress renders the block:

```php
add_filter( 'render_block_core/button', function ( $content, $block ) {
	$tags = new WP_HTML_Tag_Processor( $content );
	if ( ! empty( $block['attrs']['isSponsored'] ) && $tags->next_tag( 'a' ) ) {
		$tags->set_attribute( 'rel', trim( $tags->get_attribute( 'rel' ) . ' sponsored' ) );
	}
	return $tags->get_updated_html();
}, 10, 2 );
```

The name of a panel is its English label in lowercase, for example `settings`, `filters`, `color` or `advanced`. See [`InspectorControls`](/packages/block-editor/src/components/inspector-controls/README.md) for all options, and for how to name the panels of your own blocks.

## Add a step before publishing

A post status with `post_types` appears in the status control of these post types, in Quick Edit, and in the posts list.

```php
add_action( 'init', function () {
	register_post_status( 'needs-review', array(
		'label'       => __( 'Needs review', 'my-plugin' ),
		'description' => __( 'Waiting for an editor.', 'my-plugin' ),
		'protected'   => true,
		'post_types'  => array( 'post' ),
	) );
} );
```

`PluginPublishAction` adds a button next to Publish. With `replacesPublishButton`, it takes the place of Publish. The header shows one button, and the options menu has those of other plugins.

```jsx
import { useDispatch } from '@wordpress/data';
import { PluginPublishAction, store as editorStore } from '@wordpress/editor';
import { __ } from '@wordpress/i18n';
import { registerPlugin } from '@wordpress/plugins';

registerPlugin( 'my-plugin', {
	render: function SubmitForReview() {
		const { editPost, savePost } = useDispatch( editorStore );
		const submit = () => {
			editPost( { status: 'needs-review' } );
			savePost();
		};
		return (
			<PluginPublishAction onClick={ submit }>
				{ __( 'Submit for review', 'my-plugin' ) }
			</PluginPublishAction>
		);
	},
} );
```

## Show the state of a post

The badge is next to the title in the settings sidebar, and in the bar at the top of the editor when it fits. Its `intent` decides the color. Use a post status, and not a badge, for the steps before publishing.

```jsx
import { useSelect } from '@wordpress/data';
import { PluginDocumentBadge, store as editorStore } from '@wordpress/editor';
import { __ } from '@wordpress/i18n';
import { registerPlugin } from '@wordpress/plugins';

registerPlugin( 'my-plugin', {
	render: function MissingImage() {
		const image = useSelect( ( select ) =>
			select( editorStore ).getEditedPostAttribute( 'featured_media' )
		);
		return (
			! image && (
				<PluginDocumentBadge intent="medium">
					{ __( 'No featured image', 'my-plugin' ) }
				</PluginDocumentBadge>
			)
		);
	},
} );
```

## Add a switch to the header

The options menu lists every switch. The header shows the first three on wide screens, so choose a label that also makes sense without the icon.

```jsx
import { PluginDocumentBadge, PluginHeaderToggle } from '@wordpress/editor';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { registerPlugin } from '@wordpress/plugins';

const goal = __( '500 words', 'my-plugin' );

registerPlugin( 'my-plugin', {
	render: function WordGoal() {
		const [ isOn, setIsOn ] = useState( false );
		return (
			<>
				<PluginHeaderToggle
					icon="flag"
					label={ __( 'Word goal', 'my-plugin' ) }
					isPressed={ isOn }
					onChange={ setIsOn }
				/>
				{ isOn && <PluginDocumentBadge>{ goal }</PluginDocumentBadge> }
			</>
		);
	},
} );
```

## Mark a block or its text

A pin appears next to the block and stays there when the block moves. With `text`, the mark also highlights that text, and disappears when the text is gone. Without `text`, it marks the whole block, and without `clientId` the title. Its children open in a popover.

```jsx
import { store as blockEditorStore } from '@wordpress/block-editor';
import { useSelect } from '@wordpress/data';
import { PluginCanvasMark } from '@wordpress/editor';
import { __ } from '@wordpress/i18n';
import { registerPlugin } from '@wordpress/plugins';

registerPlugin( 'my-plugin', {
	render: function WeakWords() {
		const blocks = useSelect( ( select ) =>
			select( blockEditorStore ).getBlocks()
		);
		return blocks.map( ( { clientId } ) => (
			<PluginCanvasMark
				key={ clientId }
				clientId={ clientId }
				text="very"
				label={ __( 'Weak word', 'my-plugin' ) }
			/>
		) );
	},
} );
```

## Check the content

A check says what is wrong with a block, and offers a way to fix it. WordPress draws the mark next to the block, hides it while someone works on that block, and lists everything again in the panel before publishing. A check never stops anyone from publishing.

```jsx
import { registerContentCheck } from '@wordpress/editor';
import { __ } from '@wordpress/i18n';

registerContentCheck( 'my-plugin/shouting', {
	blockTypes: [ 'core/heading' ],
	check: ( { attributes: { content } } ) =>
		String( content ).endsWith( '!' ) && {
			message: __( 'This heading shouts.', 'my-plugin' ),
			actions: [
				{
					label: __( 'Say it calmly', 'my-plugin' ),
					callback: () => ( {
						content: String( content ).replace( /!+$/, '.' ),
					} ),
				},
			],
		},
} );
```

The callback returns the attributes to change. For anything else, it gets the block and `{ select, dispatch }`, and returns nothing.

`check` also gets the `select` function. It runs again for a block when that block changes, or when something changes that it read with `select`. It can return several problems. With `text`, the mark highlights a part of the block. For a fix that needs a value, `edit` adds a control, like in the first example. The checks of WordPress are `core/image-file`, `core/image-alt`, `core/button-link` and `core/unpublished-link`, and `unregisterContentCheck()` removes one.

## Stop changes during a review

While it is rendered, the lock covers the title, the blocks, the settings, and Undo. People can still read, select blocks, and reply to notes. The editor shows your sentence above the canvas. Say why people cannot edit, and who can unlock the post.

```jsx
import { useSelect } from '@wordpress/data';
import { PluginContentLock, store as editorStore } from '@wordpress/editor';
import { __ } from '@wordpress/i18n';
import { registerPlugin } from '@wordpress/plugins';

registerPlugin( 'my-plugin', {
	render: function LockPendingPosts() {
		const status = useSelect( ( select ) =>
			select( editorStore ).getCurrentPostAttribute( 'status' )
		);
		return (
			status === 'pending' && (
				<PluginContentLock>
					{ __(
						'This post is in review. To edit it, change its status in the posts list.',
						'my-plugin'
					) }
				</PluginContentLock>
			)
		);
	},
} );
```

## Open and describe revisions

`openRevisions()` shows the latest revision, or the one with the ID that you pass. `PluginRevisionInfo` adds content to the sidebar while somebody looks at a revision. The selector `getCurrentRevisionId()` tells which one.

```jsx
import { Button } from '@wordpress/components';
import { dispatch } from '@wordpress/data';
import {
	PluginPostStatusInfo,
	PluginRevisionInfo,
	store as editorStore,
} from '@wordpress/editor';
import { __ } from '@wordpress/i18n';
import { registerPlugin } from '@wordpress/plugins';

const open = () => dispatch( editorStore ).openRevisions();

registerPlugin( 'my-plugin', {
	render: () => (
		<>
			<PluginPostStatusInfo>
				<Button variant="link" onClick={ open }>
					{ __( 'See what changed', 'my-plugin' ) }
				</Button>
			</PluginPostStatusInfo>
			<PluginRevisionInfo>
				{ __( 'Check the facts again.', 'my-plugin' ) }
			</PluginRevisionInfo>
		</>
	),
} );
```

## Add a button to a field

Fields of the editor, such as the title, the slug, and the excerpt, take `actions`. The callback returns the new value, or a promise for it. The button shows that it is busy, and an error appears below the field.

Actions are in a script module without a build step, here `fields.js` next to the main file of the plugin:

```js
// fields.js
export default {
	title: {
		actions: [
			{
				id: 'my-plugin/sentence-case',
				label: 'Use sentence case',
				callback: ( { item } ) =>
					item.title.charAt( 0 ).toUpperCase() +
					item.title.slice( 1 ).toLowerCase(),
			},
		],
	},
};
```

```php
add_action( 'init', function () {
	wp_register_script_module( 'my-plugin', plugins_url( 'fields.js', __FILE__ ) );
} );

add_action( 'wp_entity_fields_api_init', function () {
	wp_update_entity_fields( 'my-plugin', 'postType', 'post', array( array( 'id' => 'title' ) ), 'my-plugin' );
} );
```

## Keep data about an image

The filter runs each time the files of an image change: after an upload, after somebody edits or restores the image, and when WordPress creates missing sizes. `get_pixel_color()` reads a color with either image library.

```php
add_filter( 'wp_generate_attachment_metadata', function ( $metadata, $attachment_id ) {
	$editor = wp_get_image_editor( get_attached_file( $attachment_id ) );
	if ( ! is_wp_error( $editor ) && ! is_wp_error( $editor->resize( 1, 1, true ) ) ) {
		$metadata['average_color'] = $editor->get_pixel_color( 0, 0 );
	}
	return $metadata;
}, 10, 2 );
```
