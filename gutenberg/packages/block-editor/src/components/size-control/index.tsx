import { privateApis as globalStylesEnginePrivateApis } from '@wordpress/global-styles-engine';
import { __, sprintf } from '@wordpress/i18n';
import { SelectControl } from '@wordpress/ui';
import { useSettings } from '../use-settings';
import { unlock } from '../../lock-unlock';

interface Size {
	name: string;
	label: string;
	max?: number;
}

const { getContainerSizes, getQueryUpTo, getViewportSizes } = unlock(
	globalStylesEnginePrivateApis
) as {
	getContainerSizes: ( settings: unknown ) => Size[];
	getQueryUpTo: ( settings: unknown, size: string ) => string | undefined;
	getViewportSizes: ( settings: unknown ) => Size[];
};

/** The value for a block that does not change, although the theme has a size for all of them. */
export const NEVER = 'never';

/**
 * Asks from which size on something is different, such as "Stack at: Tablet". The sizes are the
 * screens and spaces of the theme that have an end, because it counts for all smaller ones too.
 *
 * @param props           Component props.
 * @param props.label     The question, for example "Stack at".
 * @param props.value     Name of the size in styles, such as `@tablet`, if there is one.
 * @param props.themeSize The size of the theme, if it has one.
 * @param props.canOptOut Whether "Never" is a choice when the theme has a size.
 * @param props.hasSpaces Whether the space of the block is a choice too.
 * @param props.onChange  Called with another size, or undefined.
 */
export default function SizeControl( {
	label,
	value,
	themeSize,
	canOptOut = false,
	hasSpaces = true,
	onChange,
}: {
	label: string;
	value?: string;
	themeSize?: unknown;
	canOptOut?: boolean;
	hasSpaces?: boolean;
	onChange: ( value?: string ) => void;
} ) {
	const [ viewport ] = useSettings( 'viewport' );
	const sizes = [
		...getViewportSizes( viewport ).filter(
			( { name } ) => name !== 'desktop'
		),
		...( hasSpaces ? getContainerSizes( viewport ) : [] ),
	].filter( ( { name } ) => getQueryUpTo( viewport ?? {}, `@${ name }` ) );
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
		...sizes.map( ( { name, label: sizeLabel, max } ) => ( {
			value: `@${ name }`,
			label: sprintf(
				/* translators: 1: Name of a size, for example "Tablet". 2: Width in pixels. */
				__( '%1$s (up to %2$d px)' ),
				sizeLabel,
				Math.round( max! )
			),
		} ) ),
		...( canOptOut && themeLabel
			? [ { value: NEVER, label: __( 'Never' ) } ]
			: [] ),
	];

	return (
		<SelectControl
			label={ label }
			description={ __( 'Also at all smaller sizes.' ) }
			items={ items }
			value={
				items.find( ( item ) => item.value === ( value ?? null ) ) ??
				items[ 0 ]
			}
			onValueChange={ ( item ) => onChange( item?.value ?? undefined ) }
		/>
	);
}
