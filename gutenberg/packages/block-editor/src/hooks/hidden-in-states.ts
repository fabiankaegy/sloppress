import { hasBlockSupport } from '@wordpress/blocks';
import { useMemo } from '@wordpress/element';
import { getBlockCustomStates, getCanvasStateSelector } from './custom-states';
import { useStyleOverride } from './utils';
import type { BlockListBlockFeatureProps } from './types';

interface Metadata {
	blockVisibility?: {
		states?: Record< string, Record< string, boolean > >;
	};
}

const getStates = ( metadata?: Metadata ) => metadata?.blockVisibility?.states;

/**
 * Hides a block on the canvas while a block around it is in a state, as on the site. The
 * selected block stays, because someone may want to show it again.
 *
 * Mirror of `_wp_hide_block_in_states()`.
 *
 * @param props          Block props.
 * @param props.clientId The client ID of the block.
 * @param props.metadata The metadata of the block.
 */
function useBlockProps( {
	clientId,
	metadata,
}: BlockListBlockFeatureProps & { metadata?: Metadata } ) {
	const css = useMemo( () => {
		const block = `[data-block="${ clientId }"]`;
		const getSelectors = ( shows: boolean ) =>
			Object.entries( getStates( metadata ) ?? {} ).flatMap(
				( [ blockName, states ] ) =>
					getBlockCustomStates( blockName )
						.filter(
							( { name, isInner } ) =>
								! isInner && states?.[ name ] === shows
						)
						.map( getCanvasStateSelector )
			);
		// It shows in any of these, and nowhere else.
		const only = getSelectors( true );
		return [
			...getSelectors( false ).map(
				( selector ) => `${ selector } ${ block }`
			),
			...( only.length
				? [ `${ block }:not(:is(${ only.join() }) *)` ]
				: [] ),
		]
			.map(
				( selector ) =>
					`${ selector }:not(.is-selected, .has-child-selected) { display: none; } ${ selector }:is(.is-selected, .has-child-selected) { opacity: 0.3; }`
			)
			.join( '' );
	}, [ clientId, metadata ] );
	useStyleOverride( { css } );
	return undefined;
}

export default {
	useBlockProps,
	attributeKeys: [ 'metadata' ],
	hasSupport: ( name: string ) => hasBlockSupport( name, 'visibility', true ),
	isMatch: ( { metadata }: { metadata?: Metadata } ) =>
		!! getStates( metadata ),
};
