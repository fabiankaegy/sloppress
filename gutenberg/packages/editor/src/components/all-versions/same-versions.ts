/**
 * Finds the versions that look the same, so that people see the differences and not the same card
 * five times.
 */
import type { VersionGroup } from './get-versions';

interface ElementLook {
	name: string;
	/** What has to be exactly the same. */
	look: string;
	/** From the middle of the component, because a wider screen has more room at both sides. */
	center: number;
	width: number;
	/** Whether it is as wide as the component. */
	isFull: boolean;
	/** Sizes that themes often change a little with the width of the screen. */
	sizes: number[];
}

/** What a version looks like. */
export type Snapshot = ElementLook[];

const PROPERTIES = [
	'display',
	'flexDirection',
	'flexWrap',
	'justifyContent',
	'alignItems',
	'order',
	'position',
	'objectFit',
	'color',
	'backgroundColor',
	'backgroundImage',
	'borderTopWidth',
	'borderTopColor',
	'borderTopLeftRadius',
	'fontFamily',
	'fontWeight',
	'fontStyle',
	'textAlign',
	'textDecorationLine',
	'textTransform',
	'opacity',
	'transform',
] as const;

const SIZES = [
	'fontSize',
	'paddingTop',
	'paddingRight',
	'paddingBottom',
	'paddingLeft',
	'marginTop',
	'marginBottom',
	'rowGap',
	'columnGap',
] as const;

const IGNORED = [ 'STYLE', 'SCRIPT', 'BR' ];

/**
 * Describes what a version looks like.
 *
 * @param target The document of the version.
 * @return Everything that people see in it.
 */
export function getSnapshot( target: Document ): Snapshot {
	const root = target.querySelector( '.is-root-container' );
	if ( ! root ) {
		return [];
	}
	const origin = root.getBoundingClientRect();
	return [ ...root.querySelectorAll( '*' ) ].flatMap( ( element ) => {
		const rect = element.getBoundingClientRect();
		if (
			IGNORED.includes( element.tagName ) ||
			! rect.width ||
			! rect.height
		) {
			return [];
		}
		const style = target.defaultView!.getComputedStyle( element );
		return {
			name: element.tagName,
			look: [
				...PROPERTIES.map( ( property ) => style[ property ] ),
				element.getAttribute( 'src' ),
			].join( '|' ),
			// The width of a link in a text only depends on the words in its lines.
			...( style.display === 'inline'
				? { center: 0, width: 0, isFull: false }
				: {
						center:
							rect.left +
							rect.width / 2 -
							origin.left -
							origin.width / 2,
						width: rect.width,
						isFull: rect.width > origin.width - 2,
					} ),
			sizes: [
				...SIZES.map( ( size ) => parseFloat( style[ size ] ) || 0 ),
				// The height of a text only says how many lines these words need.
				element.tagName === 'IMG' ? rect.height : 0,
			],
		};
	} );
}

const isClose = ( a: number, b: number, share = 0.2, pixels = 4 ) =>
	Math.abs( a - b ) <=
	Math.max( pixels, Math.max( Math.abs( a ), Math.abs( b ) ) * share );

/**
 * Whether two versions look the same to people.
 *
 * @param a What the first one looks like.
 * @param b What the second one looks like.
 */
export const looksSame = ( a: Snapshot, b: Snapshot ) =>
	a.length === b.length &&
	a.every( ( element, index ) => {
		const other = b[ index ];
		return (
			element.name === other.name &&
			element.look === other.look &&
			isClose( element.center, other.center ) &&
			( ( element.isFull && other.isFull ) ||
				isClose( element.width, other.width ) ) &&
			element.sizes.every( ( size, sizeIndex ) =>
				isClose( size, other.sizes[ sizeIndex ] )
			)
		);
	} );

/**
 * Whether two versions are the same to the pixel, for example to say so.
 *
 * @param a What the first one looks like.
 * @param b What the second one looks like.
 */
export const isIdentical = ( a: Snapshot = [], b: Snapshot = [] ) =>
	looksSame( a, b ) &&
	a.every(
		( { width, isFull, sizes }, index ) =>
			( isFull || isClose( width, b[ index ].width, 0, 1 ) ) &&
			sizes.every( ( size, sizeIndex ) =>
				isClose( size, b[ index ].sizes[ sizeIndex ], 0, 0.5 )
			)
	);

/**
 * Returns the version that shows in place of others. A screen size only stands for those next to
 * it, so that its widths have no gap. A state or a choice that looks like the desktop changes
 * nothing.
 *
 * @param groups    The versions.
 * @param snapshots What they look like, by key.
 * @param base      The key of the version with all defaults.
 * @param designed  The keys of the sizes that someone designed. These always show.
 * @return The key of the version that shows, by the key of each one that does not have to.
 */
export function getSameVersions(
	groups: VersionGroup[],
	snapshots: Record< string, Snapshot | undefined >,
	base: string,
	designed: string[] = []
) {
	const same: Record< string, string > = {};
	const isSame = ( a: string, b: string ) => {
		const [ first, second ] = [ snapshots[ a ], snapshots[ b ] ];
		return !! first && !! second && looksSame( first, second );
	};
	/**
	 * Goes from one size to the next, and starts again with each one that looks different.
	 *
	 * @param keys  The sizes.
	 * @param shown The size to start with.
	 */
	const mergeNeighbors = ( keys: string[], shown: string ) => {
		for ( const key of keys ) {
			if ( ! designed.includes( key ) && isSame( key, shown ) ) {
				same[ key ] = shown;
			} else {
				shown = key;
			}
		}
	};
	for ( const { name, versions } of groups ) {
		const keys = versions.map( ( { key } ) => key );
		if ( name === 'sizes' ) {
			const start = keys.indexOf( base );
			mergeNeighbors( keys.slice( start + 1 ), base );
			mergeNeighbors( keys.slice( 0, start ).reverse(), base );
		} else if ( name !== 'content' && name !== 'combinations' ) {
			// Those are there because of their words, or because someone asked for them.
			keys.filter( ( key ) => isSame( key, base ) ).forEach( ( key ) => {
				same[ key ] = base;
			} );
		}
	}
	return same;
}
