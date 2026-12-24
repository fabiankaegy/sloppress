/** Returns the props of the element around an icon. They are the same in the editor and on the site. */
export const iconProps = ( svg, size, { style, ...props } ) => ( {
	...( props[ 'aria-label' ] ? { role: 'img' } : { 'aria-hidden': true } ),
	...props,
	style: { display: 'inline-flex', ...style },
	// The first of two attributes with the same name counts.
	dangerouslySetInnerHTML: { __html: svg.replace( '<svg', `<svg width="${ size }" height="${ size }"` ) },
} );
