'use client';

import { useState } from 'react';
import { Snackbar } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import './style.css';

/** The page loads this, and what it needs, when the server returns it. */
export function Thanks() {
	const [ isOpen, setIsOpen ] = useState( true );
	return (
		isOpen && (
			<div className="react-demo-thanks">
				<Snackbar onRemove={ () => setIsOpen( false ) }>{ __( 'Thank you! The author sees this.' ) }</Snackbar>
			</div>
		)
	);
}
