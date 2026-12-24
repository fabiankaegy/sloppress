import * as React from 'react';
import { Suspense, use, ViewTransition } from 'react';
import { preload, preinit, preconnect, prefetchDNS, preloadModule, preinitModule } from 'react-dom';
const delay = ( ms, value ) => new Promise( ( resolve ) => setTimeout( resolve, 5 * ms, value ) );
const W = ( { p, children } ) => {
	use( p );
	return children;
};
const Css = ( { h, p = 'low', ...rest } ) => <link rel="stylesheet" href={ h } precedence={ p } { ...rest } />;
export const metadata = () => (
	<div>
		a<title>t</title>b<meta name="d" content="x" />
		<meta charSet="utf-8" />
		<meta name="viewport" content="v" />
		<link rel="canonical" href="/c" />c<link rel="icon" href="/i" onLoad={ () => {} } />
		<meta itemProp="x" content="i" />
		<noscript>
			<meta name="n" />
			<link rel="x" href="y" />
			<style>a</style>
		</noscript>
	</div>
);
export const sheets = () => (
	<div>
		<Css h="/a.css" />
		<Css h="/b.css" p="high" media="print" />
		<Css h="/a.css" />
		<Css h="/c.css" />
		<link rel="stylesheet" href="/d.css" />
		<Css h="/e.css" disabled />
		<link rel="stylesheet" precedence="low" />x
	</div>
);
export const sheetsDocument = () => (
	<html>
		<head>
			<Css h="/a.css" />
			<link rel="stylesheet" href="/n.css" />
		</head>
		<body>
			<Css h="/b.css" p="z" crossOrigin="anonymous" />
			<style href="s1" precedence="low">
				{ 'a{}' }
			</style>
			<style href="s2" precedence="low">
				{ 'b{}' }
			</style>
			<style href="s2" precedence="low">
				{ 'b{}' }
			</style>
			<style href="s3" precedence="new" dangerouslySetInnerHTML={ { __html: 'c{}' } } />
		</body>
	</html>
);
export const sheetsInBoundary = () => {
	const p = delay( 5 );
	return (
		<main>
			<Suspense fallback="1">
				<Css h="/a.css" />
				<p>x</p>
			</Suspense>
			<Suspense fallback="2">
				<W p={ p }>
					<Css h="/a.css" />
					<Css h="/late.css" media="screen" crossOrigin="" className="q" data-x="<&" onLoad={ null } />
					<p>y</p>
					<style href="late" precedence="low">
						{ 'q{}' }
					</style>
				</W>
			</Suspense>
			<Suspense fallback="3">
				<W p={ p }>
					<Css h="/late.css" />
					<style href="late" precedence="low">
						{ 'q{}' }
					</style>
				</W>
			</Suspense>
		</main>
	);
};
export const sheetsLater = () => {
	const p = delay( 5 ),
		q = delay( 20 );
	return (
		<main>
			<Suspense fallback="2">
				<W p={ p }>
					<Css h="/one.css" />1
				</W>
			</Suspense>
			<Suspense fallback="3">
				<W p={ q }>
					<Css h="/one.css" />
					<Css h="/two.css" p="top" />2<title>late</title>
					<meta name="late" />
					<script async src="/late.js" />
				</W>
			</Suspense>
		</main>
	);
};
export const sheetsNested = () => {
	const p = delay( 5 ),
		q = delay( 15 );
	return (
		<main>
			<Suspense fallback="2">
				<W p={ p }>
					<Css h="/one.css" />
					<Suspense fallback={ <Css h="/fb.css" /> }>
						<W p={ q }>
							<Css h="/in.css" />x
						</W>
					</Suspense>
				</W>
			</Suspense>
		</main>
	);
};
export const scripts = () => (
	<div>
		a<script async src="/a.js" />b<script async src="/a.js" />
		<script async src="/m.js" type="module" crossOrigin="anonymous" />
		<script src="/sync.js" />
		<script async src="/ev.js" onLoad={ () => {} } />
		<script async src="" />
	</div>
);
export const images = () => (
	<div>
		{ Array.from( { length: 12 }, ( _, i ) => (
			<img key={ i } src={ `/${ i }.png` } />
		) ) }
		<img src="/0.png" />
		<img src="/11.png" fetchPriority="high" />
		<img src="/l.png" loading="lazy" />
		<img src="data:image/png,x" />
		<img srcSet="a 1x, b 2x" sizes="10vw" src="/s.png" crossOrigin="anonymous" />
		<img src="/low.png" fetchPriority="low" />
		<picture>
			<img src="/p.png" />
		</picture>
		<noscript>
			<img src="/ns.png" />
		</noscript>
		<img src="/c.png" crossOrigin="use-credentials" referrerPolicy="origin" />
	</div>
);
const Hints = () => {
	prefetchDNS( '//dns' );
	prefetchDNS( '//dns' );
	preconnect( '//con' );
	preconnect( '//con', { crossOrigin: 'anonymous' } );
	preconnect( '//con', { crossOrigin: 'x' } );
	preload( '/f.woff2', { as: 'font', type: 'font/woff2' } );
	preload( '/s.css', { as: 'style' } );
	preload( '/s2.css', { as: 'style', integrity: 'i' } );
	preload( '/s.js', { as: 'script', crossOrigin: 'use-credentials', nonce: 'n' } );
	preload( '/i.png', { as: 'image', fetchPriority: 'high' } );
	preload( '/i2.png', { as: 'image', imageSrcSet: 'q', imageSizes: 'r' } );
	preload( '/v.mp4', { as: 'video' } );
	preload( '/i.png', { as: 'image' } );
	preload( 'x' );
	preloadModule( '/mm.js' );
	preloadModule( '/mm.js', { as: 'script' } );
	preloadModule( '/w.js', { as: 'worker', integrity: 'q' } );
	preinit( '/pi.css', { as: 'style', precedence: 'pp' } );
	preinit( '/pd.css', { as: 'style' } );
	preinit( '/pi.js', { as: 'script', fetchPriority: 'high' } );
	preinit( '/s.js', { as: 'script' } );
	preinitModule( '/pm.js' );
	preinitModule( '/mm.js', { as: 'script' } );
	return 'h';
};
export const hints = () => (
	<div>
		<Hints />
		<Css h="/s2.css" />
		<Css h="/s.css" />
		<img src="/i.png" />
	</div>
);
export const hintsLate = () => {
	const p = delay( 5 );
	return (
		<div>
			<Suspense fallback="f">
				<W p={ p }>
					<Hints />
				</W>
			</Suspense>
		</div>
	);
};
export const nonces = () => ( {
	node: (
		<div>
			<script async src="/a.js" nonce="x" />
			<style href="a" precedence="b" nonce="st">
				a
			</style>
			<style href="c" precedence="b">
				c
			</style>
			<Suspense>
				<W p={ delay( 2 ) }>x</W>
			</Suspense>
		</div>
	),
	options: { nonce: { script: 'sc', style: 'st' }, bootstrapScriptContent: 'x' },
} );
const VT = ViewTransition;
export const transitions = () => {
	const p = delay( 5 );
	return (
		<main>
			<VT>
				<div>a</div>
				<p>b</p>
			</VT>
			<VT name="n" default="d" enter="e" exit={ { default: 'x', back: 'y' } } share="s" update="none">
				<div>c</div>
			</VT>
			<Suspense
				fallback={
					<VT>
						<i>f</i>
					</VT>
				}
			>
				<VT name="hero">
					<W p={ p }>
						<div>d</div>
						<div>e</div>
					</W>
				</VT>
			</Suspense>
			<VT>
				<Suspense fallback={ <i>g</i> }>
					<W p={ p }>
						<b>h</b>
					</W>
				</Suspense>
			</VT>
		</main>
	);
};
export const transitionImages = () => {
	const p = delay( 5 );
	return (
		<VT>
			<Suspense fallback="q">
				<VT>
					<img src="/hero.png" />
				</VT>
			</Suspense>
			<Suspense fallback="q">
				<W p={ p }>
					<VT>
						<img src="/hero2.png" />
					</VT>
				</W>
			</Suspense>
		</VT>
	);
};
export const imagesWithoutSrcSet = () => (
	<div>
		<img src="/a.png" srcSet={ null } />
		<img src="/b.png" srcSet="0" />
		<img src="/c.png" srcSet="" />
	</div>
);
export const bootstrapDuplicates = () => ( {
	node: (
		<div>
			<script async src="/a.js" />
			<script async src="/m.js" type="module" />
		</div>
	),
	options: { bootstrapScripts: [ '/a.js' ], bootstrapModules: [ '/m.js' ] },
} );
