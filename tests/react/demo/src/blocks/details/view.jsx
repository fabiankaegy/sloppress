'use client';

import { useState } from 'react';
import { __ } from '@wordpress/i18n';

/** Replaces a block of WordPress. Posts and the editor stay as they are. */
export default function Details( { attributes, blockProps, children } ) {
	const [ isOpen, setIsOpen ] = useState( attributes.showContent );
	return (
		<details { ...blockProps } open={ isOpen } onToggle={ ( event ) => setIsOpen( event.currentTarget.open ) }>
			<summary>
				<span dangerouslySetInnerHTML={ { __html: attributes.summary } } /> <small>({ isOpen ? __( 'Close' ) : __( 'Open' ) })</small>
			</summary>
			{ children }
		</details>
	);
}
