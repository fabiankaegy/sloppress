import { describe, expect, it } from 'vitest';
import { getPlainText } from '../changed-text';
import { foldLines, getReadableLines } from '../readable-diff';

const escape = ( text: string ) =>
	text
		.replace( /&/g, '&amp;' )
		.replace( /</g, '&lt;' )
		.replace( />/g, '&gt;' )
		.replace( /"/g, '&quot;' )
		// The words that WordPress marks.
		.replace( /\[(ins|del)\](.*?)\[\/\1\]/g, '<$1>$2</$1>' );
const NAMES = {
	del: [ 'diff-deletedline', 'Deleted:' ],
	ins: [ 'diff-addedline', 'Added:' ],
	same: [ 'diff-context', 'Unchanged:' ],
};
const cell = ( type: keyof typeof NAMES, line: string | null ) =>
	line === null
		? '<td>&nbsp;</td>'
		: `<td class='${ NAMES[ type ][ 0 ] }'><span aria-hidden='true' class='dashicons'></span><span class='screen-reader-text'>${ NAMES[ type ][ 1 ] } </span>${ escape( line ) }</td>`;
/**
 * The same markup as `WP_Text_Diff_Renderer_Table`.
 * @param {...any} rows
 */
const table = ( ...rows: [ string | null, string | null ][] ) =>
	`<table class='diff is-split-view'><tbody>${ rows
		.map( ( [ from, to ] ) =>
			from === to
				? `<tr>${ cell( 'same', from ) }${ cell( 'same', to ) }</tr>`
				: `<tr>${ cell( 'del', from ) }${ cell( 'ins', to ) }</tr>`
		)
		.join( '\n' ) }</tbody></table>`;

describe( 'getReadableLines', () => {
	it( 'reads a changed sentence in one line, without its tags', () => {
		expect(
			getReadableLines(
				table(
					[ '<!-- wp:paragraph -->', '<!-- wp:paragraph -->' ],
					[
						'<p>Open to [del]Saturday &amp; Sunday[/del].</p>',
						'<p>Open to [ins]Friday[/ins].</p>',
					],
					[ '<!-- /wp:paragraph -->', '<!-- /wp:paragraph -->' ]
				)
			)
		).toEqual( [
			{
				kind: 'text',
				parts: [
					{ type: 'same', text: 'Open to ' },
					{ type: 'old', text: 'Saturday & Sunday' },
					{ type: 'new', text: 'Friday' },
					{ type: 'same', text: '.' },
				],
				code: [],
				isChanged: true,
			},
		] );
	} );

	it.each( [
		[
			'an amount',
			'It costs €[del]28[/del].',
			'It costs €[ins]32[/ins].',
			'It costs [-€28-][+€32+].',
		],
		[
			'a time',
			'At 12.[del]30[/del], come',
			'At 12.[ins]45[/ins], come',
			'At [-12.30-][+12.45+], come',
		],
		[
			'two changes in one word',
			'[del]12[/del].[del]30[/del] h',
			'[ins]14[/ins].[ins]45[/ins] h',
			'[-12.30-][+14.45+] h',
		],
		[
			'a phone number',
			'+49 [del]40[/del] 555',
			'+49 [ins]41[/ins] 555',
			'+49 [-40-][+41+] 555',
		],
		[
			'a sign that is new',
			'(€1200)',
			'(€1[ins],[/ins]200)',
			'([-€1200-][+€1,200+])',
		],
		[
			'a date',
			'[del]03[/del]/14/2027',
			'[ins]04[/ins]/14/2027',
			'[-03/14/2027-][+04/14/2027+]',
		],
		[
			'a new word next to one that stays',
			'Prices',
			'Prices[ins] from January[/ins]',
			'Prices[+ from January+]',
		],
		[
			'a word that is gone',
			'One [del]two [/del]three',
			'One three',
			'One [-two -]three',
		],
		[
			'a language without spaces',
			'料金は[del]二十[/del]ユーロです',
			'料金は[ins]三十[/ins]ユーロです',
			'料金は[-二十-][+三十+]ユーロです',
		],
	] )( 'marks %s as a whole', ( _, from, to, result ) => {
		const [ { parts } ] = getReadableLines(
			table( [ `<p>${ from }</p>`, `<p>${ to }</p>` ] )
		);
		const signs = { same: '', old: '-', new: '+', mark: '' };
		expect(
			parts
				.map( ( { type, text } ) =>
					signs[ type ]
						? `[${ signs[ type ] }${ text }${ signs[ type ] }]`
						: text
				)
				.join( '' )
		).toBe( result );
	} );

	it( 'does not take long for a very long word', () => {
		const long = `x ${ 'a'.repeat( 200000 ) }${ '!'.repeat( 200000 ) } b `;
		const start = performance.now();
		getReadableLines(
			table( [
				`<p>${ long }[del]c[/del]${ long }</p>`,
				`<p>${ long }[ins]d[/ins]${ long }</p>`,
			] )
		);
		// With a pattern that starts again at each letter, this is far more.
		expect( performance.now() - start ).toBeLessThan( 5000 );
	} );

	it( 'never changes what the old and the new text say', () => {
		// The same numbers each time.
		let seed = 7;
		const pick = ( list: string[] ) => {
			seed = ( seed * 16807 ) % 2147483647;
			return list[ seed % list.length ];
		};
		const PIECES = [
			'a',
			'28',
			' ',
			'. ',
			'€',
			'(',
			')',
			',',
			'日',
			'本 ',
			'“',
			'-',
		];
		for ( let i = 0; i < 500; i++ ) {
			let from = '';
			let to = '';
			for ( let j = 0; j < 8; j++ ) {
				const kind = pick( [ 'same', 'same', 'old', 'new', 'both' ] );
				const same = kind === 'same' ? pick( PIECES ) : '';
				from +=
					kind === 'old' || kind === 'both'
						? `[del]${ pick( PIECES ) }[/del]`
						: same;
				to +=
					kind === 'new' || kind === 'both'
						? `[ins]${ pick( PIECES ) }[/ins]`
						: same;
			}
			const plain = ( text: string ) =>
				text.replace( /\[\/?(?:ins|del)\]/g, '' );
			// Something that is always the same, because the table is different without a change.
			const [ { parts } ] = getReadableLines(
				table( [ `<p>x ${ from }</p>`, `<p>x ${ to }</p>` ] )
			);
			expect( getPlainText( parts, 'before' ) ).toBe(
				`x ${ plain( from ) }`
			);
			expect( getPlainText( parts ) ).toBe( `x ${ plain( to ) }` );
		}
	} );

	it( 'knows headings and lists, and lines that are new or gone', () => {
		const lines = getReadableLines(
			table(
				[ null, '<h2 class="wp-block-heading">Prices</h2>' ],
				[ '<li>One</li>', null ],
				[ '<li>Two</li>', '<li>Two</li>' ]
			)
		);
		expect( lines.map( ( { kind } ) => kind ) ).toEqual( [
			'heading',
			'item',
			'item',
		] );
		expect( lines.map( ( { parts } ) => parts[ 0 ].type ) ).toEqual( [
			'new',
			'old',
			'same',
		] );
		expect( lines.every( ( { code } ) => ! code.length ) ).toBe( true );
	} );

	it( 'says when something changes that is not in the text', () => {
		const [ link, image, block ] = getReadableLines(
			table(
				[
					'<p><a href="https://[del]good[/del].example">Here</a></p>',
					'<p><a href="https://[ins]bad[/ins].example">Here</a></p>',
				],
				[ null, '<img src="https://tracker.example/x.png" alt=""/>' ],
				[ '<!-- wp:group -->', '<!-- wp:group {"align":"full"} -->' ]
			)
		);
		expect( link.parts ).toEqual( [ { type: 'same', text: 'Here' } ] );
		expect( link.isChanged ).toBe( true );
		expect( link.code ).toContainEqual( { type: 'new', text: 'bad' } );
		expect( image.parts ).toEqual( [] );
		expect( image.code[ 0 ].text ).toContain( 'tracker.example' );
		expect( block.code.at( -1 )!.text ).toContain( '"align":"full"' );
	} );

	it.each( [
		[ 'a block of a plugin', null, '<!-- wp:acme/newsletter-signup /-->' ],
		[ 'a block of WordPress', null, '<!-- wp:loginout /-->' ],
		[ 'a block that is gone', '<!-- wp:post-content /-->', null ],
		[
			'another kind of block',
			'<!-- wp:paragraph -->',
			'<!-- wp:html -->',
		],
		[
			'a block next to a text',
			'<p>Hello</p>',
			'<p>Hello</p>[ins]<!-- wp:acme/x /-->[/ins]',
		],
		[
			'a class that can hide a text',
			'<p>Hello</p>',
			'<p[ins] class="wp-hidden-text"[/ins]>Hello</p>',
		],
		[
			'an empty text with a class',
			null,
			'<p class="wp-hidden-text"></p>',
		],
		[
			'a heading that becomes a text',
			'<[del]h2[/del]>Prices</[del]h2[/del]>',
			'<[ins]p[/ins]>Prices</[ins]p[/ins]>',
		],
	] )( 'does not hide %s', ( _, from, to ) => {
		const lines = getReadableLines( table( [ from, to ] ) );
		expect( lines ).toHaveLength( 1 );
		expect( lines[ 0 ].isChanged ).toBe( true );
		expect( lines[ 0 ].code.length ).toBeGreaterThan( 0 );
	} );

	it( 'reads a tag with several lines, and one that looks like a tag', () => {
		const lines = getReadableLines(
			table(
				[ '<p>5 < 6 and 7 > 6</p>', '<p>5 < 6 and 7 > 6</p>' ],
				[ null, '<a title="a > b"' ],
				[ null, 'href="/x">Text</a>' ]
			)
		);
		expect( lines[ 0 ].parts[ 0 ].text ).toBe( '5 < 6 and 7 > 6' );
		expect( lines[ 1 ].parts ).toEqual( [] );
		expect( lines[ 2 ].parts ).toEqual( [ { type: 'new', text: 'Text' } ] );
		expect( lines[ 2 ].code[ 0 ].text ).toContain( 'href="/x"' );
	} );

	it( 'keeps code as text', () => {
		const lines = getReadableLines(
			table( [ null, '<script>window.x = 1;</script>' ] )
		);
		expect( lines[ 0 ].parts[ 0 ].text ).toBe( 'window.x = 1;' );
		expect( lines[ 0 ].code[ 0 ].text ).toBe(
			'<script>window.x = 1;</script>'
		);
	} );
} );

describe( 'foldLines', () => {
	it( 'folds long parts that are the same, and keeps the neighbors', () => {
		const same = Array.from(
			{ length: 8 },
			( _, i ): [ string, string ] => [ `<p>${ i }</p>`, `<p>${ i }</p>` ]
		);
		const groups = foldLines(
			getReadableLines( table( ...same, [ '<p>Old</p>', '<p>New</p>' ] ) )
		);
		expect(
			groups.map( ( { type, lines } ) => [ type, lines.length ] )
		).toEqual( [
			[ 'same', 7 ],
			[ 'lines', 2 ],
		] );
	} );
} );
