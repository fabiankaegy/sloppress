'use client';

import { Children, useDeferredValue, useState } from 'react';
import { __ } from '@wordpress/i18n';

/** Gets entries that are rendered on the server, and chooses which ones to show. */
export function Filter( { titles, children } ) {
	const [ query, setQuery ] = useState( '' );
	const search = useDeferredValue( query ).trim().toLowerCase();
	const entries = Children.toArray( children ).filter( ( _, index ) => titles[ index ].toLowerCase().includes( search ) );
	return (
		<>
			<input className="filter" type="search" value={ query } onChange={ ( event ) => setQuery( event.target.value ) } placeholder={ __( 'Search the entries' ) } aria-label={ __( 'Search the entries' ) } />
			<div className="entries">{ entries }</div>
			{ entries.length === 0 && <p>{ __( 'No entry matches.' ) }</p> }
		</>
	);
}
