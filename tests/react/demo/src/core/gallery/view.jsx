import clsx from 'clsx';
import { __ } from '@wordpress/i18n';
import { Image, Repeat, RichText } from '@wordpress/block-primitives';

export default function Gallery( { attributes, blockProps } ) {
	const { columns, crop } = attributes;
	return (
		<figure { ...blockProps } className={ clsx( `wp-block-gallery has-nested-images columns-${ columns }`, crop && 'is-cropped', blockProps.className ) }>
			<Repeat attribute="images" label={ __( 'Image' ) } orientation="horizontal">
				{ ( { image } ) => (
					<figure className="wp-block-image">
						<Image attribute="image" />
						{ image && <RichText attribute="caption" tagName="figcaption" className="wp-element-caption" placeholder={ __( 'Add caption' ) } /> }
					</figure>
				) }
			</Repeat>
			<RichText attribute="caption" tagName="figcaption" className="blocks-gallery-caption wp-element-caption" placeholder={ __( 'Write gallery caption…' ) } />
		</figure>
	);
}
