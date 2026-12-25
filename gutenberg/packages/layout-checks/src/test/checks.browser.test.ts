import { afterEach, describe, expect, it } from 'vitest';
import {
	differsOnlyInColor,
	findLayoutProblems,
	putIntoState,
	type ProblemType,
} from '../';

let root: HTMLElement | undefined;

function render( html: string ) {
	root = document.createElement( 'div' );
	root.style.cssText =
		'position:absolute;inset:0 auto auto 0;width:300px;background:#fff;font:16px/1.5 monospace;color:#000';
	root.innerHTML = html;
	document.body.append( root );
	return root;
}

const find = ( html: string ): ProblemType[] =>
	findLayoutProblems( render( html ), {
		blockSelector: '[data-block]',
		ignoredSelector: '.hint',
	} ).map( ( { type } ) => type );

describe( 'findLayoutProblems', () => {
	afterEach( () => {
		root?.remove();
	} );

	it( 'finds nothing in a normal component', () => {
		expect(
			find(
				'<div data-block><h3 data-block>Birds of the marsh</h3><p data-block>A text with <a href="#">a link</a> in it.</p><p data-block><button style="padding:12px">Save</button></p></div>'
			)
		).toEqual( [] );
	} );

	it.each( [
		[
			'a text that is cut',
			'<div data-block style="height:20px;overflow:hidden"><p>One line and another line and one more line of text</p></div>',
			[ 'cut-text' ],
		],
		[
			'a word that runs out of its box',
			'<h2 data-block style="width:100px">Biodiversitätsschutzbeauftragte</h2>',
			[ 'cut-text' ],
		],
		[
			'a text that ends with dots on purpose',
			'<p data-block style="overflow:hidden;white-space:nowrap;text-overflow:ellipsis">One line and another line and one more line</p>',
			[],
		],
		[
			'a block that is wider than the screen',
			'<div data-block><div data-block style="width:9000px">Wide</div></div>',
			[ 'overflow' ],
		],
		[
			'a list that scrolls on its own',
			'<div data-block style="overflow:auto"><div data-block style="width:9000px">Wide</div></div>',
			[],
		],
		[
			'too little contrast',
			'<p data-block style="color:#999">Hard to read</p>',
			[ 'contrast' ],
		],
		[
			'a large text with less contrast',
			'<p data-block style="color:#888;font-size:30px">Large</p>',
			[],
		],
		[
			'a transparent color on a dark block',
			'<div data-block style="background:#111"><p data-block style="color:rgb(255 255 255 / 0.3)">Hard to read</p></div>',
			[ 'contrast' ],
		],
		[
			'a text on a picture, which only a person can judge',
			'<div data-block style="background-image:linear-gradient(#fff,#fff);color:#eee">On a picture</div>',
			[],
		],
		[
			'a badge on top of something, with a color of its own',
			'<div data-block style="position:relative"><span data-block style="position:absolute;background:#fff;color:#ccc">New</span></div>',
			[ 'contrast' ],
		],
		[
			'a text on top of something',
			'<div data-block style="position:relative"><span data-block style="position:absolute;color:#ccc">New</span></div>',
			[],
		],
		[
			'small targets next to each other',
			'<div data-block><button style="all:unset;font-size:8px;width:12px;height:12px;display:inline-block">1</button><button style="all:unset;font-size:8px;width:12px;height:12px;display:inline-block">2</button></div>',
			[ 'small-target' ],
		],
		[
			'a small target with space around it',
			'<div data-block style="padding:20px"><button style="all:unset;font-size:8px;width:12px;height:12px;display:inline-block">1</button></div>',
			[],
		],
		[
			'what visitors do not see',
			'<div data-block><p class="hint" style="color:#eee">Type here</p><p hidden style="color:#eee">Closed</p><p style="visibility:hidden;color:#eee">Hidden</p></div>',
			[],
		],
	] as [ string, string, ProblemType[] ][] )(
		'%s',
		( name, html, expected ) => {
			expect( find( html ).sort() ).toEqual( expected );
		}
	);

	it( 'says how much contrast is missing, and does not round it up to enough', () => {
		const [ { message } ] = findLayoutProblems(
			render( '<p data-block style="color:#777">Nearly</p>' ),
			{ blockSelector: '[data-block]' }
		);
		expect( message ).toContain( 'its contrast is 4.4, and should be 4.5' );
	} );
} );

describe( 'states', () => {
	afterEach( () => {
		root?.remove();
	} );

	const compare = ( now: string, before: string ) => {
		const [ a, b ] = render(
			`<div style="${ now }">Tab</div><div style="${ before }">Tab</div>`
		).children;
		return differsOnlyInColor( a, b );
	};

	it( 'notices when only the color is different', () => {
		expect( compare( 'color:#c00', 'color:#060' ) ).toBe( true );
		expect( compare( 'color:#c00', 'color:#c00' ) ).toBe( false );
		expect( compare( 'color:#c00;font-weight:700', 'color:#060' ) ).toBe(
			false
		);
	} );

	it( 'accepts colors that differ in brightness', () => {
		expect( compare( 'color:#000', 'color:#aaa' ) ).toBe( false );
	} );

	it( 'puts a block into a state with an attribute or a class', () => {
		const block = render(
			'<div class="item"><button aria-expanded="false"></button><p hidden>Text</p></div>'
		).firstElementChild!;
		expect(
			putIntoState( block, '.item:has([aria-expanded="true"])' )
		).toBe( true );
		expect( block.innerHTML ).toBe(
			'<button aria-expanded="true"></button><p>Text</p>'
		);
		expect( putIntoState( block, '.item.is-current' ) ).toBe( true );
		expect( block.className ).toBe( 'item is-current' );
		expect( putIntoState( block, '.other [data-x="1"]' ) ).toBe( false );
	} );
} );
