import clsx from 'clsx';
import { __ } from '@wordpress/i18n';
import { RichText } from '@wordpress/block-primitives';

export default function Details( { attributes, setAttributes, blockProps, children } ) {
	return (
		<details { ...blockProps } className={ clsx( 'wp-block-details', blockProps.className ) } name={ attributes.group || undefined } open={ attributes.open }>
			{ /* Only the editor has `setAttributes`. On the site, browsers have a text for details without a summary. */ }
			{ ( attributes.summary || setAttributes ) && (
				<summary>
					<RichText attribute="summary" tagName="span" placeholder={ __( 'Write summary' ) } />
				</summary>
			) }
			{ children }
		</details>
	);
}
