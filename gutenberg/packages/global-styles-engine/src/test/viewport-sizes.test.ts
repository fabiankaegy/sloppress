import { describe, expect, it } from 'vitest';
import {
	getContainerSizes,
	getQueryUpTo,
	getResponsiveMediaQueries,
	getViewportSizes,
} from '../utils/viewport-sizes';

const getQueries = ( settings?: any ) =>
	Object.fromEntries(
		getViewportSizes( settings ).map( ( { name, query } ) => [
			name,
			query,
		] )
	);

// The same cases as on the server, in `viewportSizes.php`.
describe( 'getViewportSizes', () => {
	it( 'has the same sizes as before without others', () => {
		expect( getQueries() ).toEqual( {
			mobile: '(width <= 480px)',
			tablet: '(480px < width <= 782px)',
			desktop: '(width > 782px)',
		} );
	} );

	it( 'gives each width to one size', () => {
		expect(
			getQueries( {
				huge: { min: '2400px' },
				wide: { min: '100rem' },
				tablet: '1024px',
				foldable: { max: '45em' },
				mobile: '480px',
			} )
		).toEqual( {
			mobile: '(width <= 480px)',
			foldable: '(480px < width <= 45em)',
			tablet: '(45em < width <= 1024px)',
			desktop: '(1024px < width < 100rem)',
			wide: '(100rem <= width < 2400px)',
			huge: '(width >= 2400px)',
		} );
	} );

	it( 'leaves out sizes that cannot work', () => {
		expect(
			Object.keys(
				getQueries( {
					Wide: { min: '1600px' },
					desktop: { min: '1600px' },
					both: { min: '1600px', max: '1800px' },
					text: '1600px',
					unit: { min: '100vw' },
					small: { min: '600px' },
					same: { max: '480px' },
					none: {},
				} )
			)
		).toEqual( [ 'mobile', 'tablet', 'desktop' ] );
	} );

	it( 'has labels, and media queries for styles', () => {
		const settings = {
			'extra-large': { min: '1600px' },
			fold: { label: ' Open foldable ', max: '720px' },
		};
		expect(
			getViewportSizes( settings ).map( ( { label } ) => label )
		).toEqual( [
			'Mobile',
			'Open foldable',
			'Tablet',
			'Desktop',
			'Extra large',
		] );
		expect( Object.keys( getResponsiveMediaQueries( settings ) ) ).toEqual(
			[ '@mobile', '@fold', '@tablet', '@extra-large' ]
		);
	} );
} );

describe( 'getContainerSizes', () => {
	const settings = {
		narrow: { max: '480px', container: true },
		roomy: { min: '900px', container: true },
		less: { min: '300px', container: true },
		wide: { min: '1600px' },
	};

	it( 'has only the sizes of the space of a block', () => {
		expect(
			getContainerSizes( settings ).map( ( { name } ) => name )
		).toEqual( [ 'narrow', 'roomy' ] );
		expect(
			getViewportSizes( settings ).map( ( { name } ) => name )
		).toEqual( [ 'mobile', 'tablet', 'desktop', 'wide' ] );
		expect( getContainerSizes() ).toEqual( [] );
	} );

	it( 'has container queries', () => {
		expect( getResponsiveMediaQueries( settings ) ).toMatchObject( {
			'@narrow': '@container wp-space (width <= 480px)',
			'@roomy': '@container wp-space (width >= 900px)',
		} );
	} );
} );

describe( 'getQueryUpTo', () => {
	it( 'has the size and all smaller ones', () => {
		const settings = {
			tablet: '1024px',
			wide: { min: '1600px' },
			narrow: { max: '30rem', container: true },
		};
		expect( getQueryUpTo( settings, '@tablet' ) ).toBe(
			'@media (width <= 1024px)'
		);
		expect( getQueryUpTo( {}, '@mobile' ) ).toBe(
			'@media (width <= 480px)'
		);
		expect( getQueryUpTo( settings, '@narrow' ) ).toBe(
			'@container wp-space (width <= 30rem)'
		);
		expect( getQueryUpTo( settings, '@wide' ) ).toBeUndefined();
		expect( getQueryUpTo( settings, '@gone' ) ).toBeUndefined();
	} );
} );
