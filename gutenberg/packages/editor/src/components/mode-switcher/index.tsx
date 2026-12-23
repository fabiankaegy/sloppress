import { __ } from '@wordpress/i18n';
import { useSelect, useDispatch } from '@wordpress/data';
import { store as keyboardShortcutsStore } from '@wordpress/keyboard-shortcuts';
import {
	// eslint-disable-next-line @wordpress/use-recommended-components
	Menu,
} from '@wordpress/ui';
import type { ComponentProps } from 'react';
import { store as editorStore } from '../../store';
import { unlock } from '../../lock-unlock';

interface ModeOption {
	value: string;
	label: string;
	disabled?: boolean;
	info?: string;
	shortcut?: ComponentProps< typeof Menu.RadioItem >[ 'shortcut' ];
}

/**
 * Set of available mode options.
 */
const MODES: ModeOption[] = [
	{
		value: 'visual',
		label: __( 'Visual editor' ),
	},
	{
		value: 'fields',
		label: __( 'Fields' ),
	},
	{
		value: 'text',
		label: __( 'Code editor' ),
	},
];

function ModeSwitcher() {
	const {
		shortcut,
		isRichEditingEnabled,
		isCodeEditingEnabled,
		hasFieldsView,
		mode,
	} = useSelect(
		( select ) => ( {
			hasFieldsView: !! unlock( select( editorStore ) ).getFieldsView(),
			shortcut: select( keyboardShortcutsStore ).getKeyboardShortcut(
				'core/editor/toggle-mode'
			),
			isRichEditingEnabled:
				select( editorStore ).getEditorSettings().richEditingEnabled,
			isCodeEditingEnabled:
				select( editorStore ).getEditorSettings().codeEditingEnabled,
			mode: select( editorStore ).getEditorMode(),
		} ),
		[]
	);
	const { switchEditorMode, registerEditingView } = unlock(
		useDispatch( editorStore )
	);

	let selectedMode = mode;
	if ( ! isRichEditingEnabled && mode === 'visual' ) {
		selectedMode = 'text';
	}
	if ( ! isCodeEditingEnabled && mode === 'text' ) {
		selectedMode = 'visual';
	}

	const choices = MODES.filter(
		( { value } ) =>
			value !== 'fields' || ( hasFieldsView && ! registerEditingView )
	).map( ( choice ) => {
		if ( ! isCodeEditingEnabled && choice.value === 'text' ) {
			choice = {
				...choice,
				disabled: true,
			};
		}
		if ( ! isRichEditingEnabled && choice.value === 'visual' ) {
			choice = {
				...choice,
				disabled: true,
				info: __(
					'You can enable the visual editor in your profile settings.'
				),
			};
		}
		// The shortcut leads to the visual editor, and from there to the code.
		const shortcutMode = selectedMode === 'visual' ? 'text' : 'visual';
		if ( choice.value === shortcutMode && ! choice.disabled ) {
			return { ...choice, shortcut: shortcut ?? undefined };
		}
		return choice;
	} );

	return (
		<Menu.RadioGroup
			value={ selectedMode }
			onValueChange={ ( value ) => switchEditorMode( value ) }
		>
			<Menu.GroupLabel>{ __( 'Editor' ) }</Menu.GroupLabel>
			{ choices.map( ( choice ) => (
				<Menu.RadioItem
					key={ choice.value }
					value={ choice.value }
					disabled={ choice.disabled }
					shortcut={ choice.shortcut }
				>
					<Menu.ItemLabel>{ choice.label }</Menu.ItemLabel>
					{ !! choice.info && (
						<Menu.ItemDescription>
							{ choice.info }
						</Menu.ItemDescription>
					) }
				</Menu.RadioItem>
			) ) }
		</Menu.RadioGroup>
	);
}

export default ModeSwitcher;
