import { privateApis as blockEditorPrivateApis } from '@wordpress/block-editor';
import type { Block } from '@wordpress/blocks';
import { __ } from '@wordpress/i18n';
import { privateApis as globalStylesEnginePrivateApis } from '@wordpress/global-styles-engine';
import { getDevices, getRange } from '../../utils/device-type';
import type { DeviceType, ViewportSettings } from '../../utils/types';
import { unlock } from '../../lock-unlock';

const { getContainerSizes } = unlock( globalStylesEnginePrivateApis ) as {
	getContainerSizes: (
		settings?: ViewportSettings
	) => { name: string; label: string; min?: number; max?: number }[];
};
const { getBlockCustomStates } = unlock( blockEditorPrivateApis ) as {
	getBlockCustomStates: (
		name: string
	) => { name: string; label: string; selector: string }[];
};

type Attributes = Record< string, any >;

/** An option of a component, from `getPatternOptions()` of the patterns package. */
export interface PatternOptionOverview {
	name: string;
	label: string;
	isPreset: boolean;
	defaultValue: string;
	shownValue: string;
	choices: {
		value: string;
		label: string;
		hiddenIds: string[];
		hasAttributes: boolean;
	}[];
	clientIds: string[];
}

/** One way that a component can look. */
export interface Version {
	key: string;
	label: string;
	/** What it is about, such as the block that is in a state. */
	detail?: string;
	icon?: ReturnType< typeof getDevices >[ number ][ 'icon' ];
	/** The screen size, and the width of its screen in pixels. */
	device: DeviceType;
	width: number;
	/** The width of the component, if it is in a space that the theme names. */
	componentWidth?: number;
	/** The smallest and the largest screen that shows it. */
	range?: [ number | undefined, number | undefined ];
	/** Whether someone gave a state another look. */
	isDesigned?: boolean;
	/** The block that is in a state. */
	state?: { clientId: string; name: string; selector: string };
	/** Choices of options. The other options have their default. */
	choices?: Choice[];
	/** The post that it shows, if it is not the one of all versions. */
	content?: PostContent;
}

export interface PostContent {
	id: number;
	postType: string;
}

export interface Choice {
	option: string;
	value: string;
	isDefault: boolean;
	/** The blocks that have the option. */
	clientIds: string[];
	/** The blocks that the choice leaves out. */
	hiddenIds: string[];
	/** Whether the blocks have other attributes, so that they have to render again. */
	hasAttributes: boolean;
	/** Whether the choice is the one of the theme, and not only of this component. */
	isPreset: boolean;
}

export interface VersionGroup {
	name: string;
	label: string;
	/** What people have to know about the row. */
	detail?: string;
	versions: Version[];
}

// A normal window on a laptop, for a theme that says nothing else.
const DESKTOP_WIDTH = 1280;

/**
 * Returns the width that shows a screen size. It is a common one in the middle for the desktop,
 * and the limit for the others, as in the preview of the editor.
 * @param root0
 * @param root0.type
 * @param root0.min
 * @param root0.max
 */
function getScreenWidth( {
	type,
	min = 0,
	max,
}: Pick< ReturnType< typeof getDevices >[ number ], 'type' | 'min' | 'max' > ) {
	if ( type === 'Desktop' ) {
		return Math.max(
			Math.floor( min ) + 1,
			Math.min( DESKTOP_WIDTH, max ? Math.ceil( max ) - 1 : Infinity )
		);
	}
	// Zooming in the browser rounds the width of a frame, so it is not the limit itself.
	return max === undefined || min > DESKTOP_WIDTH ? min + 1 : max - 1;
}

/**
 * Returns the screen sizes of the theme, from large to small.
 *
 * @param viewport The setting `viewport` of the theme.
 */
export const getSizes = ( viewport?: ViewportSettings ): Version[] =>
	getDevices( viewport ).map( ( device ) => ( {
		key: device.type,
		label: device.label,
		detail: device.range,
		range: [ device.first, device.last ],
		icon: device.icon,
		device: device.type,
		width: getScreenWidth( device ),
	} ) );

// All blocks that belong to the component. Those in another component belong to that one.
const getOwnBlocks = ( blocks: Block[] ): Block[] =>
	blocks.flatMap( ( block ) => [
		block,
		...( block.name === 'core/block'
			? []
			: getOwnBlocks( block.innerBlocks ) ),
	] );

/**
 * Whether a block looks different in a state, or something in it does not show then.
 *
 * @param block The block.
 * @param name  The name of the state.
 */
const isDesigned = ( block: Block, name: string ) =>
	!! ( block.attributes as Attributes ).style?.[ name ] ||
	getOwnBlocks( block.innerBlocks ).some(
		( { attributes } ) =>
			( attributes as Attributes ).metadata?.blockVisibility?.states?.[
				block.name
			]?.[ name ] !== undefined
	);

/**
 * Returns the keys of the screen sizes that a block has styles for, or does not show at.
 *
 * @param blocks The blocks of the component.
 * @param sizes  The screen sizes.
 */
export function getDesignedSizes( blocks: Block[], sizes: Version[] ) {
	const ownBlocks = getOwnBlocks( blocks ).map(
		( { attributes } ) => attributes as Attributes
	);
	return sizes
		.map( ( { key } ) => key )
		.filter( ( key ) =>
			ownBlocks.some(
				( { style, metadata } ) =>
					style?.[ `@${ key.toLowerCase() }` ] ||
					metadata?.blockVisibility?.viewport?.[
						key.toLowerCase()
					] === false
			)
		);
}

/**
 * Returns the states of the blocks. Several blocks of a type, such as the items of an accordion,
 * have the same ones, so only one of them shows it: the first that someone designed.
 *
 * A state shows at the desktop size. It only has another version for a size when someone designed
 * it there.
 *
 * @param blocks        The blocks of the component.
 * @param sizes         The screen sizes.
 * @param getBlockTitle Returns the name of a block.
 */
export function getStates(
	blocks: Block[],
	sizes: Version[],
	getBlockTitle: ( block: Block ) => string
): Version[] {
	const desktop = sizes.find( ( { device } ) => device === 'Desktop' )!;
	const byState = new Map<
		string,
		{ block: Block; label: string; selector: string }
	>();
	for ( const block of getOwnBlocks( blocks ) ) {
		for ( const { name, label, selector } of getBlockCustomStates(
			block.name
		) ) {
			const key = `${ block.name } ${ name }`;
			const known = byState.get( key );
			if (
				! known ||
				( ! isDesigned( known.block, name ) &&
					isDesigned( block, name ) )
			) {
				byState.set( key, { block, label, selector } );
			}
		}
	}
	return [ ...byState ].flatMap( ( [ key, { block, label, selector } ] ) => {
		const name = key.split( ' ' )[ 1 ];
		const version = {
			label,
			detail: getBlockTitle( block ),
			icon: undefined,
			range: undefined,
			state: { clientId: block.clientId, name, selector },
			isDesigned:
				isDesigned( block, name ) ||
				sizes.some(
					( { device } ) =>
						( block.attributes as Attributes ).style?.[
							`@${ device.toLowerCase() }`
						]?.[ name ]
				),
		};
		return [
			{ ...desktop, ...version, key: `${ key } ${ block.clientId }` },
			...sizes
				.filter(
					( { device } ) =>
						( block.attributes as Attributes ).style?.[
							`@${ device.toLowerCase() }`
						]?.[ name ]
				)
				.map( ( size ) => ( {
					...size,
					...version,
					detail: size.label,
					key: `${ key } ${ block.clientId } ${ size.device }`,
				} ) ),
		];
	} );
}

/**
 * Returns the spaces of the theme that a block has styles for. For a card, these say more than the
 * screen: in a sidebar it is narrow, however large the screen is.
 *
 * @param blocks   The blocks of the component.
 * @param viewport The setting `viewport` of the theme.
 * @param size     The version with the screen size to show them at.
 */
export function getSpaces(
	blocks: Block[],
	viewport: ViewportSettings | undefined,
	size: Version
): Version[] {
	const ownBlocks = getOwnBlocks( blocks );
	return getContainerSizes( viewport ).flatMap(
		( { name, label, min, max } ) => {
			const owner = ownBlocks.find( ( block ) =>
				isDesigned( block, `@${ name }` )
			);
			return owner
				? {
						...size,
						key: `space ${ name }`,
						label,
						detail: getRange( min && Math.floor( min ) + 1, max ),
						icon: undefined,
						range: undefined,
						componentWidth: Math.floor( max ?? min! + 1 ),
						state: {
							clientId: owner.clientId,
							name: `@${ name }`,
							selector: '',
						},
					}
				: [];
		}
	);
}

/**
 * Returns a row for each option, with all of its choices. The other options have their default
 * in it, so ten choices of three options are ten versions, and not every combination.
 *
 * @param options The options of the component.
 * @param size    The version with the screen size to show them at.
 */
export const getOptionGroups = (
	options: PatternOptionOverview[],
	size: Version
): VersionGroup[] =>
	options.map( ( { name, label, defaultValue, ...option } ) => ( {
		name: `option ${ name }`,
		label,
		versions: option.choices.map( ( { value, ...choice } ) => ( {
			...size,
			key: getChoicesKey( { [ name ]: value } ),
			label: choice.label,
			detail: value === defaultValue ? __( 'Default' ) : undefined,
			icon: undefined,
			choices: [
				{
					...choice,
					option: name,
					value,
					isDefault: value === defaultValue,
					clientIds: option.clientIds,
					isPreset: option.isPreset,
					hasAttributes:
						choice.hasAttributes && value !== defaultValue,
				},
			],
		} ) ),
	} ) );

/**
 * Returns the key of the version with some choices.
 *
 * @param choices The value of the choice, by the name of the option.
 */
export const getChoicesKey = ( choices: Record< string, string > ) =>
	`choices ${ JSON.stringify( Object.entries( choices ).sort() ) }`;

/**
 * Returns the version that has the choices of several others at once.
 *
 * @param groups  The rows of the options.
 * @param choices The value of the choice, by the name of the option.
 * @return The version, or nothing when a choice does not exist anymore.
 */
export function getCombination(
	groups: VersionGroup[],
	choices: Record< string, string >
): Version | undefined {
	const parts = Object.entries( choices ).map( ( [ name, value ] ) =>
		groups
			.find( ( group ) => group.name === `option ${ name }` )
			?.versions.find(
				( { key } ) => key === getChoicesKey( { [ name ]: value } )
			)
	);
	return parts.length && parts.every( ( part ) => !! part )
		? {
				...parts[ 0 ],
				key: getChoicesKey( choices ),
				label: parts.map( ( { label } ) => label ).join( ', ' ),
				detail: undefined,
				choices: parts.flatMap( ( part ) => part.choices! ),
			}
		: undefined;
}
