import { describe, expect, it } from 'vitest';
import {
	getBlockCustomStates,
	isSelectorInsideOf,
} from '../utils/custom-states';

const getType = ( states: unknown, rest = {} ) =>
	( { name: 'my/menu', selectors: { states }, ...rest } ) as any;

describe( 'getBlockCustomStates', () => {
	// The same cases as on the server, in `customStates.php`.
	it.each( [
		[ '[open]', '.wp-block-my-menu[open]', false ],
		[ ':has(> [open])', '.wp-block-my-menu:has(> [open])', false ],
		[ '.parent .is-open', '.parent .is-open', false ],
		[ '> a[aria-current]', '.wp-block-my-menu > a[aria-current]', true ],
		[
			'.wp-block-my-menu a[aria-current]',
			'.wp-block-my-menu a[aria-current]',
			true,
		],
		[
			'.wp-block-my-menu-item [open]',
			'.wp-block-my-menu-item [open]',
			false,
		],
		[ '[open], .is-open', '.wp-block-my-menu[open], .is-open', false ],
	] )( 'reads the selector %s', ( selector, expected, isInner ) => {
		expect(
			getBlockCustomStates( getType( { '-open': selector } ) )
		).toEqual( [
			{ name: '-open', selector: expected, isInner, label: 'Open' },
		] );
	} );

	it( 'ignores what is not a state', () => {
		const states = {
			open: '[open]',
			'-Open}': '[open]',
			'-a': ' ',
			'-b': 3,
		};
		expect( getBlockCustomStates( getType( states ) ) ).toEqual( [] );
		expect( getBlockCustomStates( getType( 'text' ) ) ).toEqual( [] );
		expect( getBlockCustomStates( 'my/unknown' ) ).toEqual( [] );
	} );

	it( 'has the label of the block, or one from the name', () => {
		const type = getType(
			{ '-sold-out': '[a]', '-signed-in': '[b]' },
			{ supports: { states: { '-signed-in': { label: 'Members' } } } }
		);
		expect(
			getBlockCustomStates( type ).map( ( { label } ) => label )
		).toEqual( [ 'Sold out', 'Members' ] );
	} );
} );

describe( 'isSelectorInsideOf', () => {
	it( 'does not count what is in brackets', () => {
		expect( isSelectorInsideOf( '.a:has(> .b)', '.a' ) ).toBe( false );
		expect( isSelectorInsideOf( '.a[title="b c"]', '.a' ) ).toBe( false );
		expect( isSelectorInsideOf( '.a:has(.b) .c', '.a' ) ).toBe( true );
	} );
} );
