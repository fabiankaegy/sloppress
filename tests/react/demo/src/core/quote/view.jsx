import clsx from 'clsx';
import { __ } from '@wordpress/i18n';
import { RichText } from '@wordpress/block-primitives';

export default function Quote( { blockProps, children } ) {
	return (
		<blockquote { ...blockProps } className={ clsx( 'wp-block-quote', blockProps.className ) }>
			{ children }
			<RichText attribute="citation" tagName="cite" placeholder={ __( 'Add citation' ) } />
		</blockquote>
	);
}
