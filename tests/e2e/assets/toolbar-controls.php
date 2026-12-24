<?php
/**
 * Plugin Name: Toolbar controls
 * Description: Adds controls to the toolbar of paragraphs with the class "with-plugin-tools", in all the ways that plugins do it.
 */

add_action(
	'enqueue_block_editor_assets',
	static function () {
		// Other tests run at the same time, and more than one can use this plugin.
		if (
			! str_contains( get_post()->post_content ?? '', 'with-plugin-tools' ) ||
			wp_script_is( 'toolbar-controls', 'registered' )
		) {
			return;
		}
		wp_register_script(
			'toolbar-controls',
			false,
			array( 'wp-block-editor', 'wp-components', 'wp-compose', 'wp-editor', 'wp-element', 'wp-hooks', 'wp-plugins' ),
			'1.0',
			true
		);
		wp_enqueue_script( 'toolbar-controls' );
		wp_add_inline_script(
			'toolbar-controls',
			<<<'JS'
( ( { blockEditor, components, compose, editor, element, hooks, plugins } ) => {
	const { createElement: el, Fragment, useState } = element;
	const { BlockControls } = blockEditor;
	const {
		Button, Dropdown, MenuGroup, MenuItem, Modal, Popover, TextControl,
		ToolbarButton, ToolbarDropdownMenu, ToolbarGroup, ToolbarItem,
	} = components;

	// Keeps its state inside of the toolbar, and opens a popover at its button.
	function Notes() {
		const [ anchor, setAnchor ] = useState( null );
		const [ isOpen, setIsOpen ] = useState( false );
		return el( Fragment, null,
			el( ToolbarButton, {
				ref: setAnchor,
				icon: 'edit-page',
				label: 'Editorial notes',
				onClick: () => setIsOpen( ! isOpen ),
			} ),
			isOpen && el( Popover, { anchor, onClose: () => setIsOpen( false ) },
				el( 'div', { style: { width: 240, padding: 16 } },
					el( TextControl, { label: 'Note', value: '', onChange() {} } ),
					el( ToolbarButton, { label: 'Save note', icon: 'saved' } )
				)
			)
		);
	}

	const withControls = compose.createHigherOrderComponent( ( BlockEdit ) => ( props ) => {
		const { attributes, setAttributes, isSelected } = props;
		if ( ! attributes.className?.includes( 'with-plugin-tools' ) || ! isSelected ) {
			return el( BlockEdit, props );
		}
		const { tone = 'Neutral' } = attributes.metadata ?? {};
		const setTone = ( value ) =>
			setAttributes( { metadata: { ...attributes.metadata, tone: value } } );
		return el( Fragment, null,
			el( BlockEdit, props ),
			// The newer toolbar can keep one in view.
			el( BlockControls, { group: 'other', isPrimary: true },
				el( ToolbarButton, { icon: 'translation', label: 'Translate', onClick: () => setTone( 'Translated' ) } )
			),
			el( BlockControls, null,
				el( ToolbarGroup, null, el( Notes ) ),
				el( ToolbarDropdownMenu, {
					icon: 'megaphone',
					label: 'Tone',
					controls: [ 'Neutral', 'Friendly', 'Formal' ].map( ( title ) => ( {
						title,
						isActive: tone === title,
						onClick: () => setTone( title ),
					} ) ),
				} ),
				el( ToolbarDropdownMenu, { icon: 'admin-site', label: 'Audience' }, ( { onClose } ) =>
					el( MenuGroup, { label: 'Region' },
						el( MenuItem, { info: 'Everyone in Europe', onClick: () => { setTone( 'Europe' ); onClose(); } }, 'Europe' ),
						el( MenuItem, { onClick: () => { setTone( 'Asia' ); onClose(); } }, 'Asia' )
					)
				),
				el( ToolbarDropdownMenu, { icon: 'clock', label: 'Schedule' }, () =>
					el( TextControl, { label: 'Show from', value: '', onChange() {} } )
				)
			),
			// Not one of the toolbar components.
			el( BlockControls, { group: 'other' },
				el( ToolbarGroup, null,
					el( ToolbarItem, null, ( itemProps ) =>
						el( Button, { ...itemProps, onClick: () => setTone( 'Score' ), 'aria-label': 'Readability score' },
							el( 'span', { style: { background: '#c6e1c6', borderRadius: 8, padding: '0 8px' } }, '72' )
						)
					),
					attributes.className.includes( 'with-many-tools' ) && [ 'Grammar', 'Tone of voice' ].map( ( label ) =>
						el( ToolbarItem, { key: label }, ( itemProps ) =>
							el( Button, { ...itemProps, onClick: () => setTone( label ) }, label )
						)
					)
				)
			)
		);
	} );
	hooks.addFilter( 'editor.BlockEdit', 'toolbar-controls', withControls );

	function MenuEntry() {
		const [ isOpen, setIsOpen ] = useState( false );
		return el( Fragment, null,
			el( editor.PluginBlockSettingsMenuItem, {
				icon: 'share',
				label: 'Share this block',
				onClick: () => setIsOpen( true ),
			} ),
			isOpen && el( Modal, { title: 'Share', onRequestClose: () => setIsOpen( false ) }, 'Link copied.' )
		);
	}
	plugins.registerPlugin( 'toolbar-controls', { render: MenuEntry } );
} )( window.wp );
JS
		);
	}
);
