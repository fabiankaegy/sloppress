import { __experimentalInspectorPopoverHeader as InspectorPopoverHeader } from '@wordpress/block-editor';
import {
	Button as WCButton,
	Dropdown,
	DropdownMenu,
	MenuGroup,
	MenuItem,
	__experimentalItem as WCItem,
} from '@wordpress/components';
import { useViewportMatch } from '@wordpress/compose';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { check, moreVertical } from '@wordpress/icons';
import {
	Fieldset,
	InputControl,
	InputLayout,
	RadioGroupControl,
	Stack,
	SwitchControl,
	Text,
} from '@wordpress/ui';
import {
	getDefaultChoice,
	getUniqueSlug,
	isVisibilityOption,
	setDefaultChoice,
} from '../api/pattern-options';
import type { PatternChoice } from '../api/pattern-options';
import type {
	PatternOptionChangeSettings,
	PatternOptionItemProps,
} from './types';

type ContentProps = Pick< PatternOptionItemProps, 'option' | 'onChange' >;

function Choices( { option, onChange }: ContentProps ) {
	const { choices } = option;
	const { value: defaultValue } = getDefaultChoice( option );
	const [ newLabel, setNewLabel ] = useState( '' );

	const changeChoice = (
		value: string,
		changes: Partial< PatternChoice >,
		settings: PatternOptionChangeSettings
	) =>
		onChange(
			( current ) => ( {
				...current,
				choices: current.choices.map( ( choice ) =>
					choice.value === value ? { ...choice, ...changes } : choice
				),
			} ),
			settings
		);

	const makeDefault = ( value: string ) =>
		onChange( ( current ) => setDefaultChoice( current, value ), {
			show: value,
		} );

	const addChoice = () => {
		const label = newLabel.trim();
		if ( ! label ) {
			return;
		}
		const value = getUniqueSlug(
			label,
			choices.map( ( choice ) => choice.value ),
			'choice'
		);
		onChange(
			( current ) => ( {
				...current,
				choices: [ ...current.choices, { value, label } ],
			} ),
			{ show: value }
		);
		setNewLabel( '' );
	};

	return (
		<Fieldset.Root>
			<Fieldset.Legend>{ __( 'Choices' ) }</Fieldset.Legend>
			<Stack direction="column" gap="sm">
				{ choices.map( ( { value, label, hidden }, index ) => {
					const shownLabel = label ?? value;
					const state = [
						value === defaultValue && __( 'Default' ),
						hidden && __( 'Hidden' ),
					].filter( Boolean );
					return (
						<Stack key={ value } gap="xs" align="center">
							<InputControl
								className="patterns-option__choice"
								label={ sprintf(
									/* translators: %d: Number of a choice in a list. */
									__( 'Choice %d' ),
									index + 1
								) }
								hideLabelFromVision
								value={ label ?? '' }
								placeholder={ value }
								suffix={
									state.length > 0 && (
										<InputLayout.Slot>
											<Text className="patterns-option__state">
												{ state.join( ', ' ) }
											</Text>
										</InputLayout.Slot>
									)
								}
								onValueChange={ ( next ) =>
									changeChoice(
										value,
										{ label: next || undefined },
										{ isTyping: true }
									)
								}
							/>
							<DropdownMenu
								icon={ moreVertical }
								label={ sprintf(
									/* translators: %s: Label of a choice, for example "Grey". */
									__( 'Options for “%s”' ),
									shownLabel
								) }
								toggleProps={ { size: 'compact' } }
								popoverProps={ { placement: 'bottom-end' } }
							>
								{ ( { onClose } ) => (
									<>
										<MenuGroup>
											<MenuItem
												disabled={
													value === defaultValue
												}
												onClick={ () => {
													makeDefault( value );
													onClose();
												} }
											>
												{ __( 'Make default' ) }
											</MenuItem>
											<MenuItem
												role="menuitemcheckbox"
												isSelected={ !! hidden }
												icon={ hidden ? check : null }
												onClick={ () => {
													changeChoice(
														value,
														{
															hidden:
																! hidden ||
																undefined,
														},
														{
															isOnlyThisBlock: true,
														}
													);
													onClose();
												} }
											>
												{ __( 'Hide this block' ) }
											</MenuItem>
										</MenuGroup>
										<MenuGroup>
											<MenuItem
												// An option needs a default, and something else to choose.
												disabled={
													choices.length < 3 ||
													value === defaultValue
												}
												onClick={ () => {
													onChange(
														( current ) => ( {
															...current,
															choices:
																current.choices.filter(
																	(
																		choice
																	) =>
																		choice.value !==
																		value
																),
														} ),
														{ removed: value }
													);
													onClose();
												} }
											>
												{ __( 'Remove' ) }
											</MenuItem>
										</MenuGroup>
									</>
								) }
							</DropdownMenu>
						</Stack>
					);
				} ) }
				<form
					onSubmit={ ( event ) => {
						event.preventDefault();
						addChoice();
					} }
				>
					<Stack gap="xs" align="center">
						<InputControl
							className="patterns-option__choice"
							label={ __( 'New choice' ) }
							hideLabelFromVision
							placeholder={ __( 'New choice' ) }
							value={ newLabel }
							onValueChange={ setNewLabel }
						/>
						<WCButton
							__next40pxDefaultSize
							type="submit"
							variant="secondary"
							aria-label={ __( 'Add choice' ) }
							accessibleWhenDisabled
							disabled={ ! newLabel.trim() }
						>
							{ __( 'Add' ) }
						</WCButton>
					</Stack>
				</form>
			</Stack>
		</Fieldset.Root>
	);
}

/**
 * The choices of a preset. The theme defines them, so only the default is up to the pattern.
 */
function PresetChoices( { option, onChange }: ContentProps ) {
	const { value: defaultValue } = getDefaultChoice( option );
	return (
		<>
			<RadioGroupControl
				label={ __( 'Default choice' ) }
				description={ __(
					'The choices come from the theme, so other patterns can have the same ones.'
				) }
				value={ defaultValue }
				onValueChange={ ( value ) =>
					onChange(
						( current ) => setDefaultChoice( current, value ),
						{ show: value }
					)
				}
				items={ option.choices.map( ( { value, label } ) => ( {
					value,
					label: label ?? value,
				} ) ) }
			/>
			<WCButton
				__next40pxDefaultSize
				className="patterns-option__detach"
				variant="tertiary"
				onClick={ () =>
					onChange( ( { preset, ...current } ) => current )
				}
			>
				{ __( 'Change choices for this pattern' ) }
			</WCButton>
		</>
	);
}

/**
 * An option of a block, as a row that opens its settings.
 *
 * @param props          Component props.
 * @param props.name     Name of the option.
 * @param props.option   The option.
 * @param props.isShared Whether other blocks have the option too.
 * @param props.onChange Changes the option.
 * @param props.onRemove Removes the option from the block.
 */
export default function PatternOptionItem( {
	name,
	option,
	isShared,
	onChange,
	onRemove,
}: PatternOptionItemProps ) {
	const isMobile = useViewportMatch( 'medium', '<' );
	const { label, choices } = option;
	const isVisibility = isVisibilityOption( option );
	const ChoicesControl = option.preset ? PresetChoices : Choices;
	const isHidden = !! getDefaultChoice( option ).hidden;

	let summary = choices
		.map( ( choice ) => choice.label ?? choice.value )
		.join( ', ' );
	if ( isVisibility ) {
		summary = isHidden ? __( 'Hidden' ) : __( 'Shown' );
	}

	let help: string | undefined;
	if ( isVisibility ) {
		help = __( 'Each instance gets a switch to show or hide this block.' );
	} else if ( ! option.preset ) {
		help = __(
			'Pick a choice in the block toolbar, then style the block for it.'
		);
	}

	return (
		<Dropdown
			className="patterns-option"
			popoverProps={
				isMobile
					? undefined
					: { placement: 'left-start', offset: 36, shift: true }
			}
			renderToggle={ ( { isOpen, onToggle } ) => (
				<WCItem onClick={ onToggle } aria-expanded={ isOpen }>
					<Stack gap="md" align="center" justify="space-between">
						<span>{ label ?? name }</span>
						<Text className="patterns-option__summary">
							{ summary }
						</Text>
					</Stack>
				</WCItem>
			) }
			renderContent={ ( { onClose } ) => (
				<Stack
					className="patterns-option__content"
					direction="column"
					gap="lg"
				>
					<InspectorPopoverHeader
						title={ label ?? name }
						help={ help }
						onClose={ onClose }
					/>
					<InputControl
						label={ __( 'Label' ) }
						value={ label ?? '' }
						placeholder={ name }
						onValueChange={ ( next ) =>
							onChange(
								( current ) => ( {
									...current,
									label: next || undefined,
								} ),
								{ isTyping: true }
							)
						}
					/>
					{ isVisibility ? (
						<SwitchControl
							label={ __( 'Hidden by default' ) }
							checked={ isHidden }
							onCheckedChange={ ( isChecked ) =>
								onChange( ( current ) =>
									setDefaultChoice(
										current,
										current.choices.find(
											( { hidden } ) =>
												!! hidden === isChecked
										)!.value
									)
								)
							}
						/>
					) : (
						<ChoicesControl
							option={ option }
							onChange={ onChange }
						/>
					) }
					<WCButton
						__next40pxDefaultSize
						className="patterns-option__remove"
						variant="tertiary"
						isDestructive
						onClick={ onRemove }
					>
						{ isShared
							? __( 'Remove from this block' )
							: __( 'Remove option' ) }
					</WCButton>
				</Stack>
			) }
		/>
	);
}
