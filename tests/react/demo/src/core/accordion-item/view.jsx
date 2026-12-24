'use client';

import { use, useId } from 'react';
import clsx from 'clsx';
import { __ } from '@wordpress/i18n';
import { RichText } from '@wordpress/block-primitives';
import { AccordionContext } from '../accordion/context';

export default function AccordionItem( { attributes, blockProps, innerProps, children } ) {
	const id = useId();
	const { isOpen, level, toggle } = use( AccordionContext );
	const Heading = `h${ level }`;
	return (
		<div { ...blockProps } className={ clsx( 'wp-block-accordion-item', isOpen && 'is-open', blockProps.className ) }>
			<Heading className="wp-block-accordion-heading">
				<button
					type="button"
					className="wp-block-accordion-heading__toggle"
					id={ `${ id }button` }
					aria-label={ attributes.title ? undefined : __( 'Details' ) }
					aria-expanded={ isOpen }
					aria-controls={ `${ id }panel` }
					onClick={ toggle }
				>
					<RichText attribute="title" tagName="span" className="wp-block-accordion-heading__toggle-title" placeholder={ __( 'Accordion title' ) } />
					<span className="wp-block-accordion-heading__toggle-icon" aria-hidden="true">
						+
					</span>
				</button>
			</Heading>
			<div { ...innerProps } role="region" id={ `${ id }panel` } aria-labelledby={ `${ id }button` } className={ clsx( 'wp-block-accordion-panel', innerProps.className ) } hidden={ ! isOpen }>
				{ children }
			</div>
		</div>
	);
}
