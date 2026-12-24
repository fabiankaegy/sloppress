'use client';

import { useId, useState } from 'react';
import { TabsContext } from './context';
import './style.css';

export default function Tabs( { blockProps, children, innerBlocks } ) {
	const id = useId();
	const [ active, setActive ] = useState( 0 );
	return (
		<div { ...blockProps }>
			<div role="tablist" className="react-demo-tabs__list">
				{ innerBlocks.map( ( { attributes }, index ) => (
					<button key={ index } type="button" role="tab" id={ `${ id }tab-${ index }` } aria-controls={ `${ id }panel-${ index }` } aria-selected={ index === active } onClick={ () => setActive( index ) }>
						{ attributes.title }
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
