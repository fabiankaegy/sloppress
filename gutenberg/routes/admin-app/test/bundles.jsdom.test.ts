import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { loadBundle, registerBundle } from '../bundles';

const Screen = () => null;

describe( 'loadBundle', () => {
	let readyState: DocumentReadyState;

	beforeEach( () => {
		vi.useFakeTimers();
		vi.spyOn( document, 'readyState', 'get' ).mockImplementation(
			() => readyState
		);
		// PHP describes no scripts that are in the page already.
		( window as any ).wpAdminAppBundles = {};
	} );

	afterEach( () => {
		vi.useRealTimers();
		vi.restoreAllMocks();
		document.head.innerHTML = '';
		delete document.documentElement.dataset.order;
		delete document.documentElement.dataset.depReady;
	} );

	it( 'waits for a script that is in the page', async () => {
		readyState = 'loading';
		const bundle = loadBundle( 'later' );
		registerBundle( 'later', Screen );
		await expect( bundle ).resolves.toBe( Screen );
	} );

	it( 'fails when the page has loaded without a script that is in it', async () => {
		readyState = 'loading';
		const bundle = loadBundle( 'broken' );
		window.dispatchEvent( new Event( 'load' ) );
		await expect( bundle ).rejects.toThrow( 'broken' );
	} );

	it( 'fails when someone comes back to such a screen', async () => {
		readyState = 'complete';
		const bundle = loadBundle( 'broken' );
		vi.advanceTimersByTime( 5000 );
		await expect( bundle ).rejects.toThrow( 'broken' );
	} );

	it( 'preloads bundle scripts in parallel but runs each inline before after earlier scripts finish', async () => {
		readyState = 'complete';
		document.documentElement.dataset.order = '';
		const pushOrder = ( step: string ) => {
			document.documentElement.dataset.order = [
				document.documentElement.dataset.order,
				step,
			]
				.filter( Boolean )
				.join( ',' );
		};
		const getOrder = () =>
			( document.documentElement.dataset.order ?? '' )
				.split( ',' )
				.filter( Boolean );

		( window as any ).wpAdminAppBundles = {
			'with-plugin': [
				{
					id: 'example-dep',
					src: 'https://example.test/example-dep.js',
					before: 'document.documentElement.dataset.order += ",dep-before";',
					after: 'document.documentElement.dataset.depReady = "1"; document.documentElement.dataset.order += ",dep-after";',
				},
				{
					id: 'example-plugin',
					src: 'https://example.test/example-plugin.js',
					before: 'document.documentElement.dataset.order += ",plugin-before:" + (document.documentElement.dataset.depReady === "1");',
					after: 'document.documentElement.dataset.order += ",plugin-after";',
				},
			],
		};

		const bundlePromise = loadBundle( 'with-plugin' );

		// Both scripts are preloaded in parallel right away, before the first finishes.
		const preloads = Array.from(
			document.head.querySelectorAll< HTMLLinkElement >(
				'link[rel="preload"][as="script"]'
			)
		).map( ( link ) => link.href );
		expect( preloads ).toEqual( [
			'https://example.test/example-dep.js',
			'https://example.test/example-plugin.js',
		] );

		// Only the dependency script and its `before` code have been injected so far.
		const depScript = document.getElementById(
			'example-dep-js'
		) as HTMLScriptElement;
		expect( depScript ).not.toBeNull();
		expect( document.getElementById( 'example-plugin-js' ) ).toBeNull();
		expect( getOrder() ).toEqual( [ 'dep-before' ] );

		// Finish loading the dependency script.
		pushOrder( 'dep-script' );
		depScript.onload?.( new Event( 'load' ) );
		await Promise.resolve();

		// Now the dependent plugin's `before` code has run after `dep-after`.
		const pluginScript = document.getElementById(
			'example-plugin-js'
		) as HTMLScriptElement;
		expect( pluginScript ).not.toBeNull();
		expect( getOrder() ).toEqual( [
			'dep-before',
			'dep-script',
			'dep-after',
			'plugin-before:true',
		] );

		// Finish loading the plugin script and register the bundle.
		pushOrder( 'plugin-script' );
		registerBundle( 'with-plugin', Screen );
		pluginScript.onload?.( new Event( 'load' ) );

		await expect( bundlePromise ).resolves.toBe( Screen );
		expect( getOrder() ).toEqual( [
			'dep-before',
			'dep-script',
			'dep-after',
			'plugin-before:true',
			'plugin-script',
			'plugin-after',
		] );
	} );
} );
