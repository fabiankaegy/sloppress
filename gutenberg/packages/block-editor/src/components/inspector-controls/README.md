# InspectorControls

<img src="https://raw.githubusercontent.com/WordPress/gutenberg/HEAD/docs/assets/inspector.png" with="281" height="527" alt="inspector">

Inspector Controls appear in the post settings sidebar when a block is being edited. The controls appear in both HTML and visual editing modes, and thus should contain settings that affect the entire block.

## Usage

```js
import { registerBlockType } from '@wordpress/blocks';
import {
	CheckboxControl,
	RadioControl,
	TextControl,
	ToggleControl,
	SelectControl,
	PanelBody,
} from '@wordpress/components';
import {
	RichText,
	InspectorControls,
	useBlockProps,
} from '@wordpress/block-editor';

registerBlockType( 'my-plugin/inspector-controls-example', {
	apiVersion: 3,

	title: 'Inspector controls example',

	icon: 'universal-access-alt',

	category: 'design',

	attributes: {
		content: {
			type: 'string',
			source: 'html',
			selector: 'p',
		},
		checkboxField: {
			type: 'boolean',
			default: true,
		},
		radioField: {
			type: 'string',
			default: 'yes',
		},
		textField: {
			type: 'string',
		},
		toggleField: {
			type: 'boolean',
		},
		selectField: {
			type: 'string',
		},
	},

	edit( { attributes, setAttributes } ) {
		const blockProps = useBlockProps();
		const {
			content,
			checkboxField,
			radioField,
			textField,
			toggleField,
			selectField,
		} = attributes;

		function onChangeContent( newContent ) {
			setAttributes( { content: newContent } );
		}

		function onChangeCheckboxField( newValue ) {
			setAttributes( { checkboxField: newValue } );
		}

		function onChangeRadioField( newValue ) {
			setAttributes( { radioField: newValue } );
		}

		function onChangeTextField( newValue ) {
			setAttributes( { textField: newValue } );
		}

		function onChangeToggleField( newValue ) {
			setAttributes( { toggleField: newValue } );
		}

		function onChangeSelectField( newValue ) {
			setAttributes( { selectField: newValue } );
		}

		return (
			<>
				<InspectorControls>
					<PanelBody title={ __( 'Settings' ) }>
						<CheckboxControl
							label="Tick Me"
							help="Additional help text"
							checked={ checkboxField }
							onChange={ onChangeCheckboxField }
						/>

						<RadioControl
							label="Radio Field"
							selected={ radioField }
							options={ [
								{ label: 'Yes', value: 'yes' },
								{ label: 'No', value: 'no' },
							] }
							onChange={ onChangeRadioField }
						/>

						<TextControl
							label="Text Field"
							help="Additional help text"
							value={ textField }
							onChange={ onChangeTextField }
						/>

						<ToggleControl
							label="Toggle Field"
							checked={ toggleField }
							onChange={ onChangeToggleField }
						/>

						<SelectControl
							label="Select Control"
							value={ selectField }
							options={ [
								{ value: 'a', label: 'Option A' },
								{ value: 'b', label: 'Option B' },
								{ value: 'c', label: 'Option C' },
							] }
							onChange={ onChangeSelectField }
						/>
					</PanelBody>
				</InspectorControls>

				<RichText
					{ ...blockProps }
					key="editable"
					tagName="p"
					onChange={ onChangeContent }
					value={ content }
				/>
			</>
		);
	},

	save( { attributes } ) {
		const {
			content,
			checkboxField,
			radioField,
			textField,
			toggleField,
			selectField,
		} = attributes;
		const blockProps = useBlockProps.save();

		return (
			<div { ...blockProps }>
				<RichText.Content value={ content } tagName="p" />

				<h2>Inspector Control Fields</h2>
				<ul>
					<li>Checkbox Field: { checkboxField }</li>
					<li>Radio Field: { radioField }</li>
					<li>Text Field: { textField }</li>
					<li>Toggle Field: { toggleField }</li>
					<li>Select Field: { selectField }</li>
				</ul>
			</div>
		);
	},
} );
```

## Adding controls to the panels of other blocks

`registerInspectorControl` adds a control to a panel that a block already has, next to the block's own controls. The control gets an entry in the panel's menu and takes part in _Reset all_. A panel without a menu, such as Advanced, always shows it. Unlike a filter on `editor.BlockEdit`, it does no work for blocks that are not selected.

```jsx
import { registerInspectorControl } from '@wordpress/block-editor';
import { ToggleControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

registerInspectorControl( 'my-plugin/sponsored', {
	blockTypes: [ 'core/button' ],
	panel: 'advanced',
	label: __( 'Sponsored' ),
	attributes: { isSponsored: { type: 'boolean', default: false } },
	edit: ( { attributes, setAttributes } ) => (
		<ToggleControl
			label={ __( 'Sponsored link' ) }
			checked={ attributes.isSponsored }
			onChange={ ( isSponsored ) => setAttributes( { isSponsored } ) }
		/>
	),
} );
```

- `blockTypes`: Names of the blocks to add the control to.
- `panel`: Name of the panel.
- `label`: Label in the panel's menu. It must be unique in the panel.
- `edit`: Component that renders the control. Receives `attributes`, `setAttributes` and `clientId`.
- `attributes`: Attributes that the control adds to the blocks, in the format of `block.json`.
- `hasValue`: Receives the attributes, and returns whether the control has a value. Only needed for a control that changes an attribute of the block itself.
- `reset`: Receives the attributes, and returns the ones to update to clear the value. Only needed together with `hasValue`.
- `isShownByDefault`: Whether to show the control when it has no value. Default `false`.
- `isVisible`: Receives the attributes, and returns whether the control applies to this block. Use it for controls that belong to one block variation.
- `order`: Position among the registered controls. A negative number puts the control before the block's own. Default `0`.

Blocks with a preview from the server, such as Archives, reject attributes that the server does not know. For those, add the attribute in PHP too, with the `register_block_type_args` filter.

`unregisterInspectorControl( name )` removes the control.

### Names of panels

The name of a panel is its English label in lowercase, with dashes for spaces: `settings`, `display`, `filters`, `media`. The name does not change with the language of the site.

The panels that block supports add have these names: `typography`, `color`, `background`, `layout`, `dimensions`, `border`, `transform` and `elements`. The Advanced panel is `advanced`. The generated panel of a block that is registered only in PHP is `settings`.

A control only appears where the block shows the panel. To add a panel, use `InspectorControls`.

### Letting plugins extend a panel of your block

A `ToolsPanel` with the label `__( 'Settings' )` is `settings`, without further code. Give any other `ToolsPanel` or `PanelBody` a `name`, and the Settings panel too if its label has the text domain of your plugin:

```jsx
<InspectorControls>
	<ToolsPanel
		name="schedule"
		label={ __( 'Schedule', 'my-plugin' ) }
		resetAll={ resetAll }
	>
		{ /* Controls of the block. */ }
	</ToolsPanel>
</InspectorControls>
```

## InspectorAdvancedControls

<img src="https://user-images.githubusercontent.com/150562/94028603-df90bf00-fdb3-11ea-9e6f-eb15c5631d85.png" width="280" alt="inspector-advanced-controls">

Inspector Advanced Controls appear under the _Advanced_ panel of a block's [InspectorControls](https://github.com/WordPress/gutenberg/blob/HEAD/packages/block-editor/src/components/inspector-controls/README.md) -- that is, they appear as a specific set of controls within a block's settings panels. As the name suggests, `InspectorAdvancedControls` is meant for controls that most users aren't meant to interact with most of the time, such as adding an HTML anchor or custom CSS classes to a block.

### Usage

```js
import { TextControl } from '@wordpress/components';
import {
	InspectorControls,
	InspectorAdvancedControls,
} from '@wordpress/block-editor';

function MyBlockEdit( { attributes, setAttributes } ) {
	return (
		<>
			<div>{ /* Block markup goes here */ }</div>
			<InspectorControls>
				{ /* Regular control goes here */ }
			</InspectorControls>
			<InspectorAdvancedControls>
				<TextControl
					label="HTML anchor"
					value={ attributes.anchor }
					onChange={ ( nextValue ) => {
						setAttributes( {
							anchor: nextValue,
						} );
					} }
				/>
			</InspectorAdvancedControls>
		</>
	);
}
```
