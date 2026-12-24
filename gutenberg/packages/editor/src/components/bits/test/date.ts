import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { getSettings, setSettings } from '@wordpress/date';
import { formatBitDate } from '../date';

describe( 'formatBitDate', () => {
	const settings = getSettings();

	beforeEach( () => {
		vi.useFakeTimers( { now: new Date( '2026-03-03T12:00:00Z' ) } );
		setSettings( {
			...settings,
			formats: { ...settings.formats, date: 'F j, Y' },
			timezone: { offset: 0, offsetFormatted: '0', string: '', abbr: '' },
		} );
	} );

	afterEach( () => {
		vi.useRealTimers();
		setSettings( settings );
	} );

	it( 'uses the format, or the one of the site', () => {
		expect( formatBitDate( '2026-03-03T10:00:00', 'M j' ) ).toBe( 'Mar 3' );
		expect( formatBitDate( '2026-03-03', '' ) ).toBe( 'March 3, 2026' );
	} );

	// The same words as `human_time_diff()`.
	it.each( [
		[ '2026-03-03T12:00:00', '1 second ago' ],
		[ '2026-03-03T11:58:20', '2 minutes ago' ],
		[ '2026-03-03T09:00:00', '3 hours ago' ],
		[ '2026-02-17T12:00:00', '2 weeks ago' ],
		[ '2026-04-03T12:00:00', '1 month from now' ],
		[ '2024-03-03T12:00:00', '2 years ago' ],
		[ '2026-03-03', 'today' ],
		[ '2026-03-02', '1 day ago' ],
		[ '2026-03-05', '2 days from now' ],
	] )( 'writes %s as "%s"', ( date, expected ) => {
		expect( formatBitDate( date, 'human-diff' ) ).toBe( expected );
	} );

	it( 'reads other formats than ISO', () => {
		expect( formatBitDate( '20260303', 'M j' ) ).toBe( 'Mar 3' );
		expect( formatBitDate( 'March 3, 2026 12:00 GMT', 'M j' ) ).toBe(
			'Mar 3'
		);
	} );

	it( 'returns null for what is not a date', () => {
		expect( formatBitDate( 'soon' ) ).toBeNull();
	} );
} );
