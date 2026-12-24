'use client';

import { useState } from 'react';
import { createPortal } from 'react-dom';
import { Snackbar } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { unlike } from './actions';
import './style.css';

/** The page loads this, and what it needs, when the server returns it. */
export function Thanks( { post } ) {
	const [ isOpen, setIsOpen ] = useState( true );
	return (
		isOpen &&
		createPortal(
			<div className="react-demo-thanks">
				<Snackbar actions={ [ { label: __( 'Undo' ), onClick: () => unlike( post ) } ] } onRemove={ () => setIsOpen( false ) }>
					{ __( 'Thank you! The author sees this.' ) }
				</Snackbar>
			</div>,
			document.body
		)
	);
}
