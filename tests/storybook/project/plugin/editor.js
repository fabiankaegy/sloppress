( () => {
	const { createElement: h } = wp.element;
	const { RichText, useBlockProps } = wp.blockEditor;
	wp.blocks.registerBlockType( 'bay/rendered', {
		edit: ( { attributes } ) => h( 'div', useBlockProps(), h( wp.serverSideRender, { block: 'bay/rendered', attributes } ) ),
	} );
	wp.blocks.registerBlockType( 'bay/saved', {
		edit: ( { attributes, setAttributes } ) => h( 'div', useBlockProps(), h( RichText, { tagName: 'p', value: attributes.text, onChange: ( text ) => setAttributes( { text } ) } ) ),
		save: ( { attributes } ) => h( 'div', useBlockProps.save(), h( RichText.Content, { tagName: 'p', value: attributes.text } ) ),
	} );
} )();
