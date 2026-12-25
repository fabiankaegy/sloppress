import { describe, expect, it } from 'vitest';
import type { CommandConfig } from '../../store/types';
import { arrange, type Arrangement } from '../arrange';
import { PICK_SCORE, WEAK_SCORE, type Match } from '../rank';

const screen = ( name: string, score = 5 ): Match => ( {
	command: { name, label: name, category: 'view', url: name },
	score,
} );
const page = ( name: string, score = 5 ): Match => ( {
	command: { name, label: name, category: 'edit', url: name },
	score,
} );

const getNames = ( groups: Arrangement ) =>
	Object.fromEntries(
		Object.entries( groups ).map(
			( [ group, commands ]: [ string, CommandConfig[] ] ) => [
				group,
				commands.map( ( { name } ) => name ).join(),
			]
		)
	);

const action = ( name: string, score = 5 ): Match => ( {
	command: { name, label: name, category: 'command', callback: () => {} },
	score,
} );

describe( 'arrange', () => {
	it( 'never has first what deletes something, unless there is nothing else', () => {
		const trash = action( 'core/admin-app/trash', PICK_SCORE );
		const getResults = ( ...matches: Match[] ) =>
			getNames( arrange( matches, false ) ).results;

		expect( getResults( trash, screen( 'a' ), screen( 'b' ) ) ).toBe(
			'a,core/admin-app/trash,b'
		);
		expect( getResults( trash ) ).toBe( 'core/admin-app/trash' );
		// These open the trash, and take something out of it.
		expect( getResults( screen( 'trash' ), screen( 'a' ) ) ).toBe(
			'trash,a'
		);
		expect( getResults( action( 'untrash' ), screen( 'a' ) ) ).toBe(
			'untrash,a'
		);
	} );

	it( 'puts content below the commands, and weak matches below that', () => {
		expect(
			getNames(
				arrange(
					[
						page( 'p', 8 ),
						screen( 's' ),
						screen( 'w', WEAK_SCORE ),
					],
					false
				)
			)
		).toEqual( { results: 's', content: 'p', more: 'w' } );
	} );

	it( 'puts a page first that someone chose for the text before', () => {
		expect(
			getNames(
				arrange( [ page( 'p', PICK_SCORE ), screen( 's' ) ], true )
			)
		).toEqual( { results: 'p,s', content: '', more: '' } );
	} );

	it( 'waits with weak matches until everything is there', () => {
		const matches = [ screen( 's' ), screen( 'w', WEAK_SCORE ) ];
		expect( getNames( arrange( matches, true ) ).more ).toBe( '' );
		expect( getNames( arrange( matches, false ) ).more ).toBe( 'w' );
	} );

	it( 'does not move what someone sees when more arrives', () => {
		const first = arrange( [ screen( 'a', 6 ), screen( 'b', 5 ) ], true );
		const second = arrange(
			[
				page( 'p', 8 ),
				screen( 'c', 7 ),
				screen( 'a', 6 ),
				screen( 'b' ),
			],
			true,
			first
		);
		expect( getNames( second ) ).toEqual( {
			results: 'a,b,c',
			content: 'p',
			more: '',
		} );

		// A command above the content would push it down.
		const third = arrange(
			[ screen( 'late', 8 ), page( 'p', 8 ), screen( 'a' ) ],
			false,
			second
		);
		expect( getNames( third ) ).toEqual( {
			results: 'a',
			content: 'p,late',
			more: '',
		} );
	} );
} );
