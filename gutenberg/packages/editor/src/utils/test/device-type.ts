import { describe, expect, it } from 'vitest';
import {
	getCanvasWidthByDeviceType,
	getDevices,
	getDeviceTypeByCanvasWidth,
} from '../device-type';

describe( 'device type utilities', () => {
	it( 'classifies widths using default viewport breakpoints when viewport settings are not provided', () => {
		expect( getDeviceTypeByCanvasWidth( 480 ) ).toBe( 'Mobile' );
		expect( getDeviceTypeByCanvasWidth( 481 ) ).toBe( 'Tablet' );
		expect( getDeviceTypeByCanvasWidth( 782 ) ).toBe( 'Tablet' );
		expect( getDeviceTypeByCanvasWidth( 783 ) ).toBe( 'Desktop' );
		expect( getDeviceTypeByCanvasWidth( undefined ) ).toBe( 'Desktop' );
	} );

	it( 'places default device preview widths one pixel inside their breakpoints', () => {
		expect( getCanvasWidthByDeviceType( 'Mobile' ) ).toBe( 479 );
		expect( getCanvasWidthByDeviceType( 'Tablet' ) ).toBe( 781 );
		expect( getCanvasWidthByDeviceType( 'Desktop' ) ).toBeUndefined();
	} );

	it( 'keeps a tablet preview inside a tablet range narrower than one pixel', () => {
		const viewportSettings = {
			mobile: '480px',
			tablet: '480.5px',
		};
		const previewWidth = getCanvasWidthByDeviceType(
			'Tablet',
			viewportSettings
		);

		expect( previewWidth ).toBe( 480.25 );
		expect(
			getDeviceTypeByCanvasWidth( previewWidth, viewportSettings )
		).toBe( 'Tablet' );
	} );

	it( 'classifies widths using default viewport breakpoints when viewport settings are empty', () => {
		expect( getDeviceTypeByCanvasWidth( '480px', {} ) ).toBe( 'Mobile' );
		expect( getDeviceTypeByCanvasWidth( 782, {} ) ).toBe( 'Tablet' );
	} );

	it( 'uses custom pixel viewport breakpoints', () => {
		const viewportSettings = {
			mobile: '640px',
			tablet: '1024px',
		};

		expect( getCanvasWidthByDeviceType( 'Mobile', viewportSettings ) ).toBe(
			639
		);
		expect( getCanvasWidthByDeviceType( 'Tablet', viewportSettings ) ).toBe(
			1023
		);

		expect( getDeviceTypeByCanvasWidth( 640, viewportSettings ) ).toBe(
			'Mobile'
		);
		expect( getDeviceTypeByCanvasWidth( 800, viewportSettings ) ).toBe(
			'Tablet'
		);
		expect( getDeviceTypeByCanvasWidth( 1200, viewportSettings ) ).toBe(
			'Desktop'
		);
	} );

	it( 'supports non-pixel viewport breakpoints', () => {
		const viewportSettings = {
			mobile: '40rem',
			tablet: '64rem',
		};

		expect( getCanvasWidthByDeviceType( 'Tablet', viewportSettings ) ).toBe(
			1023
		);
		expect( getDeviceTypeByCanvasWidth( 640, viewportSettings ) ).toBe(
			'Mobile'
		);
		expect( getDeviceTypeByCanvasWidth( 800, viewportSettings ) ).toBe(
			'Tablet'
		);
	} );

	it( 'uses the tablet device type for a single tablet breakpoint', () => {
		const viewportSettings = {
			tablet: '64rem',
		};

		expect( getCanvasWidthByDeviceType( 'Mobile', viewportSettings ) ).toBe(
			undefined
		);
		expect( getCanvasWidthByDeviceType( 'Tablet', viewportSettings ) ).toBe(
			1023
		);
		expect( getDeviceTypeByCanvasWidth( 800, viewportSettings ) ).toBe(
			'Tablet'
		);
		expect( getDeviceTypeByCanvasWidth( 1200, viewportSettings ) ).toBe(
			'Desktop'
		);
	} );

	it( 'omits tablet when its breakpoint is not larger than mobile', () => {
		const viewportSettings = {
			mobile: '64rem',
			tablet: '40rem',
		};

		expect( getCanvasWidthByDeviceType( 'Mobile', viewportSettings ) ).toBe(
			1023
		);
		expect( getCanvasWidthByDeviceType( 'Tablet', viewportSettings ) ).toBe(
			undefined
		);
		expect( getDeviceTypeByCanvasWidth( 800, viewportSettings ) ).toBe(
			'Mobile'
		);
		expect( getDeviceTypeByCanvasWidth( 1200, viewportSettings ) ).toBe(
			'Desktop'
		);
	} );

	it( 'has the screen sizes of the theme', () => {
		const settings = {
			mobile: '480px',
			foldable: { label: 'Open foldable', max: '720px' },
			tablet: '1024px',
			wide: { min: '1600px' },
		};
		expect(
			getDevices( settings ).map(
				( { type, label, viewportState, range } ) => [
					type,
					label,
					viewportState,
					range,
				]
			)
		).toEqual( [
			[ 'wide', 'Wide', '@wide', 'From 1600 px' ],
			[ 'Desktop', 'Desktop', 'default', '1025 to 1599 px' ],
			[ 'Tablet', 'Tablet', '@tablet', '721 to 1024 px' ],
			[ 'foldable', 'Open foldable', '@foldable', '481 to 720 px' ],
			[ 'Mobile', 'Mobile', '@mobile', 'Up to 480 px' ],
		] );
		// The canvas of a size is in it.
		for ( const [ type, width ] of [
			[ 'foldable', 719 ],
			[ 'Tablet', 1023 ],
			[ 'wide', 1601 ],
		] as const ) {
			expect( getCanvasWidthByDeviceType( type, settings ) ).toBe(
				width
			);
			expect( getDeviceTypeByCanvasWidth( width, settings ) ).toBe(
				type
			);
		}
		expect( getDeviceTypeByCanvasWidth( 1599, settings ) ).toBe(
			'Desktop'
		);
		expect( getDeviceTypeByCanvasWidth( 1600, settings ) ).toBe( 'wide' );
	} );
} );
