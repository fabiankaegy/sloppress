import { createBlock, parse } from '@wordpress/blocks';
import type { Block } from '@wordpress/blocks';
import { __ } from '@wordpress/i18n';
import {
	getPopulatedCategories,
	INSERTER_PATTERN_TYPES,
	INSERTER_SYNC_TYPES,
	starterPatternsCategory,
} from '../inserter/block-patterns-tab/utils';
import type { PatternCategory } from '../inserter/types';
import type { BlockPattern, ParsedBlockPattern } from '../../store/types';
import type { OptionValues, PatternGroup } from './types';

// Also the category that the server puts synced patterns from code in.
export const COMPONENTS_GROUP = 'components';
export const PAGES_GROUP = starterPatternsCategory.name;
export const FAVORITES_GROUP = 'core/favorites';
export const RECENT_GROUP = 'core/recent';

const isUserPattern = ( pattern: BlockPattern ) =>
	pattern.type === INSERTER_PATTERN_TYPES.user;

/**
 * Whether the pattern is synced: it is used as an instance, not as a copy.
 *
 * @param pattern The pattern.
 */
export function isComponent( pattern: BlockPattern ) {
	return (
		!! pattern.synced ||
		( isUserPattern( pattern ) &&
			pattern.syncStatus !== INSERTER_SYNC_TYPES.unsynced )
	);
}

const isPage = ( pattern: BlockPattern ) =>
	!! pattern.blockTypes?.includes( 'core/post-content' );

const isSitePart = ( pattern: BlockPattern ) =>
	!! pattern.blockTypes?.some( ( name ) =>
		name.startsWith( 'core/template-part' )
	);

/**
 * Groups patterns by what they are for: components, whole pages, and then
 * sections and parts of the site by their category.
 *
 * Whole pages are only listed as pages. A component is also in its categories.
 *
 * @param patterns   The patterns.
 * @param categories The registered categories.
 *
 * @return The groups that have patterns.
 */
export function getPatternGroups(
	patterns: ParsedBlockPattern[],
	categories: PatternCategory[]
): PatternGroup[] {
	const components = patterns.filter( isComponent );
	const pages = patterns.filter(
		( pattern ) => isPage( pattern ) && ! isComponent( pattern )
	);
	const others = patterns.filter(
		( pattern ) => ! pages.includes( pattern )
	);
	const isRegistered = ( { categories: names }: BlockPattern ) =>
		names?.some( ( name ) =>
			categories.some( ( category ) => category.name === name )
		);

	const byCategory = getPopulatedCategories( others, categories )
		.filter( ( { name } ) => name !== COMPONENTS_GROUP )
		.map( ( { name, label } ): PatternGroup => {
			const inCategory = others.filter( ( pattern ) =>
				name === 'uncategorized'
					? ! isRegistered( pattern ) && ! isComponent( pattern )
					: pattern.categories?.includes( name )
			);
			return {
				name,
				label,
				kind: inCategory.every( isSitePart ) ? 'part' : 'section',
				patterns: inCategory,
			};
		} );

	const groups: PatternGroup[] = [
		{
			name: COMPONENTS_GROUP,
			label: __( 'Components' ),
			kind: 'component',
			patterns: components,
		},
		{
			name: PAGES_GROUP,
			label: __( 'Pages' ),
			kind: 'page',
			patterns: pages,
		},
		...byCategory.filter( ( { kind } ) => kind === 'section' ),
		...byCategory.filter( ( { kind } ) => kind === 'part' ),
	];
	return groups.filter( ( group ) => group.patterns.length );
}

const KIND_ORDER = [ 'component', 'section', 'page', 'part' ];

/**
 * Orders groups for a list of everything. Whole pages come after the sections,
 * because they take a lot of space and are used less often.
 *
 * @param groups The groups.
 */
export const sortGroups = ( groups: PatternGroup[] ) =>
	KIND_ORDER.flatMap( ( kind ) =>
		groups.filter( ( group ) => group.kind === kind )
	);

/**
 * Returns what an instance of a component has as its `ref`.
 *
 * @param pattern The component.
 */
export function getPatternRef( pattern: BlockPattern ) {
	return isUserPattern( pattern ) ? pattern.id! : pattern.name;
}

/**
 * Returns the blocks that a pattern consists of. For a synced pattern from code,
 * the blocks of the pattern itself are only an instance.
 *
 * @param pattern The pattern.
 */
export const getContentBlocks = ( pattern: ParsedBlockPattern ) =>
	typeof pattern.syncedContent === 'string'
		? parse( pattern.syncedContent )
		: pattern.blocks;

/**
 * Returns the blocks that inserting a pattern adds. For a component that is an
 * instance, which stores the chosen options.
 *
 * @param pattern The pattern.
 * @param options The chosen options.
 */
export function getPatternBlocks(
	pattern: ParsedBlockPattern,
	options?: OptionValues
): Block[] {
	if ( ! isComponent( pattern ) ) {
		return pattern.blocks;
	}
	return [
		createBlock( 'core/block', { ref: getPatternRef( pattern ), options } ),
	];
}

/**
 * Returns the blocks to preview a pattern with. The content of user patterns
 * is known, so without options they need no request for it.
 *
 * @param pattern The pattern.
 * @param options The chosen options.
 */
export function getPreviewBlocks(
	pattern: ParsedBlockPattern,
	options?: OptionValues
): Block[] {
	return isUserPattern( pattern ) && ! options
		? pattern.blocks
		: getPatternBlocks( pattern, options );
}

interface SpaceAttributes {
	align?: string;
	backgroundColor?: string;
	gradient?: string;
	style?: {
		color?: { background?: string; gradient?: string };
		spacing?: { padding?: { left?: string } };
	};
}

/**
 * Whether a pattern reaches the edges on purpose, or has space of its own there.
 * Others rely on the space around the content of a page.
 *
 * @param blocks The blocks to preview.
 */
export function hasOwnSpace( blocks: Block[] ) {
	return blocks.some( ( { name, attributes } ) => {
		const { align, backgroundColor, gradient, style } =
			attributes as SpaceAttributes;
		return (
			// The blocks of an instance are not known here.
			( name === 'core/block' && blocks.length === 1 ) ||
			align === 'full' ||
			!! backgroundColor ||
			!! gradient ||
			!! style?.color?.background ||
			!! style?.color?.gradient ||
			!! style?.spacing?.padding?.left
		);
	} );
}

// The middle, for previews that are less tall than their frame. Taller ones
// start at the top.
const CENTER_STYLES = {
	css: 'body { top: 50vh; translate: 0 max( -50%, -50vh ); }',
};
// Keeps text away from the edge.
const SPACE_STYLES = { css: 'body { padding: 2vw 4vw; }' };

/**
 * Returns what the preview of a pattern needs to look good in its frame.
 *
 * @param pattern The pattern.
 */
export const getPreviewStyles = ( pattern: ParsedBlockPattern ) =>
	hasOwnSpace( getContentBlocks( pattern ) )
		? [ CENTER_STYLES ]
		: [ CENTER_STYLES, SPACE_STYLES ];
