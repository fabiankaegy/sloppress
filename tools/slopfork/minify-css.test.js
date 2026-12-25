const assert = require( 'node:assert/strict' );
const { test } = require( 'node:test' );
const rtlcss = require( 'rtlcss' );
const { minify } = require( './minify-css' );

const minified = ( css ) => minify( css, 'test.css' );

// Written like the minifier does, so that nothing may change.
const MODERN = {
	nesting: '.a{color:red;&:hover{color:#00f}.b &{left:0}@media (min-width:783px){margin:1px}}',
	'@starting-style': '.a{opacity:1;@starting-style{opacity:0}}@starting-style{.b:popover-open{opacity:0}}',
	':has() and :is()': '.a:has(>.b):is(.c,.d) .e{color:red}',
	':nth-child() of a selector': '.a:nth-child(odd of :not(.b)){color:red}',
	'@layer': '@layer base{.a{color:red}}@layer theme{.a{color:#00f}}',
	'light-dark()': '.a{color-scheme:light dark;color:light-dark(#fff,#000)}',
	'color-mix() and relative colors': '.a{color:color-mix(in oklch,var(--a) 50%,transparent);background:rgb(from var(--a) r g b/.5)}',
	'@container': '@container card (min-width:30em){.a{color:red}}',
	'@scope': '@scope(.a) to (.b){.c{color:red}}',
	'anchor positioning': '@supports (anchor-name:--a){.a{position-anchor:--a;position-area:top;inset-block-start:anchor(bottom)}}@position-try --b{inset:auto}',
	'a unit that `calc()` needs': '.a{width:calc(100% - (var(--b) + 0px))}',
	'what no minifier knows yet': '@function --a(--b){result:var(--b)}.a{corner-shape:squircle;width:if(style(--b:1):1px;else:2px)}',
};

for ( const [ name, css ] of Object.entries( MODERN ) ) {
	test( `keeps ${ name }`, () => {
		assert.equal( minified( css ), css );
	} );
}

test( 'keeps media queries that older browsers know', () => {
	assert.equal( minified( '@media screen and (min-width: 783px) { .a { color: red; } }' ), '@media screen and (min-width:783px){.a{color:red}}' );
} );

test( 'keeps the fallback of an icon with a text', () => {
	assert.equal( minified( '.a::before { content: "\\f141"; content: "\\f141" / ""; }' ), '.a:before{content:"\\f141";content:"\\f141" / ""}' );
} );

test( 'writes icons without other characters than ASCII', () => {
	assert.equal( minified( '.a::before { content: "\\f141 a"; } .b::before { content: "→"; }' ), '.a:before{content:"\\f141 a"}.b:before{content:"\\2192"}' );
	assert.equal( minified( '.a::before { content: "\\f141  a"; }' ), '.a:before{content:"\\f141  a"}' );
	assert.equal( minified( '.a::before { content: "→→"; }' ), '.a:before{content:"\\2192\\2192"}' );
} );

test( 'keeps all licenses', () => {
	assert.equal( minified( '/*! One */ .a { color: red; } /* No license */ /*! Two */ .b { color: blue; }' ), '/*! One */\n/*! Two */\n.a{color:red}.b{color:#00f}' );
} );

test( 'keeps nested rules in right-to-left files', () => {
	assert.equal( minified( rtlcss.process( '.a { &:hover { padding-left: 4px; } @starting-style { left: 0; } }' ) ), '.a{&:hover{padding-right:4px}@starting-style{right:0}}' );
} );

test( 'fails if it can not read something', () => {
	assert.throws( () => minified( '.a { color: red; } } .b { color: red; }' ) );
} );
