import { renderHook } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { useListActions, type ChangedList } from '../list-actions';
import type { ListAction, Row } from '../types';

// The router comes from the server.
vi.mock( '@wordpress/routes-admin-app', () => ( {} ) );
vi.mock( '../updates', () => ( {} ) );

const getRow = ( id: string, actions: string[] ) =>
	( {
		id,
		title: id,
		isSelectable: true,
		actions: Object.fromEntries(
			actions.map( ( name ) => [ name, { label: name } ] )
		),
	} ) as unknown as Row;

/**
 * Returns the names of the actions in the menu of each row.
 *
 * @param rows  The rows.
 * @param names The actions of the list, which are all bulk actions as well.
 */
function getMenus( rows: Row[], names: string[] ) {
	const actions = names.map(
		( id ) => ( { id, label: id, bulkId: id } ) as unknown as ListAction
	);
	const changedList = {
		screen: {},
		list: { rows, actions },
		rows,
	} as unknown as ChangedList;
	const { result } = renderHook( () => useListActions( changedList ) );
	return rows.map( ( row ) =>
		result.current
			.filter( ( { isEligible } ) => ! isEligible || isEligible( row ) )
			.map( ( { id } ) => id )
	);
}

describe( 'The actions of a row', () => {
	it( 'do not have what the row is already, also when no other row has it', () => {
		const names = [ 'edit', 'spam', 'unspam' ];
		expect(
			getMenus( [ getRow( '1', [ 'edit', 'unspam' ] ) ], names )
		).toEqual( [ [ 'edit', 'unspam' ] ] );
		expect(
			getMenus( [ getRow( '1', [ 'edit', 'spam' ] ) ], names )
		).toEqual( [ [ 'edit', 'spam' ] ] );
	} );

	it( 'have the bulk actions of plugins, which have no link in the rows', () => {
		expect(
			getMenus( [ getRow( '1', [ 'edit' ] ) ], [ 'edit', 'export' ] )
		).toEqual( [ [ 'edit', 'export' ] ] );
	} );
} );
