import { store as blockEditorStore } from '@wordpress/block-editor';
import { useSelect } from '@wordpress/data';
import { useMediaQuery, useViewportMatch } from '@wordpress/compose';
import { store as preferencesStore } from '@wordpress/preferences';
import type { ReactNode } from 'react';
import { Icon as WCIcon } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { external } from '@wordpress/icons';
import { PinnedItems } from '@wordpress/interface';
import { VisuallyHidden } from '@wordpress/ui';
import CollapsibleBlockToolbar from '../collapsible-block-toolbar';
import type { PostPublishButtonProps } from '../post-publish-button/types';
import DocumentField from '../document-field';
import DocumentTools from '../document-tools';
import HeaderSkeleton from './header-skeleton';
import MoreMenu from '../more-menu';
import PluginHeaderToggle from '../plugin-header-toggle';
import PluginPublishAction, {
	useIsPublishButtonReplaced,
} from '../plugin-publish-action';
import PostPreviewButton from '../post-preview-button';
import PostPublishButtonOrToggle from '../post-publish-button/post-publish-button-or-toggle';
import PostSavedState from '../post-saved-state';
import PreviewDropdown from '../preview-dropdown';
import ZoomOutToggle from '../zoom-out-toggle';
import { store as editorStore } from '../../store';
import { CollaboratorsPresence } from '../collaborators-presence/index';
import { unlock } from '../../lock-unlock';

function Header( {
	customSaveButton,
	forceIsDirty,
	setEntitiesSavedStatesCallback,
}: {
	customSaveButton?: ReactNode;
	forceIsDirty?: boolean;
	setEntitiesSavedStatesCallback?: PostPublishButtonProps[ 'setEntitiesSavedStatesCallback' ];
} ) {
	const isWideViewport = useViewportMatch( 'large' );
	const isLargeViewport = useViewportMatch( 'medium' );
	const isPublishButtonReplaced = useIsPublishButtonReplaced();
	const isTooNarrowForDocumentBar = useMediaQuery( '(max-width: 340px)' );
	const {
		postId,
		postType,
		isCanvasHidden,
		isPublishSidebarOpened,
		showIconLabels,
		hasFixedToolbar,
		hasBlockSelection,
		hasSectionRootClientId,
		isStylesCanvasActive,
	} = useSelect( ( select ) => {
		const { get: getPreference } = select( preferencesStore );
		const {
			getEditorMode,
			getCurrentPostType,
			getCurrentPostId,
			isPublishSidebarOpened: _isPublishSidebarOpened,
		} = select( editorStore );
		const { getStylesPath, getShowStylebook } = unlock(
			select( editorStore )
		);
		const { getBlockSelectionStart, getSectionRootClientId } = unlock(
			select( blockEditorStore )
		);

		return {
			postId: getCurrentPostId(),
			postType: getCurrentPostType(),
			isCanvasHidden: getEditorMode() !== 'visual',
			isPublishSidebarOpened: _isPublishSidebarOpened(),
			showIconLabels: getPreference( 'core', 'showIconLabels' ),
			hasFixedToolbar: getPreference( 'core', 'fixedToolbar' ),
			hasBlockSelection: !! getBlockSelectionStart(),
			hasSectionRootClientId: !! getSectionRootClientId(),
			isStylesCanvasActive:
				!! getStylesPath()?.startsWith( '/revisions' ) ||
				getShowStylebook(),
		};
	}, [] );

	const canBeZoomedOut =
		[ 'post', 'page', 'wp_template' ].includes( postType! ) &&
		hasSectionRootClientId;

	const [ isBlockToolsCollapsed, setIsBlockToolsCollapsed ] =
		useState( true );

	const hasCenter =
		! isTooNarrowForDocumentBar &&
		( ! hasFixedToolbar ||
			( hasFixedToolbar &&
				( ! hasBlockSelection || isBlockToolsCollapsed ) ) );

	return (
		<HeaderSkeleton
			toolbar={
				<>
					<DocumentTools
						disableBlockTools={
							isStylesCanvasActive || isCanvasHidden
						}
					/>
					{ hasFixedToolbar && isLargeViewport && (
						<CollapsibleBlockToolbar
							isCollapsed={ isBlockToolsCollapsed }
							onToggle={ setIsBlockToolsCollapsed }
						/>
					) }
				</>
			}
			center={
				hasCenter ? (
					<>
						<CollaboratorsPresence
							postType={ postType }
							postId={ postId as number | null }
						/>
						<DocumentField />
					</>
				) : undefined
			}
			settings={
				<>
					{ ! hasCenter && ! isTooNarrowForDocumentBar && (
						<CollaboratorsPresence
							postType={ postType }
							postId={ postId as number | null }
						/>
					) }
					{ ! customSaveButton && ! isPublishSidebarOpened && (
						/*
						 * This button isn't completely hidden by the publish sidebar.
						 * We can't hide the whole toolbar when the publish sidebar is open because
						 * we want to prevent mounting/unmounting the PostPublishButtonOrToggle DOM node.
						 * We track that DOM node to return focus to the PostPublishButtonOrToggle
						 * when the publish sidebar has been closed.
						 */
						<PostSavedState forceIsDirty={ forceIsDirty } />
					) }

					<PreviewDropdown
						forceIsAutosaveable={ forceIsDirty }
						disabled={ isStylesCanvasActive }
					/>

					<PostPreviewButton
						className="editor-header__post-preview-button"
						forceIsAutosaveable={ forceIsDirty }
						textContent={
							// It is only there on phones, where the document needs the space.
							<>
								<WCIcon icon={ external } />
								<VisuallyHidden render={ <span /> }>
									{ __( 'Preview (opens in a new tab)' ) }
								</VisuallyHidden>
							</>
						}
					/>

					{ isWideViewport && canBeZoomedOut && (
						<ZoomOutToggle disabled={ isStylesCanvasActive } />
					) }

					{ ( isWideViewport || ! showIconLabels ) && (
						<>
							<PluginHeaderToggle.Slot />
							<PinnedItems.Slot scope="core" />
						</>
					) }

					{ ! customSaveButton && <PluginPublishAction.Slot /> }
					{ ! customSaveButton && ! isPublishButtonReplaced && (
						<PostPublishButtonOrToggle
							forceIsDirty={ forceIsDirty }
							setEntitiesSavedStatesCallback={
								setEntitiesSavedStatesCallback
							}
						/>
					) }
					{ customSaveButton }
					<MoreMenu />
				</>
			}
		/>
	);
}

export default Header;
