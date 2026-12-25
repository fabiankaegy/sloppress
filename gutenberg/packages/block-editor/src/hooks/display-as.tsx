/**
 * Blocks that are another thing in another space, such as tabs that are an accordion on a
 * phone. The format is in `wp-includes/block-supports/display-as.php`, which does the same on
 * the server.
 */
import { getBlockSupport } from '@wordpress/blocks';
import {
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
import { __, sprintf } from '@wordpress/i18n';
import { useBlockElement } from '../components/block-list/use-block-props/use-block-refs';
import { useBlockEditingMode } from '../components/block-editing-mode';
import { InspectorControls } from '../components';
import SizeControl, { NEVER } from '../components/size-control';
import { useSettings } from '../components/use-settings';
import { store as blockEditorStore } from '../store';
import { globalStylesDataKey } from '../store/private-keys';
import {
	getContainerRules,
	getContainerSizes,
	useSpacePreview,
} from './block-space';
import {
	hasCustomBlockStyleState,
	hasPseudoBlockStyleState,
	hasViewportBlockStyleState,
} from './block-style-state';
import { unlock } from '../lock-unlock';
import { cleanEmptyObject } from './utils';
import type { BlockStyle, BlockStyleState, ResetAllFilter } from './types';

const { getQueryUpTo, getResponsiveMediaQueries, getViewportSizes } = unlock(
	globalStylesEnginePrivateApis
) as {
	getQueryUpTo: ( settings: unknown, size: string ) => string | undefined;
	getResponsiveMediaQueries: (
		settings: unknown
	) => Record< string, string >;
	getViewportSizes: (
		settings: unknown
	) => { name: string; label: string; max?: number }[];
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
	/** Other forms, by size, such as `@mobile`. Each one also counts for smaller sizes without one. */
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
		// From large to small, so that a smaller size with a form of its own wins. Spaces come last.
		...[
			...getViewportSizes( settings ).reverse(),
			...getContainerSizes( settings ).reverse(),
		]
			.map( ( { name } ) => `@${ name }` )
			.filter( ( size ) => sizes[ size ] )
			.map(
				( size ) =>
					`${
						getQueryUpTo( settings ?? {}, size ) ??
						getResponsiveMediaQueries( settings )[ size ]
					}{${ selector }{--wp--display-as:${ sizes[ size ] }}}`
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
function DisplayAsControl( {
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
	return (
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

const getMax = ( settings: unknown, size?: string ) =>
	[ ...getViewportSizes( settings ), ...getContainerSizes( settings ) ].find(
		( { name } ) => `@${ name }` === size
	)?.max;

const isSpace = ( settings: unknown, size: string ) =>
	getContainerSizes( settings ).some( ( { name } ) => `@${ name }` === size );

/**
 * Returns the size from which on a block has a form.
 *
 * @param forms    The forms.
 * @param form     Name of the form.
 * @param styles   Styles of the block, or of its type.
 * @param settings The setting `viewport`.
 */
const getSizeOf = (
	forms: BlockForm[],
	form: string,
	styles: Styles,
	settings: unknown
) =>
	Object.keys( styles ?? {} )
		.filter(
			( name ) =>
				name.startsWith( '@' ) &&
				getFormOf( forms, styles, name ) === form
		)
		.sort(
			( a, b ) =>
				( getMax( settings, b ) ?? 0 ) - ( getMax( settings, a ) ?? 0 )
		)[ 0 ];

/**
 * Returns the styles of a block that has a form from a size on.
 *
 * @param forms     The forms.
 * @param form      Name of the form.
 * @param style     The styles.
 * @param size      The size, `never`, or undefined for what the theme has.
 * @param themeSize The size of the theme, if it has one.
 * @param settings  The setting `viewport`.
 */
export function setSizeOfForm(
	forms: BlockForm[],
	form: string,
	style: Styles,
	size: string | undefined,
	themeSize: string | undefined,
	settings: unknown
): Styles {
	const isDifferent = themeSize && size && size !== themeSize;
	// The one of the theme would win for all sizes between them.
	const isThemeSizeOff =
		isDifferent &&
		( size === NEVER ||
			isSpace( settings, size ) !== isSpace( settings, themeSize ) ||
			getMax( settings, size )! < getMax( settings, themeSize )! );
	const changes = [
		...( isThemeSizeOff ? [ [ themeSize, forms[ 0 ].name ] ] : [] ),
		...( size && size !== NEVER ? [ [ size, form ] ] : [] ),
	];
	return changes.reduce(
		( result, [ name, displayAs ] ) => ( {
			...result,
			[ name ]: { ...( result?.[ name ] as object ), displayAs },
		} ),
		withoutChoice( style ) as Styles
	);
}

/**
 * The controls for the form of a block: from which size on it has another one. While someone
 * designs a size, it is the form for that one.
 *
 * @param props            Component props.
 * @param props.forms      The forms.
 * @param props.style      The styles of the block, or of all blocks of a type.
 * @param props.themeStyle Styles that count without a choice.
 * @param props.size       The size that someone designs, if there is one.
 * @param props.settings   The setting `viewport`.
 * @param props.onChange   Gets the changed styles.
 */
export function DisplayAsFields( {
	forms,
	style,
	themeStyle,
	size,
	settings,
	onChange,
}: {
	forms: BlockForm[];
	style: Styles;
	themeStyle: Styles;
	size?: string;
	settings: unknown;
	onChange: ( style: Styles ) => void;
} ) {
	if ( size || style?.displayAs ) {
		// The form of this size, or else of the next larger one.
		const max = getMax( settings, size ) ?? 0;
		const larger = size
			? [
					...getViewportSizes( settings ),
					...getContainerSizes( settings ),
				]
					.filter(
						( { name, max: other = 0 } ) =>
							other > max &&
							isSpace( settings, `@${ name }` ) ===
								isSpace( settings, size )
					)
					.sort( ( a, b ) => a.max! - b.max! )
					.map(
						( { name } ) =>
							getFormOf( forms, style, `@${ name }` ) ??
							getFormOf( forms, themeStyle, `@${ name }` )
					)
					.find( Boolean )
			: undefined;
		const own = ( size ? style?.[ size ] : style ) as Styles;
		return (
			<DisplayAsControl
				forms={ forms }
				value={ getFormOf( forms, style, size ) }
				inherited={
					( size && getFormOf( forms, themeStyle, size ) ) ??
					larger ??
					( size ? getFormOf( forms, style ) : undefined ) ??
					getFormOf( forms, themeStyle ) ??
					forms[ 0 ].name
				}
				onChange={ ( displayAs ) => {
					const changed = { ...own, displayAs };
					onChange(
						cleanEmptyObject(
							size ? { ...style, [ size ]: changed } : changed
						) as Styles
					);
				} }
			/>
		);
	}

	return (
		<>
			{ forms.slice( 1 ).map( ( { name, label } ) => {
				const themeSize = getSizeOf(
					forms,
					name,
					themeStyle,
					settings
				);
				const isOff =
					themeSize &&
					getFormOf( forms, style, themeSize ) === forms[ 0 ].name;
				return (
					<SizeControl
						key={ name }
						label={ sprintf(
							/* translators: %s: Name of a form of a block, for example "Accordion" for tabs. The control asks for the screen size at which it starts, such as "Accordion at: Mobile". */
							__( '%s at' ),
							label
						) }
						value={
							getSizeOf( forms, name, style, settings ) ??
							( isOff ? NEVER : undefined )
						}
						themeSize={ themeSize }
						canOptOut
						onChange={ ( value ) =>
							onChange(
								setSizeOfForm(
									forms,
									name,
									style,
									value,
									themeSize,
									settings
								)
							)
						}
					/>
				);
			} ) }
		</>
	);
}

/**
 * The controls for a single block, in its layout panel.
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
				<DisplayAsFields
					forms={ forms }
					style={ style as Styles }
					themeStyle={ stylesOfType }
					size={ size }
					settings={ settings }
					onChange={ ( changed ) =>
						setAttributes( { style: changed as BlockStyle } )
					}
				/>
			</ToolsPanelItem>
		</InspectorControls>
	);
}

export default {
	edit: DisplayAsEdit,
	attributeKeys: [ 'style' ],
	hasSupport: ( name: string ) => getBlockForms( name ).length > 1,
};
