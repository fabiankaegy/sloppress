'use client';

import { use } from 'react';
import { TabsContext } from '../tabs/context';

export default function Tab( { blockProps, children } ) {
	const { id, index, isActive } = use( TabsContext );
	return (
		<div { ...blockProps } role="tabpanel" id={ `${ id }panel-${ index }` } aria-labelledby={ `${ id }tab-${ index }` } hidden={ ! isActive }>
			{ children }
		</div>
	);
}
