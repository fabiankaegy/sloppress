'use client';

import { useEffect, useState } from 'react';
import { __ } from '@wordpress/i18n';

export function CopyButton() {
	const [ isCopied, setIsCopied ] = useState( false );
	useEffect( () => {
		const timeout = isCopied && setTimeout( () => setIsCopied( false ), 2000 );
		return () => clearTimeout( timeout );
	}, [ isCopied ] );
	return (
		<button
			type="button"
			onClick={ async ( event ) => {
				await navigator.clipboard.writeText( event.currentTarget.parentElement.querySelector( 'code' ).textContent );
				setIsCopied( true );
			} }
		>
			<span aria-live="polite">{ isCopied ? __( 'Copied' ) : __( 'Copy' ) }</span>
		</button>
	);
}
