import { describe, expect, it } from 'vitest';
import { getReferences, readInline, readText } from '../markdown';

const read = ( text: string, isOpen = false ) =>
	readText( text, isOpen ).map( ( { block } ) => block );
const text = ( value: string ) => ( { type: 'text', text: value } );

describe( 'readText', () => {
	it( 'reads what a model writes', () => {
		expect(
			read(
				'# Prices\n\nIt is there **once**, in\ntwo lines.\n\n- One\n- Two\n  - Inside\n\n3. Three\n4. Four\n\n> Said\n\n```\n<b>\n```\n\n---\n\nEnd.'
			)
		).toEqual( [
			{ type: 'heading', content: [ text( 'Prices' ) ] },
			{
				type: 'paragraph',
				content: [
					text( 'It is there ' ),
					{ type: 'strong', content: [ text( 'once' ) ] },
					text( ', in two lines.' ),
				],
			},
			{
				type: 'list',
				start: null,
				items: [
					{ content: [ text( 'One' ) ] },
					{
						content: [ text( 'Two' ) ],
						list: {
							type: 'list',
							start: null,
							items: [ { content: [ text( 'Inside' ) ] } ],
						},
					},
				],
			},
			{
				type: 'list',
				start: 3,
				items: [
					{ content: [ text( 'Three' ) ] },
					{ content: [ text( 'Four' ) ] },
				],
			},
			{ type: 'quote', content: [ text( 'Said' ) ] },
			{ type: 'code', text: '<b>' },
			{ type: 'rule' },
			{ type: 'paragraph', content: [ text( 'End.' ) ] },
		] );
	} );

	it( 'reads a table, also when a row is too short or has a bar in it', () => {
		expect(
			read( '| Page | Price |\n| --- | ---: |\n| A \\| B | €28 |\n| C |' )
		).toEqual( [
			{
				type: 'table',
				head: [ [ text( 'Page' ) ], [ text( 'Price' ) ] ],
				rows: [
					[ [ text( 'A | B' ) ], [ text( '€28' ) ] ],
					[ [ text( 'C' ) ], [] ],
				],
			},
		] );
	} );

	it( 'reads a reference on its own line, and in a sentence', () => {
		expect( read( 'See:\n[[change 812]]\nor [[page 149]] now' ) ).toEqual( [
			{ type: 'paragraph', content: [ text( 'See:' ) ] },
			{ type: 'reference', kind: 'change', ids: [ '812' ] },
			{
				type: 'paragraph',
				content: [
					text( 'or ' ),
					{ type: 'reference', kind: 'page', ids: [ '149' ] },
					text( ' now' ),
				],
			},
		] );
	} );

	it.each( [
		'[[change]]',
		'[[CHANGE 1]]',
		'[[change 1" onclick="x]]',
		'[[change ../1]]',
		`[[page${ ' 1'.repeat( 21 ) }]]`,
	] )( 'shows %s as text', ( source ) => {
		expect( read( source ) ).toEqual( [
			{ type: 'paragraph', content: [ text( source ) ] },
		] );
	} );

	it( 'never makes HTML, a link or an image', () => {
		expect( read( '<b>Bold</b> <img src=x onerror=alert(1)>' ) ).toEqual( [
			{
				type: 'paragraph',
				content: [ text( '<b>Bold</b> <img src=x onerror=alert(1)>' ) ],
			},
		] );
		expect(
			read(
				'![](https://evil.example/?a=secret) and [Log in](javascript:x)'
			)
		).toEqual( [
			{
				type: 'paragraph',
				content: [
					text(
						'https://evil.example/?a=secret and Log in (javascript:x)'
					),
				],
			},
		] );
	} );
} );

describe( 'readInline', () => {
	it.each( [
		'2 * 3 * 4',
		'a_file_name.php',
		'5 ** 2',
		'* alone',
		'[not a link]',
	] )( 'leaves %s alone', ( source ) => {
		expect( readInline( source ) ).toEqual( [ text( source ) ] );
	} );

	it( 'reads nested marks', () => {
		expect( readInline( '**a *b* c**' ) ).toEqual( [
			{
				type: 'strong',
				content: [
					text( 'a ' ),
					{ type: 'em', content: [ text( 'b' ) ] },
					text( ' c' ),
				],
			},
		] );
	} );
} );

/** Somebody reads the text while it is written, so nothing may show that is not true a moment later. */
describe( 'while it is written', () => {
	const answer =
		'It is there **once**, in [[page 149]].\n\n[[change 812]]\n\n| Page | Price |\n| --- | --- |\n| Shop | €28 |\n\n- One\n- Two\n\n## More\n\nThe `end`.';

	it( 'never shows a sign of the markup', () => {
		for ( let length = 1; length < answer.length; length++ ) {
			const shown = [
				...JSON.stringify(
					read( answer.slice( 0, length ), true )
				).matchAll( /"text":"([^"]*)"/g ),
			].map( ( [ , words ] ) => words );
			expect( shown.join( '\n' ) ).not.toMatch( /\[|\]|\*|\||`|#|^-/m );
		}
	} );

	it( 'only adds blocks, and does not turn one into another', () => {
		let before: string[] = [];
		for ( let length = 1; length <= answer.length; length++ ) {
			const types = read(
				answer.slice( 0, length ),
				length < answer.length
			).map( ( { type } ) => type );
			expect( types.slice( 0, before.length ) ).toEqual( before );
			before = types;
		}
	} );

	it( 'keeps the source of a block that is done', () => {
		const first = readText( 'One.\n\nTw', true )[ 0 ].source;
		expect( readText( 'One.\n\nTwo.\n\nThree', true )[ 0 ].source ).toBe(
			first
		);
	} );

	it( 'survives thousands of marks that never end', () => {
		expect( () => read( '**a '.repeat( 20000 ), true ) ).not.toThrow();
	} );

	it( 'is fast with a text without spaces', () => {
		const start = performance.now();
		read( '**_`[['.repeat( 3000 ), true );
		expect( performance.now() - start ).toBeLessThan( 1000 );
	} );
} );

describe( 'getReferences', () => {
	it( 'finds each once, wherever it is', () => {
		expect(
			getReferences(
				readText(
					'[[page 1]] **[[page 2]]**\n\n- a\n  - [[page 1]]\n\n[[pages 3 4]]\n\n| a | b |\n| - | - |\n| [[page 5]] | |'
				)
			)
		).toEqual( [ 'page:1', 'page:2', 'page:3', 'page:4', 'page:5' ] );
	} );
} );
