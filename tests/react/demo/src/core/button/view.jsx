import clsx from 'clsx';
import { __ } from '@wordpress/i18n';
import { Link, RichText } from '@wordpress/block-primitives';

export default function Button( { attributes, setAttributes, blockProps, innerProps } ) {
	// Only the editor has `setAttributes`. On the site, a button without a text would leave a gap between the others.
	if ( ! attributes.text && ! setAttributes ) {
		return null;
	}
	return (
		<div { ...blockProps } className={ clsx( 'wp-block-button', blockProps.className ) }>
			<Link attribute="link" { ...innerProps } className={ clsx( 'wp-block-button__link wp-element-button', innerProps.className ) }>
				<RichText attribute="text" tagName="span" placeholder={ __( 'Add text…' ) } />
			</Link>
		</div>
	);
}
