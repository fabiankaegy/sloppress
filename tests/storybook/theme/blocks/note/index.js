( () => {
	const { createElement: h } = wp.element;
	const { InnerBlocks, MediaPlaceholder, RichText, useBlockProps } = wp.blockEditor;
	const getProps = ( { size, isMoved } ) => ( { 'data-size': size, 'data-moved': isMoved } );
	const getEnd = ( { isNew } ) => isNew && h( 'button', { type: 'button' }, 'Clicked 0 times' );
	const showImage = ( { url, alt } ) => h( 'img', { src: url, alt } );

	wp.blocks.registerBlockType( 'storybook-test/note', {
		edit: ( { attributes, setAttributes } ) =>
			h(
				'section',
				useBlockProps( getProps( attributes ) ),
				h( RichText, { tagName: 'h2', placeholder: 'Title', value: attributes.title, onChange: ( title ) => setAttributes( { title } ) } ),
				attributes.image ? showImage( attributes.image ) : h( MediaPlaceholder, { allowedTypes: [ 'image' ], onSelect: ( { id, url, alt } ) => setAttributes( { image: { id, url, alt } } ) } ),
				h( InnerBlocks ),
				getEnd( attributes )
			),
		save: ( { attributes } ) =>
			h(
				'section',
				useBlockProps.save( getProps( attributes ) ),
				attributes.title && h( RichText.Content, { tagName: 'h2', value: attributes.title } ),
				attributes.image && showImage( attributes.image ),
				h( InnerBlocks.Content ),
				getEnd( attributes )
			),
	} );
} )();
