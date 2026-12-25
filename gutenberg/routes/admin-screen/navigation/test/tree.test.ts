import { describe, expect, it } from 'vitest';
import type { MenuItem } from '../types';
import {
	canGoTo,
	canNest,
	findRow,
	getOutermost,
	getRows,
	move,
	moveAll,
	remove,
	unwrap,
} from '../tree';

const create = (
	uid: string,
	children: MenuItem[] = [],
	other: Partial< MenuItem > = {}
): MenuItem => ( {
	uid,
	name: 'core/navigation-link',
	attrs: {},
	content: '',
	children,
	info: { kind: 'link', kindLabel: 'Link', label: uid },
	...other,
} );

const createBlock = ( name: string ) =>
	create( name, [], {
		name,
		content: `<!-- wp:${ name } /-->`,
		info: { kind: 'block', kindLabel: 'Block', label: name },
	} );

/**
 * Writes a tree as `a(b,c),d`.
 * @param items
 */
const print = ( items: MenuItem[] ): string =>
	items
		.map( ( { uid, children } ) =>
			children.length ? `${ uid }(${ print( children ) })` : uid
		)
		.join( ',' );

const tree = [
	create( 'a', [ create( 'b' ), create( 'c', [ create( 'd' ) ] ) ] ),
	create( 'e' ),
	create( 'f' ),
];

describe( 'the tree of a menu', () => {
	it( 'lists the rows in the order in which they show', () => {
		expect(
			getRows( tree ).map( ( { item, level } ) => item.uid + level )
		).toEqual( [ 'a0', 'b1', 'c1', 'd2', 'e0', 'f0' ] );
		expect( findRow( tree, 'c' ) ).toMatchObject( {
			index: 1,
			parent: tree[ 0 ],
		} );
	} );

	it.each( [
		[ 'f', 'a', 'before', 'f,a(b,c(d)),e' ],
		[ 'a', 'f', 'after', 'e,f,a(b,c(d))' ],
		[ 'e', 'b', 'after', 'a(b,e,c(d)),f' ],
		[ 'e', 'f', 'inside', 'a(b,c(d)),f(e)' ],
		[ 'c', null, 'after', 'a(b),e,f,c(d)' ],
	] as const )(
		'moves %s to %s (%s)',
		( uid, target, position, expected ) => {
			expect( print( move( tree, uid, target, position ) ) ).toBe(
				expected
			);
		}
	);

	it( 'does not move an item into itself', () => {
		expect( move( tree, 'a', 'd', 'inside' ) ).toBe( tree );
		expect( move( tree, 'a', 'a' ) ).toBe( tree );
		expect( moveAll( tree, [ tree[ 0 ] ], 'c', 'before' ) ).toBe( tree );
	} );

	it( 'moves several items, and keeps their order', () => {
		const moved = getOutermost( tree, new Set( [ 'f', 'd', 'c' ] ) );
		expect( print( moved ) ).toBe( 'c(d),f' );
		expect( print( moveAll( tree, moved, 'a', 'before' ) ) ).toBe(
			'c(d),f,a(b),e'
		);
		expect( print( moveAll( tree, moved, 'e', 'inside' ) ) ).toBe(
			'a(b),e(c(d),f)'
		);
		expect( print( moveAll( tree, moved, null ) ) ).toBe( 'a(b),e,c(d),f' );
	} );

	it( 'removes an item with or without its submenu', () => {
		expect( print( remove( tree, 'a' ) ) ).toBe( 'e,f' );
		expect( print( unwrap( tree, 'a' ) ) ).toBe( 'b,c(d),e,f' );
		expect( print( unwrap( tree, 'c' ) ) ).toBe( 'a(b,d),e,f' );
	} );

	it( 'knows what can go into a submenu', () => {
		const [ , , c ] = getRows( tree );
		expect( canNest( create( 'x' ), c ) ).toBe( true );
		expect( canNest( createBlock( 'core/page-list' ), c ) ).toBe( true );
		expect( canNest( createBlock( 'core/search' ), c ) ).toBe( false );
		expect( canGoTo( createBlock( 'core/search' ), 0 ) ).toBe( true );
		expect( canGoTo( tree[ 0 ], 3 ) ).toBe( true );
		expect( canGoTo( tree[ 0 ], 4 ) ).toBe( false );
	} );
} );
