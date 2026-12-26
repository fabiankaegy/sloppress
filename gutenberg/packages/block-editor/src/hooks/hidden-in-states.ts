import { hasBlockSupport } from '@wordpress/blocks';
import { useSelect } from '@wordpress/data';
import { useMemo } from '@wordpress/element';
import { splitSelectorList } from '@wordpress/global-styles-engine';
import { useSettings } from '../components/use-settings';
import { store as blockEditorStore } from '../store';
import {
	getContainerQuery,
	getContainerRules,
	getContainerSizes,
} from './block-space';
import {
	STATE_ATTRIBUTE,
	getBlockCustomStates,
	getCanvasStateSelector,
} from './custom-states';
import { useStyleOverride } from './utils';
import type { BlockListBlockFeatureProps } from './types';

interface Metadata {
	blockVisibility?: {
		states?: Record< string, Record< string, boolean > >;
	};
}

const getStates = ( metadata?: Metadata ) => metadata?.blockVisibility?.states;

const getHidingCSS = ( selector: string ) =>
	`${ selector }:not(.is-selected, .has-child-selected) { display: none; } ${ selector }:is(.is-selected, .has-child-selected) { opacity: 0.3; }`;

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
	const [ settings ] = useSettings( 'viewport' );
	const config = getStates( metadata );
	const owners = useSelect(
		( select ) => {
			const { getBlockAttributes, getBlockParentsByBlockName } =
				select( blockEditorStore );
			// The closest one that has styles for the size, or else the closest one.
			const getOwner = ( blockName: string ) => {
				const parents = getBlockParentsByBlockName(
					clientId,
					blockName,
					true
				);
				const sizes = Object.keys( config?.[ blockName ] ?? {} ).filter(
					( name ) => name.startsWith( '@' )
				);
				return (
					parents.find( ( id ) => {
						const style = getBlockAttributes( id )?.style as
							Record< string, unknown > | undefined;
						return sizes.some( ( name ) => style?.[ name ] );
					} ) ?? parents[ 0 ]
				);
			};
			// Text, so that the result is the same as long as nothing changes.
			return JSON.stringify(
				Object.keys( config ?? {} ).map( ( blockName ) => [
					blockName,
					getOwner( blockName ),
				] )
			);
		},
		[ clientId, config ]
	);
	const css = useMemo( () => {
		const block = `[data-block="${ clientId }"]`;
		const isHiddenIn = ( blockName: string, name: string ) =>
			getStates( metadata )?.[ blockName ]?.[ name ] === false;

		// It shows in any of these, and nowhere else.
		const only = Object.entries( getStates( metadata ) ?? {} ).flatMap(
			( [ blockName, states ] ) =>
				getBlockCustomStates( blockName )
					.filter(
						( { name, isInner } ) =>
							! isInner && states?.[ name ] === true
					)
					// Without `:is()`, because Safari does not notice when a `:has()` in it changes.
					.flatMap( ( { name, selector } ) => [
						...splitSelectorList( selector ).map(
							( part ) => `${ part } *`
						),
						`[${ STATE_ATTRIBUTE }="${ name }"] *`,
					] )
		);

		return ( JSON.parse( owners ) as [ string, string? ][] )
			.flatMap( ( [ blockName, owner ] ) => {
				const states = getBlockCustomStates( blockName )
					.filter(
						( { name, isInner } ) =>
							! isInner && isHiddenIn( blockName, name )
					)
					.map( ( state ) =>
						getHidingCSS(
							`${ getCanvasStateSelector( state ) } ${ block }`
						)
					);
				// The space of the block around this one.
				const sizes = getContainerSizes( settings ).filter(
					( { name } ) => isHiddenIn( blockName, `@${ name }` )
				);
				if ( ! owner || ! sizes.length ) {
					return states;
				}
				const around = `[data-block="${ owner }"]`;
				return [
					...states,
					getContainerRules( around ),
					...sizes.map( ( size ) => {
						const inQuery = getHidingCSS(
							`${ around }:not([${ STATE_ATTRIBUTE }^="@"]) ${ block }`
						);
						return `${ getContainerQuery( size ) }{${ inQuery }}`;
					} ),
					...sizes.map( ( { name } ) =>
						getHidingCSS(
							`[${ STATE_ATTRIBUTE }="@${ name }"] ${ block }`
						)
					),
				];
			} )
			.concat(
				only.length
					? getHidingCSS( `${ block }:not(${ only.join() })` )
					: []
			)
			.join( '' );
	}, [ clientId, metadata, owners, settings ] );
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
