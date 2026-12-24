'use client';

import { useId, useState } from 'react';
import { __ } from '@wordpress/i18n';

/** Stays open while its post is in the list. */
export function Summary( { children } ) {
	const id = useId();
	const [ isOpen, setIsOpen ] = useState( false );
	return (
		<>
			<button type="button" aria-expanded={ isOpen } aria-controls={ id } onClick={ () => setIsOpen( ! isOpen ) }>
				{ isOpen ? __( 'Less' ) : __( 'More' ) }
			</button>
			<p id={ id } hidden={ ! isOpen }>
				{ children }
			</p>
		</>
	);
}
