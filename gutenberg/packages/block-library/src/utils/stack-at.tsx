import {
	privateApis as blockEditorPrivateApis,
	useSettings,
	useStyleOverride,
} from '@wordpress/block-editor';
import { __experimentalToolsPanelItem as ToolsPanelItem } from '@wordpress/components';
import { privateApis as globalStylesEnginePrivateApis } from '@wordpress/global-styles-engine';
import { __, sprintf } from '@wordpress/i18n';
import { SelectControl } from '@wordpress/ui';
import { unlock } from '../lock-unlock';

/**
 * Where Columns and Media & Text put their parts below each other. The format is in
 * `wp-includes/block-supports/stack-at.php`, which does the same on the server.
 */
interface Size {
	name: string;
	label: string;
	max?: number;
}

const { useSpacePreview } = unlock( blockEditorPrivateApis );
const {
	getContainerRules,
	getContainerSizes,
	getQueryUpTo,
	getResponsiveMediaQueries,
	getViewportSizes,
} = unlock( globalStylesEnginePrivateApis ) as {
	getContainerRules: ( selector: string ) => string;
	getContainerSizes: ( settings: unknown ) => Size[];
	getQueryUpTo: ( settings: unknown, size: string ) => string | undefined;
	getResponsiveMediaQueries: (
		settings: unknown
	) => Record< string, string >;
	getViewportSizes: ( settings: unknown ) => Size[];
};

const getStackedCSS = ( blockName: string, selector: string ) =>
	blockName === 'core/columns'
		? `${ selector } { flex-wrap: wrap !important; } ${ selector } > .wp-block-column { flex-basis: 100% !important; }`
		: `${ selector } { grid-template-columns: 100% !important; } ${ selector } > .wp-block-media-text__media { grid-column: 1; grid-row: 1; } ${ selector } > .wp-block-media-text__content { grid-column: 1; grid-row: 2; }`;

/**
 * Shows on the canvas where the parts of a block are below each other.
 *
 * @param props           Options.
 * @param props.clientId  The block.
 * @param props.name      Name of the block type.
 * @param props.stackAt   The size of the block, if it has one.
 * @param props.isEnabled Whether the parts get below each other at all.
 * @return Whether a size replaces the fixed width of the stylesheet.
 */
export function useStackAt( {
	clientId,
	name,
	stackAt,
	isEnabled,
}: {
	clientId: string;
	name: string;
	stackAt?: string;
	isEnabled: boolean;
} ) {
	const [ viewport, themeSize ] = useSettings( 'viewport', 'layout.stackAt' );
	const size = stackAt ?? themeSize;
	const query =
		isEnabled && typeof size === 'string'
			? getQueryUpTo( viewport ?? {}, size )
			: undefined;
	const block = `[data-block="${ clientId }"]`;
	const css = query
		? `${ query }{${ getStackedCSS( name, `${ block }${ block }` ) }}`
		: undefined;
	useStyleOverride( { css: useSpacePreview( clientId, css ) } );
	useStyleOverride( {
		css: query?.startsWith( '@container' )
			? getContainerRules( block )
			: undefined,
	} );
	return !! query;
}

/**
 * The control for the size.
 *
 * @param props          Component props.
 * @param props.value    The size, if the block has one.
 * @param props.onChange Called with another size, or undefined.
 */
export function StackAtControl( {
	value,
	onChange,
}: {
	value?: string;
	onChange: ( value?: string ) => void;
} ) {
	const [ viewport, themeSize ] = useSettings( 'viewport', 'layout.stackAt' );
	const screens = getViewportSizes( viewport ).filter(
		( { name } ) => name !== 'desktop'
	);
	const sizes = [ ...screens, ...getContainerSizes( viewport ) ].filter(
		( { name } ) => getQueryUpTo( viewport ?? {}, `@${ name }` )
	);
	const themeLabel = sizes.find(
		( { name } ) => `@${ name }` === themeSize
	)?.label;

	const items = [
		{
			value: null,
			label: themeLabel
				? sprintf(
						/* translators: %s: Name of a screen size, for example "Tablet". */
						__( 'Default (%s)' ),
						themeLabel
					)
				: __( 'Default' ),
		},
		...sizes.map( ( { name, label, max } ) => ( {
			value: `@${ name }`,
			label: sprintf(
				/* translators: 1: Name of a size, for example "Tablet". 2: Width in pixels. */
				__( '%1$s (up to %2$d px)' ),
				label,
				Math.round( max! )
			),
		} ) ),
	];

	return (
		<ToolsPanelItem
			label={ __( 'Stack at' ) }
			isShownByDefault
			hasValue={ () => value !== undefined }
			onDeselect={ () => onChange( undefined ) }
		>
			<SelectControl
				label={ __( 'Stack at' ) }
				description={ __( 'Also at all smaller sizes.' ) }
				items={ items }
				value={
					items.find(
						( item ) => item.value === ( value ?? null )
					) ?? items[ 0 ]
				}
				onValueChange={ ( item ) =>
					onChange( item?.value ?? undefined )
				}
			/>
		</ToolsPanelItem>
	);
}

// Leaves room for the gap. Mirror of `_wp_get_column_width_styles()`.
function getColumnStyles( width: string ) {
	const share = Number.parseFloat( width );
	return width.endsWith( '%' )
		? `flex-basis: ${ +( share * 0.85 ).toFixed(
				2
			) }% !important; flex-grow: ${ share }; max-width: ${ width };`
		: `flex-basis: ${ width } !important; flex-grow: 0;`;
}

/**
 * Returns the CSS for the widths that a column has at sizes.
 *
 * Mirror of `_wp_render_column_widths()`.
 *
 * @param clientId The column.
 * @param style    Its style attribute.
 * @param viewport The setting `viewport`.
 * @return CSS.
 */
export function getColumnWidthCSS(
	clientId: string,
	style: Record< string, unknown > | undefined,
	viewport: unknown
) {
	const block = `[data-block="${ clientId }"]`.repeat( 5 );
	return Object.entries( getResponsiveMediaQueries( viewport ) )
		.map( ( [ size, query ] ) => {
			const width = (
				style?.[ size ] as
					{ layout?: { flexSize?: unknown } } | undefined
			 )?.layout?.flexSize;
			return typeof width === 'string' && Number.parseFloat( width ) >= 0
				? `${ query }{${ block } { ${ getColumnStyles( width ) } }}`
				: '';
		} )
		.join( '' );
}
