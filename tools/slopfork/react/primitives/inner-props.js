/** What supports add to an element inside of the block, if they have `__experimentalSkipSerialization`. */

import {
	__experimentalGetDimensionsClassesAndStyles as getDimensions,
	__experimentalGetShadowClassesAndStyles as getShadow,
	__experimentalGetSpacingClassesAndStyles as getSpacing,
	__experimentalUseBorderProps as useBorder,
	__experimentalUseColorProps as useColor,
	getTypographyClassesAndStyles as getTypography,
	useBackgroundProps as useBackground,
	useSettings,
} from '@wordpress/block-editor';
import { getBlockSupport } from '@wordpress/blocks';

export const join = ( ...classes ) => classes.filter( Boolean ).join( ' ' ) || undefined;

export const skips = ( name, support ) => getBlockSupport( name, `${ support }.__experimentalSkipSerialization` );

export function useSkippedProps( name, attributes ) {
	const [ fluid, layout ] = useSettings( 'typography.fluid', 'layout' );
	const items = Object.entries( {
		color: useColor( attributes ),
		background: useBackground( attributes ),
		typography: getTypography( attributes, { typography: { fluid }, layout } ),
		__experimentalBorder: useBorder( attributes ),
		dimensions: getDimensions( attributes ),
		shadow: getShadow( attributes ),
		spacing: getSpacing( attributes ),
	} )
		.filter( ( [ support ] ) => skips( name, support ) )
		.map( ( [ , props ] ) => props );
	const props = { style: Object.assign( {}, ...items.map( ( { style } ) => style ) ) };
	const className = join( ...items.map( ( item ) => item.className ) );
	if ( className ) {
		props.className = className;
	}
	if ( skips( name, 'ariaLabel' ) && attributes.ariaLabel ) {
		props[ 'aria-label' ] = attributes.ariaLabel;
	}
	return props;
}
