/**
 * Blocks that are another thing in another space, such as tabs that are an accordion on a
 * phone. The format is in `wp-includes/block-supports/display-as.php`, which does the same on
 * the server.
 */
import { getBlockSupport } from '@wordpress/blocks';
import {
	// eslint-disable-next-line @wordpress/use-recommended-components -- The one of `@wordpress/ui` has no label next to the control, and there is a line for each size.
	SelectControl as WCSelectControl,
	__experimentalToggleGroupControl as ToggleGroupControl,
	__experimentalToggleGroupControlOption as ToggleGroupControlOption,
	__experimentalToolsPanelItem as ToolsPanelItem,
} from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import {
	useCallback,
	useLayoutEffect,
	useMemo,
	useState,
} from '@wordpress/element';
import { privateApis as globalStylesEnginePrivateApis } from '@wordpress/global-styles-engine';
import { __ } from '@wordpress/i18n';
import { useBlockElement } from '../components/block-list/use-block-props/use-block-refs';
import { useBlockEditingMode } from '../components/block-editing-mode';
import { InspectorControls } from '../components';
import { useSettings } from '../components/use-settings';
import { store as blockEditorStore } from '../store';
import { globalStylesDataKey } from '../store/private-keys';
import {
	getContainerRules,
	getContainerSizes,
	useSpacePreview,
} from './block-space';
import {
	getStyleForState,
	hasCustomBlockStyleState,
	hasPseudoBlockStyleState,
	hasViewportBlockStyleState,
	setStyleForState,
} from './block-style-state';
import { unlock } from '../lock-unlock';
import { cleanEmptyObject } from './utils';
import type { BlockStyle, BlockStyleState, ResetAllFilter } from './types';

const { getResponsiveMediaQueries, getViewportSizes } = unlock(
	globalStylesEnginePrivateApis
) as {
	getResponsiveMediaQueries: (
		settings: unknown
	) => Record< string, string >;
	getViewportSizes: (
		settings: unknown
	) => { name: string; label: string }[];
};

export interface BlockForm {
	/** Name of the form, such as `accordion`. */
	name: string;
	/** Name for people. */
	label: string;
}

interface DisplayAs {
	/** The form, when no size matches. */
	form: string;
	/** Other forms, by size, such as `@mobile`. The last one that matches counts. */
	sizes: Record< string, string >;
}

/** Styles of a block, or of a block type in the global styles. */
type Styles =
	( { displayAs?: unknown } & Record< string, unknown > ) | undefined;

const NO_FORMS: BlockForm[] = [];

/**
 * Returns the forms that a block type has. The first one is the default.
 *
 * @param blockName Name of the block type.
 */
export function getBlockForms( blockName: string ): BlockForm[] {
	const forms = getBlockSupport( blockName, 'displayAs' ) as
		Record< string, { label?: string } > | undefined;
	if ( ! forms || typeof forms !== 'object' ) {
		return NO_FORMS;
	}
	return Object.entries( forms )
		.filter( ( [ name ] ) => /^[a-z][a-z0-9-]*$/.test( name ) )
		.map( ( [ name, form ] ) => {
			const text = name.replaceAll( '-', ' ' );
			return {
				name,
				label:
					form?.label ||
					text.charAt( 0 ).toUpperCase() + text.slice( 1 ),
			};
		} );
}

const getFormOf = ( forms: BlockForm[], styles: Styles, size?: string ) => {
	const value = ( size ? ( styles?.[ size ] as Styles ) : styles )?.displayAs;
	return forms.some( ( { name } ) => name === value )
		? ( value as string )
		: undefined;
};

/**
 * Returns which form a block has in which space.
 *
 * Mirror of `wp_get_block_display_as()`.
 *
 * @param blockName Name of the block type.
 * @param layers    Styles that can have a form. A later one is more important.
 * @param settings  The setting `viewport`.
 * @return The forms, or null if the block always has its default form.
 */
export function getDisplayAs(
	blockName: string,
	layers: Styles[],
	settings: unknown
): DisplayAs | null {
	const forms = getBlockForms( blockName );
	if ( forms.length < 2 ) {
		return null;
	}
	const getForm = ( size?: string ) =>
		layers
			.map( ( styles ) => getFormOf( forms, styles, size ) )
			.findLast( Boolean );
	const form = getForm() ?? forms[ 0 ].name;
	const sizes = Object.fromEntries(
		Object.keys( getResponsiveMediaQueries( settings ) ).flatMap(
			( size ) => {
				const formOfSize = getForm( size );
				return formOfSize ? [ [ size, formOfSize ] ] : [];
			}
		)
	);
	return [ form, ...Object.values( sizes ) ].every(
		( name ) => name === forms[ 0 ].name
	)
		? null
		: { form, sizes };
}

const getCSS = (
	selector: string,
	{ form, sizes }: DisplayAs,
	settings: unknown
) =>
	[
		...( getContainerSizes( settings ).some(
			( { name } ) => sizes[ `@${ name }` ]
		)
			? [ getContainerRules( selector ) ]
			: [] ),
		`${ selector }{--wp--display-as:${ form }}`,
		...Object.entries( getResponsiveMediaQueries( settings ) )
			.filter( ( [ size ] ) => sizes[ size ] )
			.map(
				( [ size, query ] ) =>
					`${ query }{${ selector }{--wp--display-as:${ sizes[ size ] }}}`
			),
	].join( '' );

/**
 * Returns the styles of all blocks of a type. Themes and people can set a form there.
 *
 * @param blockName Name of the block type.
 */
const useStylesOfType = ( blockName: string ) =>
	useSelect(
		( select ) => {
			const styles = (
				select( blockEditorStore ).getSettings() as unknown as Record<
					symbol,
					{ blocks?: Record< string, Styles > } | undefined
				>
			 )[ globalStylesDataKey ];
			return styles?.blocks?.[ blockName ];
		},
		[ blockName ]
	);

/**
 * Returns the form that a block has on the canvas, such as `accordion`, for blocks with
 * `supports.displayAs`. It changes with the width of the canvas, or of the block around it.
 *
 * CSS decides, as on the site, so the form changes at the same width as the styles.
 *
 * @param clientId The client ID of the block.
 * @return The form.
 *
 * @example
 * ```jsx
 * function Edit( { clientId } ) {
 * 	const form = useDisplayAs( clientId );
 * 	return (
 * 		<div { ...useBlockProps( { 'data-display-as': form } ) }>
 * 			{ form === 'accordion' ? <Accordion /> : <Tabs /> }
 * 		</div>
 * 	);
 * }
 * ```
 */
export function useDisplayAs( clientId: string ): string | undefined {
	const { blockName, style } = useSelect(
		( select ) => {
			const { getBlockAttributes, getBlockName } =
				select( blockEditorStore );
			return {
				blockName: getBlockName( clientId ) ?? '',
				style: getBlockAttributes( clientId )?.style as Styles,
			};
		},
		[ clientId ]
	);
	const stylesOfType = useStylesOfType( blockName );
	const [ settings ] = useSettings( 'viewport' );
	const displayAs = useMemo(
		() => getDisplayAs( blockName, [ stylesOfType, style ], settings ),
		[ blockName, settings, style, stylesOfType ]
	);
	const css = useSpacePreview(
		clientId,
		displayAs
			? getCSS( `[data-block="${ clientId }"]`, displayAs, settings )
			: undefined
	);
	// Most blocks have only one form, and must not render again for their element.
	const element = useBlockElement( displayAs ? clientId : '' );
	const defaultForm = getBlockForms( blockName )[ 0 ]?.name;
	const [ current, setCurrent ] = useState< string >();

	useLayoutEffect( () => {
		const view = element?.ownerDocument.defaultView;
		if ( ! element || ! view || ! css ) {
			return;
		}
		// A sheet of its own applies at once, so the form is known before the browser paints.
		const sheet = new view.CSSStyleSheet();
		sheet.replaceSync( css );
		view.document.adoptedStyleSheets.push( sheet );

		// As on the site: a scroll bar that comes and goes must not switch the form forever.
		let last: { from?: string; to?: string; time: number; width: number };
		const update = () => {
			const next = view
				.getComputedStyle( element )
				.getPropertyValue( '--wp--display-as' )
				.trim();
			if ( ! next || next === last?.to ) {
				return;
			}
			const time = view.performance.now();
			if (
				next === last?.from &&
				view.innerWidth === last.width &&
				time - last.time < 100
			) {
				return;
			}
			last = { from: last?.to, to: next, time, width: view.innerWidth };
			setCurrent( next );
		};
		update();
		view.addEventListener( 'resize', update );
		const observer = new view.ResizeObserver( update );
		if ( element.parentElement ) {
			observer.observe( element.parentElement );
		}
		return () => {
			view.removeEventListener( 'resize', update );
			observer.disconnect();
			view.document.adoptedStyleSheets =
				view.document.adoptedStyleSheets.filter(
					( other ) => other !== sheet
				);
		};
	}, [ css, element ] );

	return ( css && current ) || defaultForm;
}

/**
 * Picks the form of a block.
 *
 * @param props           Component props.
 * @param props.forms     The forms.
 * @param props.value     Name of the form.
 * @param props.inherited Name of the form without a choice.
 * @param props.onChange  Gets the name, or undefined for the one without a choice.
 */
export function DisplayAsControl( {
	forms,
	value,
	inherited,
	onChange,
}: {
	forms: BlockForm[];
	value?: string;
	inherited: string;
	onChange: ( form?: string ) => void;
} ) {
	const change = ( name?: string | number ) =>
		onChange( name === inherited ? undefined : ( name as string ) );
	// Longer names do not fit next to each other.
	return forms.length > 3 ? (
		<WCSelectControl
			label={ __( 'Display as' ) }
			value={ value ?? inherited }
			options={ forms.map( ( { name, label } ) => ( {
				value: name,
				label,
			} ) ) }
			onChange={ change }
		/>
	) : (
		<ToggleGroupControl
			label={ __( 'Display as' ) }
			value={ value ?? inherited }
			isBlock
			onChange={ change }
		>
			{ forms.map( ( { name, label } ) => (
				<ToggleGroupControlOption
					key={ name }
					value={ name }
					label={ label }
				/>
			) ) }
		</ToggleGroupControl>
	);
}

/**
 * Removes all choices from the styles of a block.
 *
 * @param style The style attribute.
 */
const withoutChoice = ( style: Styles ) =>
	cleanEmptyObject(
		Object.fromEntries(
			Object.entries( style ?? {} )
				.filter( ( [ name ] ) => name !== 'displayAs' )
				.map( ( [ name, value ] ) =>
					name.startsWith( '@' ) && value && typeof value === 'object'
						? [ name, { ...value, displayAs: undefined } ]
						: [ name, value ]
				)
		)
	);

const hasChoice = ( style: Styles ) =>
	!! style?.displayAs ||
	Object.entries( style ?? {} ).some(
		( [ name, value ] ) =>
			name.startsWith( '@' ) && !! ( value as Styles )?.displayAs
	);

/**
 * The control for a single block, in its layout panel. It has the form for all sizes, and one
 * line for each size. While someone designs a size, it is only for that.
 *
 * @param props               Component props.
 * @param props.clientId      The client ID of the block.
 * @param props.name          Name of the block type.
 * @param props.style         The style attribute of the block.
 * @param props.setAttributes Changes the attributes of the block.
 */
function DisplayAsEdit( {
	clientId,
	name: blockName,
	style,
	setAttributes,
}: {
	clientId: string;
	name: string;
	style?: BlockStyle;
	setAttributes: ( attributes: { style?: BlockStyle } ) => void;
} ) {
	const selectedState = useSelect(
		( select ) => {
			const { getSelectedBlockStyleState, isResponsiveEditing } = unlock(
				select( blockEditorStore )
			);
			const state = getSelectedBlockStyleState(
				clientId
			) as BlockStyleState;
			return isResponsiveEditing() ||
				( state as { space?: string } ).space
				? state
				: { ...state, viewport: undefined };
		},
		[ clientId ]
	);
	const stylesOfType = useStylesOfType( blockName );
	const [ settings ] = useSettings( 'viewport' );
	const isDefaultMode = useBlockEditingMode() === 'default';
	const resetAllFilter = useCallback(
		( attributes: { style?: Styles } ) => ( {
			...attributes,
			style: withoutChoice( attributes.style ),
		} ),
		[]
	);
	const forms = getBlockForms( blockName );
	if (
		! isDefaultMode ||
		forms.length < 2 ||
		hasCustomBlockStyleState( selectedState ) ||
		hasPseudoBlockStyleState( selectedState )
	) {
		return null;
	}

	const size = hasViewportBlockStyleState( selectedState )
		? selectedState.viewport
		: undefined;
	const all = getDisplayAs(
		blockName,
		[ stylesOfType, style as Styles ],
		settings
	);
	const base = getFormOf( forms, stylesOfType ) ?? forms[ 0 ].name;
	const inherited = size
		? ( getFormOf( forms, stylesOfType, size ) ?? all?.form ?? base )
		: base;
	const sizes = [
		...getViewportSizes( settings ),
		...getContainerSizes( settings ),
	].filter( ( { name } ) => name !== 'desktop' );
	const change = ( state: BlockStyleState | undefined, displayAs?: string ) =>
		setAttributes( {
			style: setStyleForState( style, state, {
				...getStyleForState( style, state ),
				displayAs: displayAs || undefined,
			} as BlockStyle ),
		} );

	return (
		<InspectorControls
			group="layout"
			resetAllFilter={ resetAllFilter as ResetAllFilter }
		>
			<ToolsPanelItem
				label={ __( 'Display as' ) }
				hasValue={ () => hasChoice( style as Styles ) }
				onDeselect={ () =>
					setAttributes( {
						style: withoutChoice( style as Styles ) as BlockStyle,
					} )
				}
				// Pages have many groups, and only a few of them need it.
				isShownByDefault={ blockName !== 'core/group' }
				panelId={ clientId }
			>
				<div className="block-editor-display-as">
					<DisplayAsControl
						forms={ forms }
						value={ getFormOf( forms, style as Styles, size ) }
						inherited={ inherited }
						onChange={ ( form ) => change( selectedState, form ) }
					/>
					{ ! size &&
						sizes.map( ( { name, label } ) => {
							const state = { viewport: `@${ name }` };
							const ofType = getFormOf(
								forms,
								stylesOfType,
								state.viewport
							);
							const options = forms.map( ( form ) => ( {
								value: form.name === ofType ? '' : form.name,
								label: form.label,
							} ) );
							return (
								<WCSelectControl
									key={ name }
									label={ label }
									labelPosition="edge"
									size="compact"
									value={
										getFormOf(
											forms,
											style as Styles,
											state.viewport
										) ?? ''
									}
									options={
										ofType
											? options
											: [
													{
														value: '',
														label: __( 'Default' ),
													},
													...options,
												]
									}
									onChange={ ( form ) =>
										change( state, form )
									}
								/>
							);
						} ) }
				</div>
			</ToolsPanelItem>
		</InspectorControls>
	);
}

export default {
	edit: DisplayAsEdit,
	attributeKeys: [ 'style' ],
	hasSupport: ( name: string ) => getBlockForms( name ).length > 1,
};
