import { describe, expect, it } from 'vitest';
import { processCSSNesting } from '../core/render';

// The same cases are in `wpThemeJson.php`.
describe( 'processCSSNesting', () => {
	it.each( [
		[
			'a media query',
			'color: red; @media (width < 600px) { color: blue; & .two { color: green; } }',
		],
		[
			'a container query',
			'@container (width > 400px) { &.one { color: blue; } }',
		],
		[
			'a rule in a rule',
			'&.one { color: blue; & .two { color: green; } }',
		],
		[ 'a list of selectors', '&.one, &.two { color: blue; }' ],
		[ 'declarations after a rule', '&.one { color: blue; } color: red;' ],
		[ 'a selector before the &', '.is-dark & { color: white; }' ],
		[ 'an & in an address', 'background: url(a.png?b=1&c=2);' ],
		[ 'an & in a string', '& .one::before { content: "{ & }"; }' ],
	] )( 'leaves %s to the browser', ( name, css ) => {
		expect( processCSSNesting( css, '.foo' ) ).toBe(
			`:root :where(.foo){${ css }}`
		);
	} );

	it.each( [
		[
			'one level of rules',
			'color: red; &.one{color: blue;} & .two::before{color: green;}',
			':root :where(.foo){color: red;}:root :where(.foo.one){color: blue;}:root :where(.foo .two)::before{color: green;}',
		],
		[
			'an @ in an address',
			'background: url(hero@2x.png);',
			':root :where(.foo){background: url(hero@2x.png);}',
		],
		[
			'a selector without an &',
			':hover{color: red;}',
			':root :where(.foo:hover){color: red;}',
		],
	] )( 'keeps the specificity of %s low', ( name, css, expected ) => {
		expect( processCSSNesting( css, '.foo' ) ).toBe( expected );
	} );

	it.each( [
		[
			'a brace too much',
			'color: red; } body { color: blue; } @media print { color: green;',
		],
		[
			'a brace that an address hides',
			'background: url(/*); } body { color: blue; } .one { /**/ color: red;',
		],
		[ 'an open string', 'content: "a; @media print { color: red; }' ],
		[ 'an open comment', '@media print { color: red; } /* a' ],
	] )( 'does not nest CSS with %s', ( name, css ) => {
		expect( processCSSNesting( css, '.foo' ) ).not.toContain(
			`:where(.foo){${ css }`
		);
	} );
} );
