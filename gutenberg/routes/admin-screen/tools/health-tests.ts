import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import {
	fetchAdmin,
	postAjax,
	RequestError,
} from '@wordpress/routes-admin-app';
import type { HealthResult, HealthStatus, HealthTest } from './types';

export const STATUSES: HealthStatus[] = [ 'critical', 'recommended', 'good' ];

export type HealthCounts = Record< HealthStatus, number >;

/**
 * Checks the result of a test. Plugins can return anything, and WordPress stores nothing when
 * one of the results is not valid.
 *
 * @param result What the test returned.
 */
export const isResult = ( result: any ): result is HealthResult =>
	STATUSES.includes( result?.status ) &&
	typeof result.test === 'string' &&
	result.test.trim() !== '' &&
	typeof result.label === 'string' &&
	typeof result.description === 'string';

const filterResult = ( result: unknown ): unknown => {
	const hooks = ( window as any ).wp?.hooks;
	// This filter is documented in `wp-admin/includes/class-wp-site-health.php`.
	return hooks
		? hooks.applyFilters( 'site_status_test_result', result )
		: result;
};

const escapeHtml = ( text: string ) => {
	const element = document.createElement( 'p' );
	element.textContent = text;
	return element.innerHTML;
};

async function requestResult(
	{ test, hasRest, headers }: HealthTest,
	nonce: string
): Promise< unknown > {
	if ( hasRest ) {
		const url = new URL( test, window.location.href );
		url.searchParams.set( '_locale', 'user' );
		return apiFetch( { url: url.href, headers } );
	}
	const response = await fetchAdmin(
		( window as { ajaxurl?: string } ).ajaxurl ?? 'admin-ajax.php',
		{
			method: 'POST',
			body: new URLSearchParams( {
				// The script of WordPress only replaces the first one, too.
				action: `health-check-${ test.replace( '_', '-' ) }`,
				_wpnonce: nonce,
			} ),
		}
	);
	const answer = await response.json();
	if ( ! response.ok ) {
		throw answer;
	}
	return answer.data;
}

/**
 * Runs a test.
 *
 * @param test  The test.
 * @param nonce The nonce for the tests that have an ajax action.
 * @return The result, or null when it is not valid. `isStored` is false when the test did not run.
 */
export async function runTest(
	test: HealthTest,
	nonce: string
): Promise< { result: HealthResult; isStored: boolean } | null > {
	let result: unknown;
	let isStored = true;
	try {
		result = await requestResult( test, nonce );
	} catch ( error ) {
		if ( ! window.navigator.onLine || error instanceof RequestError ) {
			throw error;
		}
		isStored = false;
		const reason =
			( error as { message?: string } | undefined )?.message ||
			__( 'No details available' );
		result = {
			test: `unavailable-${ test.id }`,
			status: 'recommended',
			label: __( 'A test is unavailable' ),
			badge: { color: 'red', label: __( 'Unavailable' ) },
			description: `<p>${ escapeHtml( test.label ) }</p><p>${ escapeHtml( reason ) }</p>`,
		};
	}
	const filtered = filterResult( result );
	return isResult( filtered ) ? { result: filtered, isStored } : null;
}

export const countResults = (
	results: { status: HealthStatus }[]
): HealthCounts =>
	results.reduce(
		( counts, { status } ) => ( {
			...counts,
			[ status ]: counts[ status ] + 1,
		} ),
		{ critical: 0, recommended: 0, good: 0 }
	);

/**
 * Stores the results, for the dashboard and for the next time.
 *
 * @param results The results.
 * @param nonce   The nonce.
 */
export async function storeResults( results: HealthResult[], nonce: string ) {
	const counts = countResults( results );
	await postAjax( {
		action: 'health-check-site-status-result',
		_wpnonce: nonce,
		'counts[good]': counts.good,
		'counts[recommended]': counts.recommended,
		'counts[critical]': counts.critical,
		results: JSON.stringify(
			Object.fromEntries(
				results.map( ( { test, status } ) => [ test, { status } ] )
			)
		),
	} );

	// The number in the admin menu.
	const counter = document.querySelector( '#adminmenu .site-health-counter' );
	counter?.classList.toggle( 'count-0', ! counts.critical );
	const count = counter?.querySelector( '.count' );
	if ( count ) {
		count.textContent = String( counts.critical );
	}
}
