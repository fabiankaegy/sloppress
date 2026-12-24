import clsx from 'clsx';
import { __ } from '@wordpress/i18n';
import { Image as Media, Link, RichText } from '@wordpress/block-primitives';
import { Lightbox } from './lightbox';

/** The site only loads JavaScript if people can enlarge the image. */
export default function Image( { attributes, blockProps, innerProps } ) {
	const image = <Media attribute="image" resizable { ...innerProps } />;
	return (
		<figure { ...blockProps } className={ clsx( 'wp-block-image', blockProps.className ) }>
			{ attributes.enlarge ? (
				<Lightbox src={ attributes.image?.url } alt={ attributes.image?.alt }>
					{ image }
				</Lightbox>
			) : (
				<Link attribute="link" optional>
					{ image }
				</Link>
			) }
			<RichText attribute="caption" tagName="figcaption" className="wp-element-caption" placeholder={ __( 'Add caption' ) } />
		</figure>
	);
}
