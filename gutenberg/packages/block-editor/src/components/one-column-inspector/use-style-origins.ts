import { privateApis as globalStylesEnginePrivateApis } from '@wordpress/global-styles-engine';
import type { GlobalStylesConfig } from '@wordpress/global-styles-engine';
import { getBlockType, store as blocksStore } from '@wordpress/blocks';
import { useSelect } from '@wordpress/data';
import { useContext, useMemo } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import BlockContext from '../block-context';
import { getBlockElementLayers } from '../global-styles/inherited-value-context';
import { getVariationNameFromClass } from '../../hooks/block-style-variation';
import { store as blockEditorStore } from '../../store';
import { globalStylesOriginsKey } from '../../store/private-keys';
import { unlock } from '../../lock-unlock';
import { formatStyleValue, getLocalStyle, getStyleValue } from './style-values';

const { resolveStyle } = unlock( globalStylesEnginePrivateApis );

export interface StyleOrigin {
	id: 'block' | 'styles' | 'theme';
	label: string;
	value?: string;
}

/**
 * Says for whom a value in Styles is.
 *
 * @param layer     The layer of Styles that has the value.
 * @param blockName
 * @param variation The title of the style of the block.
 */
function getScope( layer: string, blockName: string, variation?: string ) {
	const title = getBlockType( blockName )?.title ?? blockName;
	switch ( layer ) {
		case 'blockVariation':
			return sprintf(
				/* translators: 1: Name of a block, such as Button. 2: Name of one of its styles, such as Outline. */
				__( 'every %1$s with the style “%2$s”' ),
				title,
				variation ?? ''
			);
		case 'root':
			return __( 'the whole site' );
		default:
			/* translators: %s: Name of a block, such as Button. */
			return sprintf( __( 'every %s' ), title );
	}
}

/**
 * Returns all places that have a value for a style of the block. The first one
 * applies, and after a reset the next one.
 *
 * @param clientId
 * @param path     The path of the style.
 */
export function useStyleOrigins(
	clientId: string,
	path: string[] | undefined
): StyleOrigin[] {
	const context = useContext( BlockContext );
	const { attributes, blockName, blockStyles, origins, features } = useSelect(
		( select ) => {
			const { getBlockAttributes, getBlockName, getSettings } =
				select( blockEditorStore );
			const name = getBlockName( clientId ) ?? '';
			const settings = getSettings() as Record< string | symbol, any >;
			return {
				attributes: getBlockAttributes( clientId ),
				blockName: name,
				blockStyles: select( blocksStore ).getBlockStyles( name ),
				origins: settings[ globalStylesOriginsKey ],
				features: settings.__experimentalFeatures,
			};
		},
		[ clientId ]
	);

	return useMemo( () => {
		if ( ! path || ! attributes ) {
			return [];
		}
		const variationName = getVariationNameFromClass(
			attributes.className as string,
			blockStyles
		);
		const variation = blockStyles?.find(
			( { name } ) => name === variationName
		)?.label;
		const local = getStyleValue( getLocalStyle( attributes ), path );
		const found: StyleOrigin[] = [];
		if ( local !== undefined ) {
			found.push( {
				id: 'block',
				label: __( 'This block' ),
				value: formatStyleValue( local, features ),
			} );
		}
		for ( const id of [ 'user', 'theme' ] as const ) {
			const { value, sources } = resolveStyle(
				origins?.[ id ]
					? ( { styles: origins[ id ] } as GlobalStylesConfig )
					: null,
				{
					blockName,
					variationName,
					elements: getBlockElementLayers(
						blockName,
						attributes as { level?: number },
						context
					),
				}
			);
			const inherited = getStyleValue( value, path );
			if ( inherited === undefined ) {
				continue;
			}
			const source =
				sources[ path.join( '.' ) ] ??
				// The sides of a box have a source each.
				Object.entries( sources ).find( ( [ key ] ) =>
					key.startsWith( path.join( '.' ) )
				)?.[ 1 ];
			const scope = getScope(
				source?.layer ?? 'root',
				blockName,
				variation
			);
			found.push( {
				id: id === 'user' ? 'styles' : 'theme',
				label:
					id === 'user'
						? /* translators: %s: For whom a value is, such as "every Button" or "the whole site". */
							sprintf( __( 'Styles, for %s' ), scope )
						: /* translators: %s: For whom a value is, such as "every Button" or "the whole site". */
							sprintf( __( 'Theme, for %s' ), scope ),
				value: formatStyleValue( inherited, features ),
			} );
		}
		return found;
	}, [
		attributes,
		blockName,
		blockStyles,
		context,
		features,
		origins,
		path,
	] );
}
