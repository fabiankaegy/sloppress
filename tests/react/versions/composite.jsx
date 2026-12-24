import { Composite } from '@wordpress/components';
import { useId } from 'react';

const Id = () => <i id={ useId() } />;
const show = ( props ) => (
	<div { ...props }>
		{ Object.keys( props )
			// The server does not need the others.
			.filter( ( name ) => name !== 'ref' && props[ name ] !== undefined && typeof props[ name ] !== 'function' )
			.sort()
			.join( ' ' ) }
		<Id />
	</div>
);

/** What `DataViews` does for each card. */
export const cells = () => (
	<Composite role="grid" virtualFocus>
		{ [ 1, 2, 3 ].map( ( item ) => (
			<Composite.Item
				key={ item }
				rowId={ item < 3 ? 'first' : 'second' }
				render={ ( props ) => show( { ...props, id: `item-${ item }`, role: 'gridcell' } ) }
			/>
		) ) }
		<Composite.Item render={ show } />
		<Id />
	</Composite>
);

/** Everything else has the original. */
export const others = () => (
	<>
		<Composite activeId="b" orientation="horizontal">
			<Composite.Item>Button</Composite.Item>
			<Composite.Item id="b" render={ show } />
			<Composite.Item disabled accessibleWhenDisabled render={ show } />
			<Composite.Item render={ <a href="/" /> }>
				<Id />
			</Composite.Item>
			<Composite.Row>
				<Composite.Item render={ show } />
			</Composite.Row>
			<Composite.Item className="own" aria-setsize={ 4 } render={ show } />
		</Composite>
		<Composite defaultActiveId="missing" focusLoop>
			<Composite.Item render={ show } />
		</Composite>
	</>
);
