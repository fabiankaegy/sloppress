import clsx from 'clsx';
import { Image } from '@wordpress/block-primitives';

export default function Cover( { attributes, blockProps, innerProps, children } ) {
	const { image, overlay, position } = attributes;
	// As in WordPress: without an image, the color is not transparent, so that people can read the text.
	const dim = image ? attributes.dim : 100;
	return (
		<div { ...blockProps } className={ clsx( 'wp-block-cover', position !== 'center center' && `has-custom-content-position is-position-${ position.replace( ' ', '-' ) }`, blockProps.className ) }>
			<Image attribute="image" focalPoint size="full" placeholder={ false } className="wp-block-cover__image-background" />
			<span aria-hidden="true" className="wp-block-cover__background has-background-dim" style={ { background: overlay, opacity: dim / 100 } } />
			<div { ...innerProps } className={ clsx( 'wp-block-cover__inner-container', innerProps.className ) }>
				{ children }
			</div>
		</div>
	);
}
