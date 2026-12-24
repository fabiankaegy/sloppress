'use client';

import { useState } from 'react';
import clsx from 'clsx';
import { AccordionContext } from './context';

export default function Accordion( { attributes, blockProps, innerBlocks, children } ) {
	const { autoclose, level } = attributes;
	const [ open, setOpen ] = useState( () => innerBlocks.flatMap( ( item, index ) => ( item.attributes.openByDefault ? [ index ] : [] ) ) );
	const toggle = ( index ) => setOpen( open.includes( index ) ? open.filter( ( item ) => item !== index ) : [ ...( autoclose ? [] : open ), index ] );
	return (
		<div { ...blockProps } className={ clsx( 'wp-block-accordion', blockProps.className ) }>
			{ children.map( ( child, index ) => (
				<AccordionContext key={ child?.key ?? index } value={ { level, isOpen: open.includes( index ), toggle: () => toggle( index ) } }>
					{ child }
				</AccordionContext>
			) ) }
		</div>
	);
}
