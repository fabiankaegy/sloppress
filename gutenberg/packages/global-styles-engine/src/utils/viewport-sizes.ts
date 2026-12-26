import { __ } from '@wordpress/i18n';
import type { GlobalStylesConfig } from '../types';
import {
	getViewportBreakpoints,
	getViewportBreakpointValueInPixels,
	getViewportSettings,
} from './viewport';
import type { ViewportSettings, ViewportSizeSettings } from './viewport';

/**
 * A screen size: one of `mobile`, `tablet` and `desktop`, or one that the theme adds in
 * `settings.viewport`. Or a size of the space that a block has, which is the width of the block
 * around it. The format is in `wp-includes/class-wp-viewport-sizes.php`, which does
 * the same on the server.
 */
export interface ViewportSize {
	/** Name in block visibility, such as `wide`. In styles it is `@wide`. */
	name: string;
	/** Name for people. */
	label: string;
	/** Condition of the media query, such as `(width >= 1600px)`. */
	query: string;
	/** Smallest width in pixels, if it is not as small as possible. */
	min?: number;
	/** Largest width in pixels, if there is one. */
	max?: number;
}

const RESERVED_NAMES = [ 'mobile', 'tablet', 'desktop', 'default' ];

const getLabel = ( name: string, size?: ViewportSizeSettings ) => {
	if ( typeof size === 'object' ) {
		const label = typeof size.label === 'string' ? size.label.trim() : '';
		const text = name.replaceAll( '-', ' ' );
		return label || text.charAt( 0 ).toUpperCase() + text.slice( 1 );
	}
	return {
		mobile: __( 'Mobile' ),
		tablet: __( 'Tablet' ),
		desktop: __( 'Desktop' ),
	}[ name ]!;
};

const isContainerSize = ( size: ViewportSizeSettings | undefined ) =>
	typeof size === 'object' && size?.container === true;

/**
 * Gives each width to exactly one size.
 *
 * @param settings    Viewport settings.
 * @param isContainer Whether to return the sizes of the space of a block, and not of a screen.
 * @return The sizes, from small to large. What is left is `desktop`.
 */
function getSizes(
	settings: ViewportSettings,
	isContainer: boolean
): ViewportSize[] {
	const bounds = {
		max: [] as { name: string; value: string; px: number }[],
		min: [] as { name: string; value: string; px: number }[],
	};
	const add = ( name: string, bound: 'max' | 'min', value: unknown ) => {
		const px =
			typeof value === 'string'
				? getViewportBreakpointValueInPixels( value )
				: undefined;
		if (
			px !== undefined &&
			! bounds[ bound ].some( ( other ) => other.px === px )
		) {
			bounds[ bound ].push( {
				name,
				value: ( value as string ).trim(),
				px,
			} );
		}
	};
	if ( ! isContainer ) {
		Object.entries( getViewportBreakpoints( settings ) ).forEach(
			( [ name, value ] ) => add( name, 'max', value )
		);
	}
	Object.entries( settings ).forEach( ( [ name, size ] ) => {
		if (
			/^[a-z][a-z0-9-]*$/.test( name ) &&
			! RESERVED_NAMES.includes( name ) &&
			size &&
			typeof size === 'object' &&
			isContainerSize( size ) === isContainer &&
			! ( 'max' in size && 'min' in size )
		) {
			const bound = 'max' in size ? 'max' : 'min';
			add( name, bound, size[ bound ] );
		}
	} );
	const small = bounds.max.sort( ( a, b ) => a.px - b.px );
	const last = small.at( -1 ) ?? { value: '0px', px: 0 };
	const large = bounds.min
		.filter( ( { px } ) => px > last.px )
		.sort( ( a, b ) => a.px - b.px );

	return [
		...small.map( ( { name, value, px }, index ) => {
			const previous = small[ index - 1 ];
			return {
				name,
				label: getLabel( name, settings[ name ] ),
				query: previous
					? `(${ previous.value } < width <= ${ value })`
					: `(width <= ${ value })`,
				min: previous?.px,
				max: px,
			};
		} ),
		{
			name: 'desktop',
			label: getLabel( 'desktop' ),
			query: large.length
				? `(${ last.value } < width < ${ large[ 0 ].value })`
				: `(width > ${ last.value })`,
			min: last.px,
			max: large[ 0 ]?.px,
		},
		...large.map( ( { name, value, px }, index ) => {
			const next = large[ index + 1 ];
			return {
				name,
				label: getLabel( name, settings[ name ] ),
				query: next
					? `(${ value } <= width < ${ next.value })`
					: `(width >= ${ value })`,
				min: px,
				max: next?.px,
			};
		} ),
	];
}

/**
 * Returns the sizes of a screen, from small to large. Each width belongs to exactly one of them.
 *
 * @param configOrSettings Global styles config or viewport settings.
 * @return The sizes. One of them is `desktop`.
 */
export function getViewportSizes(
	configOrSettings?: GlobalStylesConfig | ViewportSettings
): ViewportSize[] {
	return getSizes( getViewportSettings( configOrSettings ), false );
}

/**
 * Returns the sizes of the space that a block has, from small to large.
 *
 * @param configOrSettings Global styles config or viewport settings.
 * @return The sizes.
 */
export function getContainerSizes(
	configOrSettings?: GlobalStylesConfig | ViewportSettings
): ViewportSize[] {
	return getSizes( getViewportSettings( configOrSettings ), true ).filter(
		( { name } ) => name !== 'desktop'
	);
}

const CONTAINER_NAME = 'wp-space';

/**
 * Returns the query of a size of the space that a block has.
 *
 * @param size The size.
 * @return The query.
 */
export const getContainerQuery = ( size: ViewportSize ) =>
	`@container ${ CONTAINER_NAME } ${ size.query }`;

/**
 * Returns CSS that lets blocks with styles for their space know its width.
 *
 * Mirror of `WP_Viewport_Sizes::get_container_css()`.
 *
 * @param selector Selector of the blocks.
 * @return CSS rules.
 */
export function getContainerRules( selector: string ) {
	const around = `:has(> ${ selector })`;
	return `:where(${ around }){container: ${ CONTAINER_NAME } / inline-size;}:where(.is-layout-flex:not(.is-vertical) > ${ around }){flex-grow: 1;}:where(.is-layout-flex.is-vertical > ${ around }){align-self: stretch;}`;
}

/**
 * Returns the media queries of the screen sizes, and the ones for the space of a block, by their name in styles, such as `@mobile`.
 * The desktop has none, because styles without a size are for it.
 *
 * @param configOrSettings Global styles config or viewport settings.
 * @return The media queries.
 */
export function getResponsiveMediaQueries(
	configOrSettings?: GlobalStylesConfig | ViewportSettings
): Record< string, string > {
	return Object.fromEntries( [
		...getViewportSizes( configOrSettings )
			.filter( ( { name } ) => name !== 'desktop' )
			.map( ( { name, query } ) => [
				`@${ name }`,
				`@media ${ query }`,
			] ),
		...getContainerSizes( configOrSettings ).map( ( size ) => [
			`@${ size.name }`,
			getContainerQuery( size ),
		] ),
	] );
}

/**
 * Returns responsive media query aliases for viewport settings.
 *
 * @param viewportSettings Viewport settings.
 * @return Responsive media queries keyed by alias.
 */
export function getViewportMediaQueries(
	viewportSettings?: ViewportSettings
): Record< string, string > {
	return getResponsiveMediaQueries( viewportSettings );
}

/**
 * Returns the query for a size and all smaller ones.
 *
 * @param settings Viewport settings.
 * @param size     Name of the size in styles, such as `@tablet`.
 * @return The query, or undefined when there is no such size, or it has no end.
 */
export function getQueryUpTo( settings: ViewportSettings, size: string ) {
	const all = getViewportSettings( settings );
	const breakpoints = getViewportBreakpoints( settings ) as ViewportSettings;
	const isIn = ( sizes: ViewportSize[] ) =>
		sizes.some( ( { name } ) => `@${ name }` === size );
	const name = size.slice( 1 );
	const value = breakpoints[ name ] ?? all[ name ];
	const max = typeof value === 'object' ? value.max : value;
	if ( ! max ) {
		return undefined;
	}
	if ( isIn( getContainerSizes( settings ) ) ) {
		return `@container ${ CONTAINER_NAME } (width <= ${ max.trim() })`;
	}
	return isIn( getViewportSizes( settings ) )
		? `@media (width <= ${ max.trim() })`
		: undefined;
}
