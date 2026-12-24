'use client';

import { useId, useState } from 'react';
import { __ } from '@wordpress/i18n';
import { Button } from '@wordpress/ui';
import styles from './summary.module.css';

/** Stays open while its post is in the list. */
export function Summary( { children } ) {
	const id = useId();
	const [ isOpen, setIsOpen ] = useState( false );
	return (
		<>
			<Button variant="minimal" size="small" aria-expanded={ isOpen } aria-controls={ id } onClick={ () => setIsOpen( ! isOpen ) }>
				{ isOpen ? __( 'Less' ) : __( 'More' ) }
			</Button>
			<p id={ id } className={ styles.text } hidden={ ! isOpen }>
				{ children }
			</p>
		</>
	);
}
