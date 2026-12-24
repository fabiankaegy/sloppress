import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

type Module = typeof import( '../screen-scripts' );

const APP = '<div id="wp-admin-app"></div>';

describe( 'the scripts of a screen', () => {
	let scripts: Module;
	let calls: unknown[];

	/**
	 * Returns a screen.
	 *
	 * @param file    The file of the admin.
	 * @param html    The HTML of its document. `APP` is the content.
	 * @param isDrawn Whether there is no markup of the classic screen.
	 */
	const getScreen = ( file: string, html: string, isDrawn = false ) => {
		const source = new DOMParser().parseFromString( html, 'text/html' );
		return {
			file,
			isDrawn,
			scripts: scripts.getScripts(
				source,
				source.getElementById( 'wp-admin-app' )!
			),
		};
	};

	const run = ( screen: ReturnType< typeof getScreen > ) =>
		scripts.runScripts( screen, () => true );

	/**
	 * A file of a plugin, which adds a call.
	 * @param id
	 */
	const getFile = ( id: string ) =>
		`<script id="${ id }-js" src="data:text/javascript,testCalls.push('${ id }')"></script>`;

	/**
	 * Makes a script one that all screens have.
	 *
	 * @param html The script.
	 */
	const addToAllScreens = ( html: string ) =>
		[ '/a.php', '/b.php', '/c.php' ].forEach( ( file ) =>
			scripts.rememberScripts( getScreen( file, html + APP ) )
		);

	beforeEach( async () => {
		vi.resetModules();
		scripts = await import( '../screen-scripts' );
		calls = [];
		( window as any ).testCalls = calls;
	} );

	afterEach( () => {
		document
			.querySelectorAll( '[id^="test"], script:not([id], [src])' )
			.forEach( ( element ) => element.remove() );
		localStorage.clear();
		delete ( window as any ).testCalls;
		delete window.wpAdminAppListeners;
	} );

	it( 'run in the order of the document, with those in its content', async () => {
		document.body.insertAdjacentHTML(
			'beforeend',
			`<div id="test-content" class="admin-app__server-html"><p>Before<script>testCalls.push( document.currentScript.parentElement.textContent.slice( 0, 6 ) );</script></p></div>`
		);
		const start = vi.fn( () => calls.push( 'start' ) );
		window.wpAdminAppListeners = {
			start,
			release: vi.fn(),
			isLibrary: () => false,
			canRepeat: () => false,
		};

		await run(
			getScreen(
				'/test.php',
				`<script id="test-js-extra">testCalls.push( "data" );</script>${ getFile(
					'test'
				) }<script id="test-js-after">testCalls.push( "after" );</script>
				${ APP }
				<script>testCalls.push( "footer" );</script>
				<script type="text/html" id="test-tmpl"><b>{{ data.name }}</b></script>`
			)
		);

		expect( calls ).toEqual( [
			'data',
			'test',
			'after',
			'Before',
			'footer',
			'start',
		] );
		expect( document.getElementById( 'test-tmpl' )?.innerHTML ).toBe(
			'<b>{{ data.name }}</b>'
		);
	} );

	it( 'run again when the screen opens again, without their listeners', async () => {
		const code = '<script id="test-inline">testCalls.push( "x" );</script>';
		const screen = getScreen( '/test.php', APP + code );
		const release = vi.fn();
		window.wpAdminAppListeners = {
			start: vi.fn(),
			release,
			isLibrary: () => false,
			canRepeat: () => false,
		};

		await run( screen );
		scripts.releaseScripts( screen );
		await run( screen );

		expect( calls ).toEqual( [ 'x', 'x' ] );
		const isDone = release.mock.calls[ 0 ][ 0 ];
		expect( isDone( screen.scripts.after[ 0 ] ) ).toBe( true );
		expect( isDone( document.scripts[ 0 ] ) ).toBe( false );
	} );

	it( 'run again when they declare a constant, which can only exist once', async () => {
		const code =
			'<script id="test-const">const testRows = "x"; testCalls.push( testRows );</script>' +
			'<script>\nlet testCount = 1;\ntestCalls.push( testCount );</script>';
		const screen = getScreen( '/test.php', APP + code );
		window.wpAdminAppListeners = {
			start: () => {},
			release: () => {},
			isLibrary: () => false,
			canRepeat: () => false,
		};

		await run( screen );
		scripts.releaseScripts( screen );
		await run( screen );
		scripts.releaseScripts( screen );
		await run( screen );

		expect( calls ).toEqual( [ 'x', 1, 'x', 1, 'x', 1 ] );
		delete window.wpAdminAppListeners;
	} );

	it( 'run once when all screens have them, but with new data', async () => {
		const html = `<script id="test-js-extra">testCalls.push( "data" );</script>
			<script>testCalls.push( "a", 1 );</script>`;
		addToAllScreens( html );
		const screen = getScreen( '/a.php', html + APP );
		await run( screen );
		scripts.releaseScripts( screen );
		await run(
			getScreen(
				'/b.php',
				html
					.replace( '"data"', '"new"' )
					.replace( '"a", 1', '"b", 2' ) + APP
			)
		);

		expect( calls ).toEqual( [ 'data', 'a', 1, 'new' ] );
	} );

	it( 'set up a library of WordPress once, because it stays on the page', async () => {
		const file = `<script id="test-js" src="data:text/javascript,testCalls.push('lib')///wp-includes/js/dist/"></script>`;
		const after =
			'<script id="test-js-after">testCalls.push( "set up" );</script>';
		const screen = getScreen( '/test.php', file + after + APP );
		await run( screen );
		scripts.releaseScripts( screen );
		await run( screen );
		expect( calls ).toEqual( [ 'lib', 'set up' ] );

		// A plugin can add something to it for one screen.
		await run(
			getScreen(
				'/other.php',
				file + after.replace( 'push', 'unshift' ) + APP
			)
		);
		expect( calls ).toEqual( [ 'set up', 'lib', 'set up' ] );
	} );

	it( 'need a page load to run the file of a plugin again', async () => {
		const screen = getScreen( '/test.php', getFile( 'test' ) + APP );
		const other = getScreen( '/a.php', APP );
		addToAllScreens( getFile( 'test-everywhere' ) );
		scripts.rememberScripts( screen );

		expect( scripts.findBlockingScript( screen, other ) ).toBeUndefined();
		await run( screen );
		expect( scripts.findBlockingScript( other, screen ) ).toBeUndefined();
		// The next one has the same script.
		expect( scripts.findBlockingScript( screen, screen ) ).toContain(
			'data:'
		);
		scripts.releaseScripts( screen );
		expect( scripts.findBlockingScript( screen, other ) ).toContain(
			'data:'
		);
	} );

	it( 'run the file of a plugin once when it only defines something', async () => {
		const users = getScreen( '/users.php', getFile( 'test-lib' ) + APP );
		const comments = getScreen(
			'/edit-comments.php',
			getFile( 'test-lib' ) + APP
		);
		addToAllScreens( '' );
		window.wpAdminAppListeners = {
			release: () => {},
			start: () => {},
			isLibrary: ( { id } ) => id === 'test-lib-js',
			canRepeat: () => false,
		};
		await run( users );
		expect( scripts.findBlockingScript( comments, users ) ).toBeUndefined();
		scripts.releaseScripts( users );
		await run( comments );
		expect( calls ).toEqual( [ 'test-lib' ] );
		delete window.wpAdminAppListeners;
	} );

	it( 'run the file of a plugin again when the app can remove what it did', async () => {
		const screen = getScreen( '/term.php', getFile( 'test-form' ) + APP );
		const list = getScreen( '/edit-tags.php', APP );
		addToAllScreens( '' );
		window.wpAdminAppListeners = {
			release: vi.fn(),
			start: () => {},
			isLibrary: () => false,
			canRepeat: ( { id } ) => id === 'test-form-js',
		};
		await run( screen );
		expect( scripts.findBlockingScript( screen, screen ) ).toBeUndefined();
		scripts.releaseScripts( screen, list );
		await run( list );
		expect( scripts.findBlockingScript( screen, list ) ).toBeUndefined();
		scripts.releaseScripts( list, screen );
		await run( screen );
		expect( calls ).toEqual( [ 'test-form', 'test-form' ] );
		delete window.wpAdminAppListeners;
	} );

	it( 'can stay on the page between lists that the app draws', async () => {
		const html = getFile( 'test-list' ) + APP;
		const users = getScreen( '/users.php', html, true );
		const comments = getScreen( '/edit-comments.php', html, true );

		await run( users );
		expect( scripts.findBlockingScript( comments, users ) ).toBeUndefined();
		scripts.releaseScripts( users );
		await run( comments );
		expect( calls ).toEqual( [ 'test-list' ] );
	} );

	it( 'can stay on the page when another screen was open before such a list', async () => {
		const html = getFile( 'test-list' ) + APP;
		const posts = getScreen( '/edit.php', html, true );
		const settings = getScreen( '/options-general.php', APP );
		const terms = getScreen( '/edit-tags.php', html );

		await run( posts );
		expect( scripts.findBlockingScript( settings, posts ) ).toBeUndefined();
		scripts.releaseScripts( posts );
		await run( settings );

		expect( scripts.findBlockingScript( posts, settings ) ).toBeUndefined();
		scripts.releaseScripts( settings );
		await run( posts );
		expect( calls ).toEqual( [ 'test-list' ] );

		// This one has it as well, and takes it away when it closes.
		expect( scripts.findBlockingScript( posts, terms ) ).toContain(
			'data:'
		);
	} );
} );
