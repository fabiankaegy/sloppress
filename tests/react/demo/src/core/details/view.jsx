import clsx from 'clsx';
import { __ } from '@wordpress/i18n';
import { RichText } from '@wordpress/block-primitives';

export default function Details( { attributes, blockProps, children } ) {
	return (
		<details { ...blockProps } className={ clsx( 'wp-block-details', blockProps.className ) } name={ attributes.group || undefined } open={ attributes.open }>
			<summary>
				<RichText attribute="summary" tagName="span" placeholder={ __( 'Write summary' ) } />
			</summary>
			{ children }
		</details>
	);
}
