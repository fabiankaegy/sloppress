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
} );
