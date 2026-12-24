import { forwardRef, useId } from 'react';
import { CompositeItem as Original } from './item.mjs';

/* The original prepares the movement of the focus between the items. In a list of `DataViews`, each item only needs its ID. */

export const CompositeItem = forwardRef( function CompositeItem( props, ref ) {
	const { render, rowId, store, ...otherProps } = props;
	// Without `rowId`, it can be in a row that has more attributes for it.
	if ( typeof render !== 'function' || ! rowId || Object.keys( otherProps ).length ) {
		return <Original { ...props } ref={ ref } />;
	}
	return render( { id: useId(), ref } );
} );
