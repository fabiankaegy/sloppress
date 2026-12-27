import { describe, expect, it, vi } from 'vitest';
import { divideViews } from '../saved-view';
import type { ViewListEntry } from '../types';

vi.mock( '@wordpress/routes-admin-app', () => ( {} ) );

const core = [ { slug: 'all', title: 'All' } ] as ViewListEntry[];
const saved = ( count: number ) =>
	Array.from( { length: count }, ( _, index ) => ( {
		slug: `saved-${ index }`,
		title: `View ${ index }`,
		saved: { id: index },
	} ) ) as ViewListEntry[];

describe( 'divideViews', () => {
	it( 'shows up to four as tabs', () => {
		const { tabs, inMenu } = divideViews( [ ...core, ...saved( 4 ) ] );
		expect( tabs ).toHaveLength( 5 );
		expect( inMenu ).toEqual( [] );
	} );

	it( 'has the rest of twelve in a menu', () => {
		const { tabs, inMenu } = divideViews( [ ...core, ...saved( 12 ) ] );
		expect( tabs.map( ( { slug } ) => slug ) ).toEqual( [
			'all',
			'saved-0',
			'saved-1',
			'saved-2',
		] );
		expect( inMenu ).toHaveLength( 9 );
	} );
} );
