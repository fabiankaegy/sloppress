import { describe, expect, it, vi } from 'vitest';
import { renderHook } from '@testing-library/react';
import useBlockVisibility from '../use-block-visibility';

describe( 'useBlockVisibility', () => {
	// Gives the window a width, and answers media queries for it.
	const setupWidth = ( width: number ) => {
		window.matchMedia = vi.fn( ( query: string ) => {
			const toPixels = ( [ , value, unit ]: string[] ) =>
				Number( value ) * ( unit === 'px' ? 1 : 16 );
			const above = query.match( /([\d.]+)(px|rem) <=? width/ );
			const from = query.match( /width >=? ([\d.]+)(px|rem)/ );
			const upTo = query.match( /width <=? ([\d.]+)(px|rem)/ );
			return {
				matches:
					( ! above || width > toPixels( above ) ) &&
					( ! from || width > toPixels( from ) ) &&
					( ! upTo || width <= toPixels( upTo ) ),
				addEventListener: vi.fn(),
				removeEventListener: vi.fn(),
			} as any;
		} );
	};
	const setupViewport = ( {
		isMobileViewport,
		isTabletViewport,
	}: {
		isMobileViewport?: boolean;
		isTabletViewport?: boolean;
	} ) => {
		if ( isMobileViewport ) {
			setupWidth( 400 );
		} else {
			setupWidth( isTabletViewport ? 700 : 1200 );
		}
	};

	describe( 'Device type overrides', () => {
		it( 'should return true when deviceType is Mobile and block is hidden on mobile', () => {
			setupViewport( { isMobileViewport: false } );

			const { result } = renderHook( () =>
				useBlockVisibility( {
					blockVisibility: { viewport: { mobile: false } },
					deviceType: 'mobile',
				} )
			);

			expect( result.current.isBlockCurrentlyHidden ).toBe( true );
		} );

		it( 'should return false when deviceType is Mobile and block is visible on mobile', () => {
			setupViewport( { isMobileViewport: false } );

			const { result } = renderHook( () =>
				useBlockVisibility( {
					blockVisibility: {
						viewport: {
							mobile: true,
							tablet: false,
							desktop: false,
						},
					},
					deviceType: 'mobile',
				} )
			);

			expect( result.current.isBlockCurrentlyHidden ).toBe( false );
		} );

		it( 'should return true when deviceType is Tablet and block is hidden on tablet', () => {
			setupViewport( { isMobileViewport: false } );

			const { result } = renderHook( () =>
				useBlockVisibility( {
					blockVisibility: { viewport: { tablet: false } },
					deviceType: 'tablet',
				} )
			);

			expect( result.current.isBlockCurrentlyHidden ).toBe( true );
		} );

		it( 'should use actual viewport detection when deviceType is Desktop', () => {
			setupViewport( {
				isMobileViewport: false,
				isTabletViewport: false,
			} );

			const { result } = renderHook( () =>
				useBlockVisibility( {
					blockVisibility: { viewport: { desktop: false } },
					deviceType: 'desktop',
				} )
			);

			expect( result.current.isBlockCurrentlyHidden ).toBe( true );
		} );
	} );

	describe( 'Viewport detection with Desktop deviceType', () => {
		it( 'should return true when on mobile viewport and block is hidden on mobile', () => {
			setupViewport( {
				isMobileViewport: true,
				isTabletViewport: false,
			} );

			const { result } = renderHook( () =>
				useBlockVisibility( {
					blockVisibility: { viewport: { mobile: false } },
					deviceType: 'desktop',
				} )
			);

			expect( result.current.isBlockCurrentlyHidden ).toBe( true );
		} );

		it( 'should return false when on mobile viewport and block is visible on mobile', () => {
			setupViewport( {
				isMobileViewport: true,
				isTabletViewport: false,
			} );

			const { result } = renderHook( () =>
				useBlockVisibility( {
					blockVisibility: {
						viewport: {
							mobile: true,
							tablet: false,
							desktop: false,
						},
					},
					deviceType: 'desktop',
				} )
			);

			expect( result.current.isBlockCurrentlyHidden ).toBe( false );
		} );

		it( 'should return true when on tablet viewport and block is hidden on tablet', () => {
			setupViewport( {
				isMobileViewport: false,
				isTabletViewport: true,
			} );

			const { result } = renderHook( () =>
				useBlockVisibility( {
					blockVisibility: { viewport: { tablet: false } },
					deviceType: 'desktop',
				} )
			);

			expect( result.current.isBlockCurrentlyHidden ).toBe( true );
		} );

		it( 'should return false when on tablet viewport and block is visible on tablet', () => {
			setupViewport( {
				isMobileViewport: false,
				isTabletViewport: true,
			} );

			const { result } = renderHook( () =>
				useBlockVisibility( {
					blockVisibility: {
						viewport: {
							mobile: false,
							tablet: true,
							desktop: false,
						},
					},
					deviceType: 'desktop',
				} )
			);

			expect( result.current.isBlockCurrentlyHidden ).toBe( false );
		} );

		it( 'should return true when on desktop viewport and block is hidden on desktop', () => {
			setupViewport( {
				isMobileViewport: false,
				isTabletViewport: false,
			} );

			const { result } = renderHook( () =>
				useBlockVisibility( {
					blockVisibility: { viewport: { desktop: false } },
					deviceType: 'desktop',
				} )
			);

			expect( result.current.isBlockCurrentlyHidden ).toBe( true );
		} );

		it( 'should return false when on desktop viewport and block is visible on desktop', () => {
			setupViewport( {
				isMobileViewport: false,
				isTabletViewport: false,
			} );

			const { result } = renderHook( () =>
				useBlockVisibility( {
					blockVisibility: {
						viewport: {
							mobile: false,
							tablet: false,
							desktop: true,
						},
					},
					deviceType: 'desktop',
				} )
			);

			expect( result.current.isBlockCurrentlyHidden ).toBe( false );
		} );

		it( 'should use custom viewport breakpoints for viewport detection', () => {
			setupViewport( {
				isMobileViewport: false,
				isTabletViewport: true,
			} );

			const { result } = renderHook( () =>
				useBlockVisibility( {
					blockVisibility: { viewport: { tablet: false } },
					deviceType: 'desktop',
					viewportSettings: {
						mobile: '640px',
						tablet: '960px',
					},
				} )
			);

			expect( result.current.currentViewport ).toBe( 'tablet' );
			expect( result.current.isBlockCurrentlyHidden ).toBe( true );
		} );

		it( 'should use tablet viewport detection for a single tablet breakpoint', () => {
			setupViewport( {
				isMobileViewport: false,
				isTabletViewport: true,
			} );

			const { result } = renderHook( () =>
				useBlockVisibility( {
					blockVisibility: { viewport: { tablet: false } },
					deviceType: 'desktop',
					viewportSettings: {
						tablet: '64rem',
					},
				} )
			);

			expect( result.current.currentViewport ).toBe( 'tablet' );
			expect( result.current.isBlockCurrentlyHidden ).toBe( true );
		} );

		it( 'should not use tablet viewport detection when the tablet breakpoint is not larger than mobile', () => {
			setupWidth( 1000 );

			const { result } = renderHook( () =>
				useBlockVisibility( {
					blockVisibility: { viewport: { tablet: false } },
					deviceType: 'desktop',
					viewportSettings: {
						mobile: '960px',
						tablet: '640px',
					},
				} )
			);

			expect( result.current.currentViewport ).toBe( 'desktop' );
			expect( result.current.isBlockCurrentlyHidden ).toBe( false );
		} );
	} );

	describe( 'Screen sizes of the theme', () => {
		const viewportSettings = {
			mobile: '480px',
			foldable: { label: 'Foldable', max: '720px' },
			tablet: '1024px',
			wide: { min: '1600px' },
		};

		it.each( [
			[ 400, 'mobile' ],
			[ 700, 'foldable' ],
			[ 800, 'tablet' ],
			[ 1200, 'desktop' ],
			[ 1700, 'wide' ],
		] )( 'at %d pixels is %s', ( width, name ) => {
			setupWidth( width );
			const { result } = renderHook( () =>
				useBlockVisibility( {
					blockVisibility: { viewport: { [ name ]: false } },
					viewportSettings,
				} )
			);
			expect( result.current.currentViewport ).toBe( name );
			expect( result.current.isBlockCurrentlyHidden ).toBe( true );
		} );

		it( 'takes the size of the preview first', () => {
			setupWidth( 1200 );
			const { result } = renderHook( () =>
				useBlockVisibility( { deviceType: 'wide', viewportSettings } )
			);
			expect( result.current.currentViewport ).toBe( 'wide' );
		} );
	} );

	describe( 'Block visibility (hidden everywhere)', () => {
		it( 'should return true when blockVisibility is false', () => {
			setupViewport( { isMobileViewport: false } );

			const { result } = renderHook( () =>
				useBlockVisibility( {
					blockVisibility: false,
					deviceType: 'desktop',
				} )
			);

			expect( result.current.isBlockCurrentlyHidden ).toBe( true );
		} );

		it( 'should return false when blockVisibility is true and no viewport restrictions', () => {
			setupViewport( { isMobileViewport: false } );

			const { result } = renderHook( () =>
				useBlockVisibility( {
					blockVisibility: true,
					deviceType: 'desktop',
				} )
			);

			expect( result.current.isBlockCurrentlyHidden ).toBe( false );
		} );

		it( 'should return false when blockVisibility is undefined', () => {
			setupViewport( { isMobileViewport: false } );

			const { result } = renderHook( () =>
				useBlockVisibility( {
					blockVisibility: undefined,
					deviceType: 'desktop',
				} )
			);

			expect( result.current.isBlockCurrentlyHidden ).toBe( false );
		} );

		it( 'should return true when blockVisibility is false regardless of viewport settings', () => {
			setupViewport( { isMobileViewport: false } );

			const { result } = renderHook( () =>
				useBlockVisibility( {
					blockVisibility: false,
					deviceType: 'desktop',
				} )
			);

			expect( result.current.isBlockCurrentlyHidden ).toBe( true );
		} );
	} );

	describe( 'Edge cases', () => {
		it( 'should return false when no visibility settings are defined', () => {
			setupViewport( { isMobileViewport: false } );

			const { result } = renderHook( () =>
				useBlockVisibility( {
					blockVisibility: true,
					deviceType: 'desktop',
				} )
			);

			expect( result.current.isBlockCurrentlyHidden ).toBe( false );
		} );

		it( 'should return false when blockVisibility is undefined', () => {
			setupViewport( { isMobileViewport: false } );

			const { result } = renderHook( () =>
				useBlockVisibility( {
					blockVisibility: undefined,
					deviceType: 'desktop',
				} )
			);

			expect( result.current.isBlockCurrentlyHidden ).toBe( false );
		} );

		it( 'should default to desktop deviceType when not provided', () => {
			setupViewport( {
				isMobileViewport: false,
				isTabletViewport: false,
			} );

			const { result } = renderHook( () =>
				useBlockVisibility( {
					blockVisibility: { viewport: { desktop: false } },
				} )
			);

			expect( result.current.isBlockCurrentlyHidden ).toBe( true );
		} );
	} );
} );
