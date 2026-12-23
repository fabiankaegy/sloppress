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
import { pencil } from '@wordpress/icons';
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

function useEditingMode() {
	return useSelect( ( select ) => {
		const { getEditingMode, canSwitchEditingMode } = unlock(
			select( editorStore )
		);
		return {
			mode: getEditingMode() as EditingMode,
			isVisible:
				canSwitchEditingMode() &&
				unlock( select( blockEditorStore ) ).hasEditableSections(),
		};
	}, [] );
}

function EditingModeOptions( { mode }: { mode: EditingMode } ) {
	const { switchEditingMode } = unlock( useDispatch( editorStore ) );
	return (
		<Menu.RadioGroup
			value={ mode }
			onValueChange={ ( value: EditingMode ) =>
				switchEditingMode( value )
			}
		>
			<Menu.GroupLabel>{ __( 'Mode' ) }</Menu.GroupLabel>
			<Menu.RadioItem value="write" closeOnClick>
				<Menu.ItemLabel>{ __( 'Write' ) }</Menu.ItemLabel>
				<Menu.ItemDescription>
					{ __( 'Focus on content.' ) }
				</Menu.ItemDescription>
			</Menu.RadioItem>
			<Menu.RadioItem value="design" closeOnClick>
				<Menu.ItemLabel>{ __( 'Design' ) }</Menu.ItemLabel>
				<Menu.ItemDescription>
					{ __( 'Edit layout and styles.' ) }
				</Menu.ItemDescription>
			</Menu.RadioItem>
		</Menu.RadioGroup>
	);
}

/**
 * The switcher in the Options menu, if the toolbar has no space for it.
 */
export function EditingModeMenuGroup() {
	const { mode, isVisible } = useEditingMode();
	const isInToolbar = useIsInToolbar();

	if ( ! isVisible || isInToolbar ) {
		return null;
	}

	return (
		<>
			<Menu.Separator />
			<EditingModeOptions mode={ mode } />
		</>
	);
}

/**
 * Switches the whole page between Write, where patterns only let people change
 * their content, and Design, where everything can be changed.
 *
 * @param props
 * @param props.disabled Whether the canvas is not there to be edited.
 */
export default function EditingModeSwitcher( {
	disabled,
}: {
	disabled?: boolean;
} ) {
	const { mode, isVisible } = useEditingMode();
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

	if ( ! isVisible || ! isInToolbar ) {
		return null;
	}

	const label =
		mode === 'design' ? __( 'Mode: Design' ) : __( 'Mode: Write' );
	const modeName = mode === 'design' ? __( 'Design' ) : __( 'Write' );

	return (
		<Menu.Root modal={ false }>
			<ToolbarItem>
				{ ( toolbarItemProps ) => (
					<Menu.Trigger
						{ ...toolbarItemProps }
						disabled={ disabled }
						render={
							<WCButton
								className="editor-editing-mode-switcher"
								size="compact"
								icon={ mode === 'design' ? cursor : pencil }
								label={ label }
								showTooltip={ ! showIconLabels }
								variant={
									showIconLabels ? 'tertiary' : undefined
								}
							>
								{ ! showIconLabels && modeName }
							</WCButton>
						}
					/>
				) }
			</ToolbarItem>
			<Menu.Popup positioner={ <Menu.Positioner align="start" /> }>
				<EditingModeOptions mode={ mode } />
			</Menu.Popup>
		</Menu.Root>
	);
}
