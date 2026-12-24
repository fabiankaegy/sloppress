'use client';

import { useState } from 'react';
import { __ } from '@wordpress/i18n';

export function Counter() {
	const [ count, setCount ] = useState( 0 );
	return (
		<button
			onClick={ async () => {
				const { step } = await import( './step' );
				setCount( count + step() );
			} }
		>
			{ __( 'Add' ) }
		</button>
	);
}
