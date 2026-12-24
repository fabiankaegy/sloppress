import { __ } from '@wordpress/i18n';
import { useDispatch, useSelect } from '@wordpress/data';
import { useViewportMatch } from '@wordpress/compose';
import { useEffect } from '@wordpress/element';
import {
	Button as WCButton,
	Path,
	SVG,
	ToolbarItem,
} from '@wordpress/components';
import { store as blockEditorStore } from '@wordpress/block-editor';
import { formInput, pencil } from '@wordpress/icons';
import { store as preferencesStore } from '@wordpress/preferences';
import {
	// eslint-disable-next-line @wordpress/use-recommended-components
	Menu,
} from '@wordpress/ui';
import { store as editorStore } from '../../store';
import type { EditingMode } from '../../store/types';
import { unlock } from '../../lock-unlock';

const cursor = (
	<SVG xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
		<Path d="M9.4 20.5L5.2 3.8l14.6 9-2 .3c-.2 0-.4.1-.7.1-.9.2-1.6.3-2.2.5-.8.3-1.4.5-1.8.8-.4.3-.8.8-1.3 1.5-.4.5-.8 1.2-1.2 2l-.3.6-.9 1.9zM7.6 7.1l2.4 9.3c.2-.4.5-.8.8-1.1.6-.8 1.1-1.4 1.6-1.8.5-.4 1.3-.8 2.2-1.1l1.2-.3-8.2-5z" />
	</SVG>
);

/**
 * Whether the toolbar has space for the switcher. It is in the Options menu
 * otherwise, for example on phones.
 */
function useIsInToolbar() {
	const isMobileViewport = useViewportMatch( 'mobile' );
	const isWideViewport = useViewportMatch( 'wide' );
	const showIconLabels = useSelect(
		( select ) =>
			select( preferencesStore ).get( 'core', 'showIconLabels' ),
		[]
	);
	return isWideViewport || ( isMobileViewport && ! showIconLabels );
}

type Mode = 'fields' | EditingMode;

const MODES = {
	fields: {
		icon: formInput,
		name: __( 'Fields' ),
		label: __( 'Mode: Fields' ),
		description: __( 'Fill in a form, next to the page.' ),
	},
	write: {
		icon: pencil,
		name: __( 'Write' ),
		label: __( 'Mode: Write' ),
		description: __( 'Focus on content.' ),
	},
	design: {
		icon: cursor,
		name: __( 'Design' ),
		label: __( 'Mode: Design' ),
		description: __( 'Edit layout and styles.' ),
	},
};

/**
 * Returns the current mode, and the ones that the page has. Fields needs a post
 * type with fields. Write and Design are only different when there is something
 * in the page that Write protects.
 */
function useModes(): { mode: Mode; modes: Mode[] } {
	const {
		editingMode,
		isFieldsViewOpen,
		hasFieldsView,
		hasSections,
		canSwitch,
	} = useSelect( ( select ) => {
		const { getEditingMode, canSwitchEditingMode, getFieldsView } = unlock(
			select( editorStore )
		);
		return {
			editingMode: getEditingMode() as EditingMode,
			isFieldsViewOpen:
				select( editorStore ).getEditorMode() === 'fields',
			hasFieldsView: !! getFieldsView(),
			hasSections: unlock(
				select( blockEditorStore )
			).hasEditableSections(),
			canSwitch: canSwitchEditingMode(),
		};
	}, [] );
	const canvasMode = hasSections ? editingMode : 'write';
	const canvasModes: Mode[] =
		hasSections && canSwitch ? [ 'write', 'design' ] : [ canvasMode ];

	return {
		mode: isFieldsViewOpen ? 'fields' : canvasMode,
		modes: hasFieldsView ? [ 'fields', ...canvasModes ] : canvasModes,
	};
}

function ModeOptions( { mode, modes }: { mode: Mode; modes: Mode[] } ) {
	const { switchEditorMode, switchEditingMode } = unlock(
		useDispatch( editorStore )
	);
	return (
		<Menu.RadioGroup
			value={ mode }
			onValueChange={ ( value: Mode ) => {
				if ( value === 'fields' ) {
					switchEditorMode( 'fields' );
					return;
				}
				if ( mode === 'fields' ) {
					switchEditorMode( 'visual' );
				}
				if ( modes.includes( 'write' ) && modes.includes( 'design' ) ) {
					switchEditingMode( value );
				}
			} }
		>
			<Menu.GroupLabel>{ __( 'Mode' ) }</Menu.GroupLabel>
			{ modes.map( ( value ) => (
				<Menu.RadioItem key={ value } value={ value } closeOnClick>
					<Menu.ItemLabel>{ MODES[ value ].name }</Menu.ItemLabel>
					<Menu.ItemDescription>
						{ MODES[ value ].description }
					</Menu.ItemDescription>
				</Menu.RadioItem>
			) ) }
		</Menu.RadioGroup>
	);
}

/**
 * The switcher in the Options menu, if the toolbar has no space for it.
 */
export function EditingModeMenuGroup() {
	const { mode, modes } = useModes();
	const isInToolbar = useIsInToolbar();

	if ( modes.length < 2 || isInToolbar ) {
		return null;
	}

	return (
		<>
			<Menu.Separator />
			<ModeOptions mode={ mode } modes={ modes } />
		</>
	);
}

/**
 * Switches the whole page between Fields, a form for the fields of the post,
 * Write, where patterns only let people change their content, and Design, where
 * everything can be changed.
 *
 * @param props
 * @param props.disabled Whether the canvas is not there to be edited.
 */
export default function EditingModeSwitcher( {
	disabled,
}: {
	disabled?: boolean;
} ) {
	const { mode, modes } = useModes();
	const isInToolbar = useIsInToolbar();
	const { showIconLabels, closestOpenBlock } = useSelect( ( select ) => {
		const {
			getBlockEditingMode,
			getEnabledBlockParents,
			getSelectedBlockClientId,
		} = unlock( select( blockEditorStore ) );
		const selected = getSelectedBlockClientId();
		return {
			closestOpenBlock:
				selected && getBlockEditingMode( selected ) === 'disabled'
					? getEnabledBlockParents( selected, true )[ 0 ]
					: undefined,
			showIconLabels: select( preferencesStore ).get(
				'core',
				'showIconLabels'
			),
		};
	}, [] );

	// Write closes the layout of patterns. If a part of it was selected, the
	// closest block that is still open is, so that people keep their place.
	const { selectBlock } = useDispatch( blockEditorStore );
	useEffect( () => {
		if ( mode === 'write' && closestOpenBlock ) {
			// Without moving the focus into the canvas.
			selectBlock( closestOpenBlock, null );
		}
	}, [ mode, closestOpenBlock, selectBlock ] );

	if ( modes.length < 2 || ! isInToolbar ) {
		return null;
	}

	const { icon, label, name } = MODES[ mode ];

	return (
		<Menu.Root modal={ false }>
			<ToolbarItem>
				{ ( toolbarItemProps ) => (
					<Menu.Trigger
						{ ...toolbarItemProps }
						disabled={ disabled && mode !== 'fields' }
						render={
							<WCButton
								className="editor-editing-mode-switcher"
								size="compact"
								icon={ icon }
								label={ label }
								showTooltip={ ! showIconLabels }
								variant={
									showIconLabels ? 'tertiary' : undefined
								}
							>
								{ ! showIconLabels && name }
							</WCButton>
						}
					/>
				) }
			</ToolbarItem>
			<Menu.Popup positioner={ <Menu.Positioner align="start" /> }>
				<ModeOptions mode={ mode } modes={ modes } />
			</Menu.Popup>
		</Menu.Root>
	);
}
