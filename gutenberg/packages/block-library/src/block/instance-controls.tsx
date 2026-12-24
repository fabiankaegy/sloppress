import {
	InspectorControls,
	privateApis as blockEditorPrivateApis,
	store as blockEditorStore,
	useSettings,
} from '@wordpress/block-editor';
import type { Block } from '@wordpress/blocks';
import {
	ColorPalette,
	PanelBody,
	__experimentalToggleGroupControl as ToggleGroupControl,
	__experimentalToggleGroupControlOption as ToggleGroupControlOption,
	__experimentalToolsPanel as ToolsPanel,
	__experimentalToolsPanelItem as ToolsPanelItem,
} from '@wordpress/components';
import { useDispatch, useRegistry, useSelect } from '@wordpress/data';
import { useMemo } from '@wordpress/element';
import { privateApis as globalStylesEnginePrivateApis } from '@wordpress/global-styles-engine';
import { __, _n, sprintf } from '@wordpress/i18n';
import { privateApis as patternsPrivateApis } from '@wordpress/patterns';
import {
	Fieldset,
	Notice,
	SelectControl,
	Stack,
	SwitchControl,
} from '@wordpress/ui';
import {
	getOptionValue,
	getPatternOptions,
	getSlotsOutsideLimits,
	parseSlots,
} from './instance';
import {
	addSharedOptions,
	getOptionOwner,
	getParentSlot,
	getSharingSlots,
} from './shared-options';
import { getLostContent } from './lost-content';
import LostContentNotice from './lost-content-notice';
import { unlock } from '../lock-unlock';
import { useToolsPanelDropdownMenuProps } from '../utils/hooks';
import type { PatternOption } from './instance';
import type { BlockAttributes, ReusableBlockEditProps } from './types';

const {
	expandPatternPresets,
	getOptionPresets,
	getPatternRecord,
	getRecordBlocks,
} = unlock( patternsPrivateApis );
const { globalStylesDataKey } = unlock( blockEditorPrivateApis );
const { getVariationStyle } = unlock( globalStylesEnginePrivateApis );

type Color = { slug: string; color: string };

/**
 * Returns the colors that stand for the choices of an option.
 *
 * @param option         The option.
 * @param option.choices Its choices.
 * @param option.isColor Whether they only change colors and block styles.
 *
 * @return The color of each choice, or nothing if they are not about colors.
 */
export function useChoiceColors( { choices, isColor }: PatternOption ) {
	const palettes = useSettings(
		'color.palette.custom',
		'color.palette.theme',
		'color.palette.default'
	) as Array< Color[] | undefined >;
	const styles = useSelect(
		( select ) =>
			(
				select( blockEditorStore ).getSettings() as Record<
					symbol,
					unknown
				>
			 )[ globalStylesDataKey ],
		[]
	);
	if ( ! isColor ) {
		return;
	}

	const getPresetColor = ( preset?: string ) =>
		palettes
			.flatMap( ( palette ) => palette ?? [] )
			.find( ( { slug } ) => slug === preset )?.color;
	const colors = choices.map( ( { color, style } ) => {
		// A background color of the block itself wins over the one of its style.
		if ( color || ! style ) {
			return getPresetColor( color );
		}
		const background = getVariationStyle(
			{ styles },
			style.blockName,
			style.name
		)?.color?.background;
		if ( typeof background !== 'string' ) {
			return undefined;
		}
		const [ , preset ] =
			background.match( /^var.*\bcolor(?:--|\|)([\w-]+)/ ) ?? [];
		return preset ? getPresetColor( preset ) : background;
	} );
	return colors.every( ( color ) => color )
		? ( colors as string[] )
		: undefined;
}

interface OptionControlProps {
	option: PatternOption;
	value: string;
	description?: string;
	onChange: ( value: string ) => void;
}

// Segments are equally wide, and the sidebar has room for about this many characters.
const MAX_SEGMENTS = 3;
const MAX_CHARACTERS = 30;

export function OptionControl( {
	option,
	value,
	description,
	onChange,
}: OptionControlProps ) {
	const { label, choices } = option;
	const colors = useChoiceColors( option );

	// The option shows or hides something, and nothing else.
	const shown = choices.find( ( { hides } ) => ! hides );
	const hidden = choices.find( ( { hides } ) => hides );
	if ( choices.length === 2 && shown && hidden ) {
		return (
			<SwitchControl
				label={ label }
				description={ description }
				checked={ value === shown.value }
				onCheckedChange={ ( isShown ) =>
					onChange( isShown ? shown.value : hidden.value )
				}
			/>
		);
	}

	if ( colors ) {
		return (
			<Fieldset.Root>
				<Fieldset.Legend>
					{ sprintf(
						/* translators: 1: Label of an option, for example "Background". 2: Name of the selected color. */
						__( '%1$s: %2$s' ),
						label,
						choices.find( ( choice ) => choice.value === value )
							?.label ?? value
					) }
				</Fieldset.Legend>
				{ description && (
					<Fieldset.Description>{ description }</Fieldset.Description>
				) }
				<ColorPalette
					aria-label={ label }
					colors={ choices.map( ( choice, index ) => ( {
						name: choice.label,
						slug: choice.value,
						color: colors[ index ],
					} ) ) }
					selectedSlug={ value }
					onChange={ ( color, index, slug ) =>
						onChange( slug ?? choices[ 0 ].value )
					}
					disableCustomColors
					clearable={ false }
				/>
			</Fieldset.Root>
		);
	}

	const longest = Math.max(
		...choices.map( ( choice ) => choice.label.length )
	);
	if (
		choices.length <= MAX_SEGMENTS &&
		choices.length * longest <= MAX_CHARACTERS
	) {
		return (
			<ToggleGroupControl
				isBlock
				label={ label }
				help={ description }
				value={ value }
				onChange={ ( next ) => onChange( next as string ) }
			>
				{ choices.map( ( choice ) => (
					<ToggleGroupControlOption
						key={ choice.value }
						value={ choice.value }
						label={ choice.label }
					/>
				) ) }
			</ToggleGroupControl>
		);
	}

	return (
		<SelectControl
			label={ label }
			description={ description }
			items={ choices }
			value={ choices.find( ( choice ) => choice.value === value ) }
			onValueChange={ ( choice ) => onChange( choice!.value! ) }
		/>
	);
}

/**
 * Returns the options of an instance: the ones of the pattern, and the ones that its slots
 * set for the patterns in them.
 *
 * @param patternBlocks Blocks of the pattern.
 * @param slots         Blocks that the instance has in its slots.
 *
 * @return The options.
 */
export function useInstanceOptions(
	patternBlocks: Block[],
	slots?: BlockAttributes[ 'slots' ]
) {
	const optionPresets = useSelect(
		( select ) =>
			getOptionPresets( select( blockEditorStore ).getSettings() ),
		[]
	);
	const sharingSlots = useMemo(
		() => getSharingSlots( patternBlocks, parseSlots( slots ) ),
		[ patternBlocks, slots ]
	);
	const refs = useMemo(
		() => [ ...new Set( sharingSlots.flatMap( ( slot ) => slot.refs ) ) ],
		[ sharingSlots ]
	);
	const records = useSelect(
		( select ) => refs.map( ( ref ) => getPatternRecord( select, ref ) ),
		[ refs ]
	);
	return useMemo(
		() =>
			addSharedOptions(
				getPatternOptions( patternBlocks ),
				sharingSlots,
				new Map(
					refs.map( ( ref, index ) => [
						ref,
						expandPatternPresets(
							getRecordBlocks( records[ index ] ),
							optionPresets
						),
					] )
				)
			),
		[ patternBlocks, sharingSlots, refs, records, optionPresets ]
	);
}

interface ControlsProps {
	clientId: string;
	/** Blocks of the pattern. */
	patternBlocks: Block[];
	/** Blocks of the instance. */
	blocks: Block[];
	attributes: BlockAttributes;
	setAttributes: ReusableBlockEditProps[ 'setAttributes' ];
}

function Controls( {
	clientId,
	patternBlocks,
	blocks,
	attributes: { content, options: values, slots },
	setAttributes,
}: ControlsProps ) {
	const registry = useRegistry();
	const { selectBlock, updateBlockAttributes } =
		useDispatch( blockEditorStore );
	const dropdownMenuProps = useToolsPanelDropdownMenuProps();
	const { parentSlotName, sharedOptions } = useSelect(
		( select ) => {
			const parentSlot = getParentSlot( select, clientId );
			return {
				parentSlotName: parentSlot?.name,
				sharedOptions: parentSlot?.sharedOptions,
			};
		},
		[ clientId ]
	);
	const options = useInstanceOptions( patternBlocks, slots );
	const lostContent = useMemo(
		() => getLostContent( patternBlocks, blocks, { content, slots } ),
		[ patternBlocks, blocks, content, slots ]
	);
	const isShared = ( { name }: PatternOption ) =>
		!! sharedOptions && name in sharedOptions;

	const notices = getSlotsOutsideLimits( blocks ).map(
		( { name, min, max } ) =>
			min !== undefined
				? sprintf(
						/* translators: 1: Name of an area in a pattern. 2: Number of items. */
						_n(
							'“%1$s” needs at least %2$d item.',
							'“%1$s” needs at least %2$d items.',
							min
						),
						name,
						min
					)
				: sprintf(
						/* translators: 1: Name of an area in a pattern. 2: Number of items. */
						_n(
							'“%1$s” is made for %2$d item at most. All of them still show.',
							'“%1$s” is made for %2$d items at most. All of them still show.',
							max!
						),
						name,
						max!
					)
	);
	const hasNotices = lostContent.length > 0 || notices.length > 0;

	if ( ! options.length && ! hasNotices ) {
		return null;
	}

	const setOption = ( option: PatternOption, value: string ) => {
		// An option can replace or remove the selected block inside of the pattern.
		selectBlock( clientId, null );

		if ( isShared( option ) ) {
			const { select } = registry;
			const ownerId = getOptionOwner( select, clientId, option.name );
			const owner = select( blockEditorStore ).getBlockAttributes(
				ownerId
			) as BlockAttributes | null;
			updateBlockAttributes( ownerId, {
				options: { ...owner?.options, [ option.name ]: value },
			} );
			return;
		}

		const { [ option.name ]: previous, ...next } = values ?? {};
		// The default is not stored, so that the pattern can change it.
		if ( value !== getOptionValue( option ) ) {
			next[ option.name ] = value;
		}
		setAttributes( {
			options: Object.keys( next ).length ? next : undefined,
		} );
	};

	return (
		<InspectorControls group="content">
			{ hasNotices && (
				<PanelBody name="notices">
					<Stack direction="column" gap="lg">
						{ lostContent.map( ( item ) => (
							<LostContentNotice
								key={ `${ item.type }/${ item.name }` }
								clientId={ clientId }
								lostContent={ item }
								attributes={ { content, slots } }
								setAttributes={ setAttributes }
							/>
						) ) }
						{ notices.map( ( notice ) => (
							<Notice.Root key={ notice } intent="warning">
								<Notice.Description>
									{ notice }
								</Notice.Description>
							</Notice.Root>
						) ) }
					</Stack>
				</PanelBody>
			) }
			{ options.length > 0 && (
				<ToolsPanel
					name="options"
					label={ __( 'Options' ) }
					panelId={ clientId }
					resetAll={ () => {
						selectBlock( clientId, null );
						setAttributes( { options: undefined } );
					} }
					dropdownMenuProps={ dropdownMenuProps }
				>
					{ options.map( ( option ) => {
						const shared = isShared( option );
						const value = getOptionValue(
							option,
							shared ? sharedOptions : values
						);
						const defaultValue = getOptionValue( option );
						return (
							<ToolsPanelItem
								key={ option.name }
								label={ option.label }
								panelId={ clientId }
								isShownByDefault
								// The instance around it can reset a shared one.
								hasValue={ () =>
									! shared && value !== defaultValue
								}
								onDeselect={ () =>
									setOption( option, defaultValue )
								}
							>
								<OptionControl
									option={ option }
									value={ value }
									description={
										shared
											? sprintf(
													/* translators: %s: Name of an area in a pattern, for example "Members". */
													__(
														'The same for everything in “%s”.'
													),
													parentSlotName!
												)
											: undefined
									}
									onChange={ ( next ) =>
										setOption( option, next )
									}
								/>
							</ToolsPanelItem>
						);
					} ) }
				</ToolsPanel>
			) }
		</InspectorControls>
	);
}

/**
 * The options of a pattern instance, and notices about blocks that the pattern has no
 * place for anymore, and about slots with too few or too many items.
 *
 * @param props               Component props.
 * @param props.clientId      Client ID of the instance.
 * @param props.patternBlocks Blocks of the pattern.
 * @param props.blocks        Blocks of the instance.
 * @param props.attributes    Attributes of the instance.
 * @param props.setAttributes Sets attributes of the instance.
 */
export default function PatternInstanceControls( props: ControlsProps ) {
	const { clientId } = props;
	// An instance in a slot has its own options. They must not mix with the ones of the
	// pattern around it, which also shows its controls while something in it is selected.
	const isInspected = useSelect(
		( select ) => {
			const { getSelectedBlockClientId, getParentSectionBlock } = unlock(
				select( blockEditorStore )
			);
			const selected = getSelectedBlockClientId();
			return (
				selected === clientId ||
				getParentSectionBlock( selected ) === clientId
			);
		},
		[ clientId ]
	);
	return isInspected ? <Controls { ...props } /> : null;
}
