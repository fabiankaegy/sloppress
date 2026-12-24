import {
	Button as WCButton,
	DropdownMenu,
	MenuGroup,
	MenuItem as WCMenuItem,
	Modal,
} from '@wordpress/components';
import { useViewportMatch } from '@wordpress/compose';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { chevronDown } from '@wordpress/icons';
import { InputControl, Stack } from '@wordpress/ui';
import { store as editorStore } from '../../store';
import { unlock } from '../../lock-unlock';
import MoreMenuItem from '../more-menu/more-menu-item';
import MoreMenuSubmenu from '../more-menu/more-menu-submenu';
import { useSaveToSiteDraft } from './save-to-site-draft';

/**
 * Asks for the name of a new site draft.
 *
 * @param props
 * @param props.onClose Closes the dialog.
 */
function NewSiteDraft( { onClose }: { onClose: () => void } ) {
	const save = useSaveToSiteDraft();
	const [ title, setTitle ] = useState( '' );
	const [ isBusy, setIsBusy ] = useState( false );
	return (
		<Modal
			title={ __( 'New site draft' ) }
			size="small"
			focusOnMount="firstContentElement"
			onRequestClose={ onClose }
		>
			<form
				onSubmit={ async ( event ) => {
					event.preventDefault();
					setIsBusy( true );
					await save( { newTitle: title.trim() } );
					onClose();
				} }
			>
				<Stack direction="column" gap="xl">
					<InputControl
						label={ __( 'Name' ) }
						description={ __(
							'Collect more changes in it, look at the site with them, and publish them together.'
						) }
						value={ title }
						onValueChange={ setTitle }
					/>
					<Stack direction="row" gap="sm" justify="flex-end">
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
							isBusy={ isBusy }
							disabled={ isBusy || ! title.trim() }
							accessibleWhenDisabled
						>
							{ __( 'Save to site draft' ) }
						</WCButton>
					</Stack>
				</Stack>
			</form>
		</Modal>
	);
}

/**
 * Whether the menu shows, and whether there is something to save. It is like the
 * button next to it, which is off when nothing changed.
 */
function useStatus() {
	return useSelect( ( select ) => {
		const editor = select( editorStore );
		const core = select( coreStore );
		const changes = core.__experimentalGetDirtyEntityRecords().length;
		return {
			isVisible:
				!! window._wpSiteDraft &&
				! window._wpSiteDraft.open &&
				editor.isCurrentPostPublished(),
			changes,
			isDisabled:
				! changes ||
				! editor.isEditedPostSaveable() ||
				editor.isSavingPost() ||
				editor.isPostSavingLocked() ||
				unlock( editor ).isPostContentLocked(),
		};
	}, [] );
}

/** Opens the dialog for a new site draft. The menu for phones closes, so it cannot have the dialog itself. */
let openNew: ( () => void ) | undefined;

/**
 * The arrow at the Save button. It saves everything that changed to a site
 * draft instead of the live site.
 */
export function SaveToSiteDraft() {
	const { isVisible, isDisabled, changes } = useStatus();
	const isPhone = useViewportMatch( 'mobile', '<' );
	const save = useSaveToSiteDraft();
	const [ isNew, setIsNew ] = useState( false );
	useEffect( () => {
		openNew = () => setIsNew( true );
		return () => {
			openNew = undefined;
		};
	}, [] );
	if ( ! isVisible ) {
		return null;
	}
	return (
		<>
			{ ! isPhone && (
				<DropdownMenu
					icon={ chevronDown }
					label={ __( 'Save to a site draft' ) }
					popoverProps={ { placement: 'bottom-end' } }
					toggleProps={ {
						size: 'compact',
						variant: 'primary',
						className: 'editor-site-draft__toggle',
						disabled: isDisabled,
						accessibleWhenDisabled: true,
					} }
				>
					{ ( { onClose } ) => (
						<>
							<MenuGroup
								label={
									changes > 1
										? sprintf(
												/* translators: %d: Number of things that changed in the editor. */
												__(
													'Save all %d changes to a site draft, not live'
												),
												changes
											)
										: __( 'Save to a site draft, not live' )
								}
							>
								{ window._wpSiteDraft!.drafts.map(
									( { title, value } ) => (
										<WCMenuItem
											key={ value }
											onClick={ () => {
												save( { value } );
												onClose();
											} }
										>
											{ title }
										</WCMenuItem>
									)
								) }
								<WCMenuItem
									onClick={ () => {
										setIsNew( true );
										onClose();
									} }
								>
									{ __( 'New site draft…' ) }
								</WCMenuItem>
							</MenuGroup>
						</>
					) }
				</DropdownMenu>
			) }
			{ isNew && <NewSiteDraft onClose={ () => setIsNew( false ) } /> }
		</>
	);
}

/**
 * The same in the options menu, for phones, where the header has no room.
 */
export function SaveToSiteDraftMenu() {
	const { isVisible, isDisabled } = useStatus();
	const isPhone = useViewportMatch( 'mobile', '<' );
	const save = useSaveToSiteDraft();
	if ( ! isVisible || ! isPhone ) {
		return null;
	}
	return (
		<MoreMenuSubmenu label={ __( 'Save to a site draft' ) }>
			{ window._wpSiteDraft!.drafts.map( ( { title, value } ) => (
				<MoreMenuItem
					key={ value }
					disabled={ isDisabled }
					onClick={ () => {
						save( { value } );
					} }
				>
					{ title }
				</MoreMenuItem>
			) ) }
			<MoreMenuItem
				disabled={ isDisabled }
				onClick={ () => {
					openNew?.();
				} }
			>
				{ __( 'New site draft…' ) }
			</MoreMenuItem>
		</MoreMenuSubmenu>
	);
}
