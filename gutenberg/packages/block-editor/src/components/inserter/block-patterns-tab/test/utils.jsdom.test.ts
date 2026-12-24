import { describe, expect, it } from 'vitest';
import { INSERTER_SYNC_TYPES, isPatternFiltered } from '../utils';
import type { BlockPattern } from '../../../../store/types';

describe( 'isPatternFiltered', () => {
	const getShown = ( syncFilter: string ) =>
		(
			[
				{ name: 'theme/copied', title: 'Copied' },
				{ name: 'theme/synced', title: 'Synced', synced: true },
				{ name: 'core/block/1', title: 'User', syncStatus: '' },
				{
					name: 'core/block/2',
					title: 'User, not synced',
					syncStatus: 'unsynced',
				},
			] as BlockPattern[]
		 )
			.filter(
				( pattern ) => ! isPatternFiltered( pattern, 'all', syncFilter )
			)
			.map( ( { name } ) => name );

	it( 'finds synced patterns of themes and of users', () => {
		expect( getShown( INSERTER_SYNC_TYPES.full ) ).toEqual( [
			'theme/synced',
			'core/block/1',
		] );
		expect( getShown( INSERTER_SYNC_TYPES.unsynced ) ).toEqual( [
			'theme/copied',
			'core/block/2',
		] );
	} );
} );
