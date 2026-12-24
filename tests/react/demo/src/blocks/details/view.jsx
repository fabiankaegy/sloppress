'use client';

import { useState } from 'react';
import { __ } from '@wordpress/i18n';
import { RichText } from '@wordpress/block-primitives';

/** Replaces a block of WordPress, on the site and in the editor. What posts have saved stays the same. */
export default function Details( { attributes, blockProps, children } ) {
	const [ isOpen, setIsOpen ] = useState( attributes.showContent );
	return (
		<details { ...blockProps } open={ isOpen } onToggle={ ( event ) => setIsOpen( event.currentTarget.open ) }>
			<summary>
				<RichText attribute="summary" tagName="span" placeholder={ __( 'Summary' ) } /> <small>({ isOpen ? __( 'Close' ) : __( 'Open' ) })</small>
			</summary>
			{ children }
		</details>
	);
}
