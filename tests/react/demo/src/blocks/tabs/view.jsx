'use client';

import { useId, useState } from 'react';
import { __ } from '@wordpress/i18n';
import { RichText } from '@wordpress/block-primitives';
import { TabsContext } from './context';
import './style.css';

export default function Tabs( { blockProps, children, innerBlocks } ) {
	const id = useId();
	const [ active, setActive ] = useState( 0 );
	return (
		<div { ...blockProps }>
			<div role="tablist" className="react-demo-tabs__list">
				{ innerBlocks.map( ( { attributes, setAttributes }, index ) => (
					<button key={ index } type="button" role="tab" aria-label={ attributes.title ? undefined : __( 'Tab' ) } id={ `${ id }tab-${ index }` } aria-controls={ `${ id }panel-${ index }` } aria-selected={ index === active } onClick={ () => setActive( index ) }>
						<RichText tagName="span" value={ attributes.title } onChange={ ( title ) => setAttributes( { title } ) } allowedFormats={ [] } />
					</button>
				) ) }
			</div>
			{ children.map( ( child, index ) => (
				<TabsContext key={ index } value={ { id, index, isActive: index === active, next: () => setActive( ( index + 1 ) % children.length ) } }>
					{ child }
				</TabsContext>
			) ) }
		</div>
	);
}
