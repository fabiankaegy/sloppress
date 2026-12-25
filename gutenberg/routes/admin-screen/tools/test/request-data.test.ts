import { postAjax } from '@wordpress/routes-admin-app';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { PrivacyRequest } from '../../types';
import { runTask } from '../request-data';

vi.mock( '@wordpress/routes-admin-app', () => ( { postAjax: vi.fn() } ) );

const request = { nonce: 'abc', count: 2 } as PrivacyRequest;

const answer = ( ...answers: object[] ) =>
	answers.forEach( ( data ) =>
		vi
			.mocked( postAjax )
			.mockResolvedValueOnce( JSON.stringify( { success: true, data } ) )
	);

beforeEach( () => {
	vi.mocked( postAjax ).mockReset();
} );

describe( 'runTask', () => {
	it( 'asks every exporter for all of its pages', async () => {
		answer(
			{ done: false },
			{ done: true },
			{ done: true, url: 'https://example.org/data.zip' }
		);
		const onProgress = vi.fn();
		const outcome = await runTask( '7', request, 'download', onProgress );
		expect( outcome.url ).toBe( 'https://example.org/data.zip' );
		expect(
			vi
				.mocked( postAjax )
				.mock.calls.map( ( [ data ]: any ) => [
					data.exporter,
					data.page,
					data.sendAsEmail,
				] )
		).toEqual( [
			[ 1, 1, 'false' ],
			[ 1, 2, 'false' ],
			[ 2, 1, 'false' ],
		] );
		expect( onProgress.mock.calls ).toEqual( [ [ 0.5 ], [ 1 ] ] );
	} );

	it( 'says when there is no file', async () => {
		answer( { done: true }, { done: true } );
		await expect(
			runTask( '7', request, 'download', vi.fn() )
		).rejects.toThrow( 'No personal data export file was generated.' );
	} );

	it( 'says what an eraser kept', async () => {
		answer(
			{ done: true, items_removed: true, messages: [] },
			{ done: true, items_retained: true, messages: [ 'Invoices.' ] }
		);
		await expect(
			runTask( '7', request, 'erase', vi.fn() )
		).resolves.toMatchObject( {
			intent: 'warning',
			details: [ 'Invoices.' ],
		} );
	} );

	it( 'stops with the reason of the server', async () => {
		vi.mocked( postAjax ).mockResolvedValueOnce(
			JSON.stringify( { success: false, data: 'Invalid request ID.' } )
		);
		await expect(
			runTask( '7', request, 'erase', vi.fn() )
		).rejects.toThrow( 'Invalid request ID.' );
		expect( postAjax ).toHaveBeenCalledTimes( 1 );
	} );
} );
