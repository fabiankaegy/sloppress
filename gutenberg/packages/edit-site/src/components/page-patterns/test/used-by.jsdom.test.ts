import { describe, expect, it } from 'vitest';
import type { UsedBySummary } from '@wordpress/admin-ui';
import { filterByUses, isStillCounting } from '../used-by';
import type { PatternItem } from '../types';

const summary = (
	state: UsedBySummary[ 'state' ],
	complete = true
): UsedBySummary => ( {
	state,
	total: 0,
	counts: {},
	places: [],
	rule: null,
	complete,
} );

const items: PatternItem[] = [
	{ type: 'wp_block', id: 1 },
	{ type: 'wp_block', id: 2 },
	{ type: 'wp_block', id: 3 },
	{ type: 'wp_block', id: 4 },
	{ type: 'wp_block', id: 5, wp_pattern_sync_status: 'unsynced' },
	{ type: 'pattern', name: 'theme/hero', synced: true },
	{ type: 'pattern', name: 'theme/text' },
];

const usedBy = new Map< string, UsedBySummary | null >( [
	[ '1', summary( 'used' ) ],
	[ '2', summary( 'maybe' ) ],
	[ '3', summary( 'none' ) ],
	[ '5', summary( 'none' ) ],
	[ 'theme/hero', summary( 'none' ) ],
	[ 'theme/text', summary( 'none' ) ],
] );

describe( 'filterByUses', () => {
	it( 'only has what looks safe to delete, and no copies', () => {
		expect( filterByUses( items, 'none', usedBy ) ).toEqual( [
			items[ 2 ],
			items[ 5 ],
		] );
	} );

	it( 'finds what is used', () => {
		expect( filterByUses( items, 'used', usedBy ) ).toEqual( [
			items[ 0 ],
		] );
	} );

	it( 'has nothing before the uses are there', () => {
		expect( filterByUses( items, 'none' ) ).toEqual( [] );
	} );
} );

describe( 'isStillCounting', () => {
	it( 'knows when some content is not counted yet', () => {
		expect( isStillCounting( usedBy ) ).toBe( false );
		expect( isStillCounting( undefined ) ).toBe( false );
		expect(
			isStillCounting(
				new Map( [ [ '1', summary( 'counting', false ) ] ] )
			)
		).toBe( true );
	} );
} );
