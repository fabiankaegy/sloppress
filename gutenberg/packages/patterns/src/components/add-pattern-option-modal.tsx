import { Button as WCButton, Modal } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { InputControl, RadioGroupControl, Stack } from '@wordpress/ui';
import type { AddPatternOptionModalProps } from './types';

const VISIBILITY = 'visibility';
const DESIGN = 'design';
// Names of options that exist cannot clash with the two types above.
const EXISTING = 'existing:';
const PRESET = 'preset:';

/**
 * Asks what kind of option to add to a block, and for the names in it.
 *
 * @param props                 Component props.
 * @param props.blockTitle      Title of the block.
 * @param props.existingOptions Options that only other blocks in the pattern have.
 * @param props.presets         Options that the theme defines.
 * @param props.onAdd           Called with the label and the choices of a new option.
 * @param props.onJoin          Called with the name of an option that exists.
 * @param props.onUsePreset     Called with the name of a preset.
 * @param props.onClose         Called to close the modal.
 */
export default function AddPatternOptionModal( {
	blockTitle,
	existingOptions,
	presets,
	onAdd,
	onJoin,
	onUsePreset,
	onClose,
}: AddPatternOptionModalProps ) {
	const [ type, setType ] = useState( VISIBILITY );
	const [ label, setLabel ] = useState< string >();
	const [ first, setFirst ] = useState< string >( __( 'Default' ) );
	const [ second, setSecond ] = useState( '' );

	const isDesign = type === DESIGN;
	const isNew = isDesign || type === VISIBILITY;
	const shownLabel =
		label ??
		( isDesign
			? ''
			: sprintf(
					/* translators: %s: Name of a block, for example "image". */
					__( 'Show %s' ),
					blockTitle.toLowerCase()
				) );
	const isValid =
		! isNew ||
		( !! shownLabel.trim() &&
			( ! isDesign || ( !! first.trim() && !! second.trim() ) ) );

	return (
		<Modal
			title={ __( 'Add option' ) }
			onRequestClose={ onClose }
			focusOnMount="firstContentElement"
			size="small"
		>
			<form
				onSubmit={ ( event ) => {
					event.preventDefault();
					if ( ! isValid ) {
						return;
					}
					if ( type.startsWith( PRESET ) ) {
						onUsePreset( type.slice( PRESET.length ) );
					} else if ( ! isNew ) {
						onJoin( type.slice( EXISTING.length ) );
					} else {
						onAdd(
							shownLabel.trim(),
							isDesign
								? [
										{ label: first.trim() },
										{ label: second.trim() },
									]
								: [
										{ label: __( 'Show' ) },
										{ label: __( 'Hide' ), hidden: true },
									]
						);
					}
					onClose();
				} }
			>
				<Stack direction="column" gap="xl">
					<RadioGroupControl
						label={ __( 'What can people choose?' ) }
						value={ type }
						onValueChange={ setType }
						items={ [
							{
								value: VISIBILITY,
								label: __( 'Show or hide this block' ),
							},
							{
								value: DESIGN,
								label: __( 'Between designs of this block' ),
							},
							...presets.map(
								( { name, label: presetLabel } ) => ( {
									value: PRESET + name,
									label: sprintf(
										/* translators: %s: Label of an option, for example "Background". */
										__( '“%s” from the theme' ),
										presetLabel
									),
								} )
							),
							...existingOptions.map(
								( { name, label: existingLabel } ) => ( {
									value: EXISTING + name,
									label: sprintf(
										/* translators: %s: Label of an option, for example "Background". */
										__( 'Change with “%s”' ),
										existingLabel
									),
								} )
							),
						] }
					/>
					{ isNew && (
						<InputControl
							label={ __( 'Label' ) }
							placeholder={
								isDesign ? __( 'Background' ) : undefined
							}
							value={ shownLabel }
							onValueChange={ setLabel }
						/>
					) }
					{ isDesign && (
						<>
							<InputControl
								label={ __( 'First choice' ) }
								description={ __(
									'The default. This is how the block looks now.'
								) }
								value={ first }
								onValueChange={ setFirst }
							/>
							<InputControl
								label={ __( 'Second choice' ) }
								description={ __(
									'You design it next, and you can add more.'
								) }
								value={ second }
								onValueChange={ setSecond }
							/>
						</>
					) }
					<Stack gap="sm" justify="end">
						<WCButton
							__next40pxDefaultSize
							variant="tertiary"
							onClick={ onClose }
						>
							{ __( 'Cancel' ) }
						</WCButton>
						<WCButton
							__next40pxDefaultSize
							variant="primary"
							type="submit"
							accessibleWhenDisabled
							disabled={ ! isValid }
						>
							{ __( 'Add' ) }
						</WCButton>
					</Stack>
				</Stack>
			</form>
		</Modal>
	);
}
