( () => {
	const { createElement: h } = wp.element;
	const { InnerBlocks, RichText, useBlockProps, useInnerBlocksProps } = wp.blockEditor;
	wp.blocks.registerBlockType( 'bay/rendered', {
		edit: ( { attributes } ) => h( 'div', useBlockProps(), h( wp.serverSideRender, { block: 'bay/rendered', attributes } ) ),
	} );
	wp.blocks.registerBlockType( 'bay/saved', {
		edit: ( { attributes, setAttributes } ) => h( 'div', useBlockProps(), h( RichText, { tagName: 'p', value: attributes.text, onChange: ( text ) => setAttributes( { text } ) } ) ),
		save: ( { attributes } ) => h( 'div', useBlockProps.save(), h( RichText.Content, { tagName: 'p', value: attributes.text } ) ),
	} );
	wp.blocks.registerBlockType( 'bay/route', {
		edit: () => h( 'section', useInnerBlocksProps( useBlockProps() ) ),
		save: () => h( 'section', useBlockProps.save(), h( InnerBlocks.Content ) ),
	} );
	wp.blocks.registerBlockType( 'bay/stop', {
		edit: ( { attributes, setAttributes } ) => h( 'div', useBlockProps(), h( RichText, { tagName: 'strong', value: attributes.title, onChange: ( title ) => setAttributes( { title } ) } ) ),
		save: ( { attributes } ) => h( 'div', useBlockProps.save(), h( RichText.Content, { tagName: 'strong', value: attributes.title } ) ),
	} );
} )();
