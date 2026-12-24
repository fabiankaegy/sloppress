import apiFetch from '@wordpress/api-fetch';
import { fetchAdmin, postAjax } from '@wordpress/routes-admin-app';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { countResults, isResult, runTest, storeResults } from '../health-tests';
import type { HealthResult, HealthTest } from '../types';

vi.mock( '@wordpress/api-fetch', () => ( { default: vi.fn() } ) );
vi.mock( '@wordpress/routes-admin-app', () => ( {
	RequestError: class extends Error {},
	fetchAdmin: vi.fn(),
	postAjax: vi.fn(),
} ) );

const result: HealthResult = {
	test: 'acme',
	status: 'good',
	label: 'Acme works',
	description: '<p>Well done.</p>',
};

const test: HealthTest = {
	id: 'acme',
	label: 'Acme <b>speed</b>',
	test: 'acme_speed_test',
	hasRest: false,
	headers: {},
	lastStatus: null,
};

const answer = ( data: unknown, ok = true ) =>
	vi
		.mocked( fetchAdmin )
		.mockResolvedValue( { ok, json: async () => data } as Response );

beforeEach( () => {
	vi.clearAllMocks();
	document.body.innerHTML = '';
	delete ( window as any ).wp;
} );

describe( 'isResult', () => {
	it( 'only accepts what WordPress can show', () => {
		expect( isResult( result ) ).toBe( true );
		for ( const invalid of [
			null,
			'text',
			{ ...result, status: 'unknown' },
			{ ...result, test: ' ' },
			{ ...result, label: undefined },
		] ) {
			expect( isResult( invalid ) ).toBe( false );
		}
	} );
} );

describe( 'runTest', () => {
	it( 'uses the ajax action of the test', async () => {
		answer( { success: true, data: result } );
		await expect( runTest( test, 'abc' ) ).resolves.toEqual( {
			result,
			isStored: true,
		} );
		const { body } = vi.mocked( fetchAdmin ).mock.calls[ 0 ][ 1 ]!;
		expect( String( body ) ).toBe(
			'action=health-check-acme-speed_test&_wpnonce=abc'
		);
	} );

	it( 'uses the REST API', async () => {
		vi.mocked( apiFetch ).mockResolvedValue( result );
		await runTest(
			{
				...test,
				hasRest: true,
				test: 'https://example.org/?rest_route=/acme',
				headers: { Authorization: 'x' },
			},
			'abc'
		);
		expect( apiFetch ).toHaveBeenCalledWith( {
			url: 'https://example.org/?rest_route=%2Facme&_locale=user',
			headers: { Authorization: 'x' },
		} );
	} );

	it( 'says when a test did not run, without its HTML', async () => {
		answer( { message: 'Acme <i>sleeps</i>' }, false );
		const outcome = await runTest( test, 'abc' );
		expect( outcome ).toMatchObject( {
			isStored: false,
			result: { status: 'recommended', test: 'unavailable-acme' },
		} );
		expect( outcome!.result.description ).toBe(
			'<p>Acme &lt;b&gt;speed&lt;/b&gt;</p><p>Acme &lt;i&gt;sleeps&lt;/i&gt;</p>'
		);
	} );

	it( 'lets plugins change a result, and drops an invalid one', async () => {
		answer( { success: true, data: result } );
		const applyFilters = vi.fn( ( name, value ) => ( {
			...value,
			status: 'critical',
		} ) );
		( window as any ).wp = { hooks: { applyFilters } };
		const outcome = await runTest( test, 'abc' );
		expect( outcome!.result.status ).toBe( 'critical' );
		expect( applyFilters ).toHaveBeenCalledWith(
			'site_status_test_result',
			result
		);
		applyFilters.mockReturnValue( null as any );
		await expect( runTest( test, 'abc' ) ).resolves.toBeNull();
	} );
} );

describe( 'storeResults', () => {
	it( 'stores them, and changes the number in the menu', async () => {
		document.body.innerHTML =
			'<ul id="adminmenu"><li class="site-health-counter count-0"><span class="count">0</span></li></ul>';
		const results: HealthResult[] = [
			result,
			{ ...result, test: 'b', status: 'critical' },
		];
		expect( countResults( results ) ).toEqual( {
			critical: 1,
			recommended: 0,
			good: 1,
		} );
		await storeResults( results, 'abc' );
		expect( postAjax ).toHaveBeenCalledWith(
			expect.objectContaining( {
				'counts[critical]': 1,
				results: '{"acme":{"status":"good"},"b":{"status":"critical"}}',
			} )
		);
		const counter = document.querySelector( '.site-health-counter' )!;
		expect( counter ).toHaveTextContent( '1' );
		expect( counter ).not.toHaveClass( 'count-0' );
	} );
} );
