import { describe, expect, it } from 'vitest';
import type { View } from '@wordpress/dataviews';
import { getViewSources } from '../pattern-source';

describe( 'getViewSources', () => {
	const getView = ( value?: string[] ): View => ( {
		type: 'grid',
		filters: [ { field: 'source', operator: 'isAny', value } ],
	} );

	it( 'returns the sources, or nothing without a filter', () => {
		expect( getViewSources( getView( [ 'user' ] ) ) ).toEqual( [ 'user' ] );
		expect( getViewSources( getView( [] ) ) ).toBeUndefined();
		expect( getViewSources( getView() ) ).toBeUndefined();
		expect( getViewSources( { type: 'grid' } ) ).toBeUndefined();
	} );
} );
