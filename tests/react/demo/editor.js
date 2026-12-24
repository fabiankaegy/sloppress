/** The blocks in the editor. This is not built, to keep the demo small. */
( ( { blocks, blockEditor, element: { createElement: h } } ) => {
	const { InnerBlocks, RichText, useBlockProps, useInnerBlocksProps } = blockEditor;
	const save = () => h( InnerBlocks.Content );

	blocks.registerBlockType( 'react-demo/tabs', {
		edit: () => h( 'div', useInnerBlocksProps( useBlockProps(), { template: [ [ 'react-demo/tab', { title: 'First' } ], [ 'react-demo/tab', { title: 'Second' } ] ] } ) ),
		save,
	} );
	blocks.registerBlockType( 'react-demo/tab', {
		edit: ( { attributes, setAttributes } ) =>
			h( 'div', useBlockProps(), h( RichText, { tagName: 'strong', value: attributes.title, allowedFormats: [], onChange: ( title ) => setAttributes( { title } ) } ), h( 'div', useInnerBlocksProps() ) ),
		save,
	} );
	blocks.registerBlockType( 'react-demo/next-tab', { edit: () => h( 'span', useBlockProps(), 'Next →' ), save: () => null } );
	blocks.registerBlockType( 'react-demo/archive', { edit: () => h( 'p', useBlockProps(), 'A list of posts with a search' ), save: () => null } );
	blocks.registerBlockType( 'react-demo/waveform', { edit: () => h( 'p', useBlockProps(), 'The waveform of a recording' ), save: () => null } );
	blocks.registerBlockType( 'react-demo/window', { edit: () => h( 'p', useBlockProps(), 'The width of the window' ), save: () => null } );
	blocks.registerBlockType( 'react-demo/broken', { edit: () => h( 'p', useBlockProps(), 'A component that fails' ), save: () => null } );
	blocks.registerBlockType( 'react-demo/likes', { edit: () => h( 'span', useBlockProps(), '♥ likes' ), save: () => null } );
} )( window.wp );
