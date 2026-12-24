import {
	__EXPERIMENTAL_STYLE_PROPERTY as STYLE_PROPERTIES,
	store as blocksStore,
} from '@wordpress/blocks';
import { useDispatch, useSelect } from '@wordpress/data';
import { useCallback, useMemo } from '@wordpress/element';
import { setImmutably } from '../../utils/object';
import { cleanEmptyObject } from '../../hooks/utils';
import { store as blockEditorStore } from '../../store';
import { unlock } from '../../lock-unlock';
import {
	formatStyleValue,
	getLocalStyle,
	getSectionPaths,
	getStylePath,
	getStyleValue,
	getSwatch,
} from './style-values';

type Attributes = Record< string, any >;

// Presets of these styles have an attribute of their own.
const PRESET_ATTRIBUTES: Record< string, string > = {
	'color.text': 'textColor',
	'color.background': 'backgroundColor',
	'color.gradient': 'gradient',
	'typography.fontSize': 'fontSize',
	'typography.fontFamily': 'fontFamily',
};

/**
 * Returns a function that says whether all selected blocks have a style, or
 * nothing when they are of the same type, because then they have everything in
 * common.
 *
 * @param clientIds The selected blocks, if there are several.
 * @param sectionId The panel of the style.
 */
export function useSharedStyles(
	clientIds: string[] | undefined,
	sectionId: string
) {
	const names = useSelect(
		( select ) =>
			Array.from(
				new Set(
					clientIds?.map( ( clientId ) =>
						select( blockEditorStore ).getBlockName( clientId )
					)
				)
			).join(),
		[ clientIds ]
	);
	const { getSupportedStyles } = unlock( useSelect( blocksStore ) );
	return useMemo( () => {
		const types = names.split( ',' );
		if ( types.length < 2 ) {
			return undefined;
		}
		const supported: string[][] = types.map( ( name ) =>
			getSupportedStyles( name )
		);
		return ( label: string ) => {
			const path = getStylePath( sectionId, label )?.join();
			const properties = Object.entries( STYLE_PROPERTIES )
				.filter( ( [ , { value } ] ) => value.join() === path )
				.map( ( [ property ] ) => property );
			return supported.every( ( styles ) =>
				properties.some( ( property ) => styles.includes( property ) )
			);
		};
	}, [ names, sectionId, getSupportedStyles ] );
}

export interface MixedValue {
	clientId: string;
	/** Nothing when the block has no value of its own. */
	text?: string;
	swatch?: string;
}

/**
 * Returns the values of a style when they are not the same in all selected
 * blocks.
 *
 * @param clientIds The selected blocks, if there are several.
 * @param path      The path of the style.
 */
export function useMixedValues(
	clientIds: string[] | undefined,
	path: string[] | undefined
): MixedValue[] | undefined {
	const blocks = useSelect(
		( select ) =>
			clientIds && path
				? select( blockEditorStore ).getBlocksByClientId( clientIds )
				: undefined,
		[ clientIds, path ]
	);
	const features = useSelect(
		( select ) =>
			( select( blockEditorStore ).getSettings() as any )
				.__experimentalFeatures,
		[]
	);
	return useMemo( () => {
		if ( ! blocks || ! path ) {
			return undefined;
		}
		const values = new Map< string, MixedValue >();
		for ( const block of blocks ) {
			if ( ! block ) {
				continue;
			}
			const value = getStyleValue(
				getLocalStyle( block.attributes ),
				path
			);
			const key = JSON.stringify( value ) ?? '';
			if ( ! values.has( key ) ) {
				values.set( key, {
					clientId: block.clientId,
					text:
						value === undefined
							? undefined
							: ( formatStyleValue( value, features ) ?? '' ),
					swatch: path.includes( 'color' )
						? getSwatch( value, features )
						: undefined,
				} );
			}
		}
		return values.size > 1 ? Array.from( values.values() ) : undefined;
	}, [ blocks, path, features ] );
}

/**
 * Returns whether the selected blocks have different values for something in a
 * panel.
 *
 * @param clientIds The selected blocks, if there are several.
 * @param sectionId
 */
export function useIsMixed(
	clientIds: string[] | undefined,
	sectionId: string
) {
	return useSelect(
		( select ) => {
			const { getBlockAttributes } = select( blockEditorStore );
			const styles = clientIds?.map( ( clientId ) =>
				getLocalStyle( getBlockAttributes( clientId ) ?? {} )
			);
			return (
				!! styles &&
				getSectionPaths( sectionId ).some(
					( path ) =>
						new Set(
							styles.map( ( style ) =>
								JSON.stringify( getStyleValue( style, path ) )
							)
						).size > 1
				)
			);
		},
		[ clientIds, sectionId ]
	);
}

/**
 * Returns a function that gives all selected blocks the value that one of them
 * has.
 *
 * @param clientIds The selected blocks.
 * @param path      The path of the style.
 */
export function useCopyStyle(
	clientIds: string[] | undefined,
	path: string[] | undefined
) {
	const { getBlockAttributes } = useSelect( blockEditorStore );
	const { updateBlockAttributes } = useDispatch( blockEditorStore );
	return useCallback(
		( from: string ) => {
			if ( ! clientIds || ! path ) {
				return;
			}
			const source: Attributes = getBlockAttributes( from ) ?? {};
			const attribute = PRESET_ATTRIBUTES[ path.join( '.' ) ];
			const updates = Object.fromEntries(
				clientIds.map( ( clientId ) => {
					const { style } = ( getBlockAttributes( clientId ) ??
						{} ) as Attributes;
					return [
						clientId,
						{
							...( attribute && {
								[ attribute ]: source[ attribute ],
							} ),
							style: cleanEmptyObject(
								setImmutably(
									style ?? {},
									path,
									getStyleValue( source.style, path )
								)
							),
						},
					];
				} )
			);
			updateBlockAttributes( clientIds, updates, {
				uniqueByBlock: true,
			} );
		},
		[ clientIds, path, getBlockAttributes, updateBlockAttributes ]
	);
}
