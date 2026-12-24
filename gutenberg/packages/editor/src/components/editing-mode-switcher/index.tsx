import { __, sprintf } from '@wordpress/i18n';
import { useDispatch, useSelect } from '@wordpress/data';
import { useViewportMatch } from '@wordpress/compose';
import { useEffect, useRef } from '@wordpress/element';
import { Button as WCButton, ToolbarItem } from '@wordpress/components';
import { store as blockEditorStore } from '@wordpress/block-editor';
import { store as preferencesStore } from '@wordpress/preferences';
import {
	// eslint-disable-next-line @wordpress/use-recommended-components
	Menu,
} from '@wordpress/ui';
import { store as editorStore } from '../../store';
import { unlock } from '../../lock-unlock';
import useEditingViews from './use-editing-views';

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

function EditingViewOptions() {
	const { views, current } = useEditingViews();
	const { switchEditingView } = unlock( useDispatch( editorStore ) );
	return (
		<Menu.RadioGroup
			value={ current.name }
			onValueChange={ ( name: string ) => switchEditingView( name ) }
		>
			<Menu.GroupLabel>{ __( 'Mode' ) }</Menu.GroupLabel>
			{ views.map( ( { name, label, description } ) => (
				<Menu.RadioItem key={ name } value={ name } closeOnClick>
					<Menu.ItemLabel>{ label }</Menu.ItemLabel>
					<Menu.ItemDescription>{ description }</Menu.ItemDescription>
				</Menu.RadioItem>
			) ) }
		</Menu.RadioGroup>
	);
}

/**
 * The switcher in the Options menu, if the toolbar has no space for it.
 */
export function EditingModeMenuGroup() {
	const { canSwitch, isCodeEditor } = useEditingViews();
	const isInToolbar = useIsInToolbar();

	if ( ! canSwitch || isCodeEditor || isInToolbar ) {
		return null;
	}

	return (
		<>
			<Menu.Separator />
			<EditingViewOptions />
		</>
	);
}

/**
 * Switches how people edit the page: in Write, where patterns only let them
 * change their content, in Design, where everything can be changed, or in a
 * view that was registered with `registerEditingView()`.
 *
 * @param props
 * @param props.disabled Whether the canvas is not there to be edited.
 */
export default function EditingModeSwitcher( {
	disabled,
}: {
	disabled?: boolean;
} ) {
	const { current, canSwitch, isCanvas } = useEditingViews();
	const isInToolbar = useIsInToolbar();
	const { showIconLabels, selected, closestOpenBlock } = useSelect(
		( select ) => {
			const {
				getBlockEditingMode,
				getEnabledBlockParents,
				getSelectedBlockClientId,
			} = unlock( select( blockEditorStore ) );
			const clientId = getSelectedBlockClientId();
			return {
				selected: clientId,
				closestOpenBlock:
					clientId && getBlockEditingMode( clientId ) === 'disabled'
						? getEnabledBlockParents( clientId, true )[ 0 ]
						: undefined,
				showIconLabels: select( preferencesStore ).get(
					'core',
					'showIconLabels'
				),
			};
		},
		[]
	);

	// Write closes the layout of patterns. If a part of it was selected before
	// the switch, the closest block that is still open is selected instead, so
	// that people keep their place.
	const { getSelectedBlockClientId } = useSelect( blockEditorStore );
	const { selectBlock } = useDispatch( blockEditorStore );
	const selectedBeforeSwitchRef = useRef< string | null >( null );
	useEffect( () => {
		selectedBeforeSwitchRef.current = getSelectedBlockClientId();
	}, [ current.name, getSelectedBlockClientId ] );
	useEffect( () => {
		if (
			current.name === 'write' &&
			closestOpenBlock &&
			selected === selectedBeforeSwitchRef.current
		) {
			// Without moving the focus into the canvas.
			selectBlock( closestOpenBlock, null );
		}
	}, [ current.name, closestOpenBlock, selected, selectBlock ] );

	if ( ! canSwitch || ! isInToolbar ) {
		return null;
	}

	/* translators: %s: The current mode, for example "Write". */
	const label = sprintf( __( 'Mode: %s' ), current.label );

	return (
		<Menu.Root modal={ false }>
			<ToolbarItem>
				{ ( toolbarItemProps ) => (
					<Menu.Trigger
						{ ...toolbarItemProps }
						disabled={ disabled && isCanvas }
						render={
							<WCButton
								className="editor-editing-mode-switcher"
								size="compact"
								icon={ current.icon }
								label={ label }
								showTooltip={ ! showIconLabels }
								variant={
									showIconLabels ? 'tertiary' : undefined
								}
							>
								{ ! showIconLabels && current.label }
							</WCButton>
						}
					/>
				) }
			</ToolbarItem>
			<Menu.Popup positioner={ <Menu.Positioner align="start" /> }>
				<EditingViewOptions />
			</Menu.Popup>
		</Menu.Root>
	);
}
