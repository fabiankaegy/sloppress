import type { ReactNode } from 'react';
import { useSelect, useDispatch } from '@wordpress/data';
import { Button as WCButton } from '@wordpress/components';
import { store as interfaceStore } from '@wordpress/interface';
import { __, _x, isRTL, sprintf } from '@wordpress/i18n';
import { dateI18n, getSettings as getDateSettings } from '@wordpress/date';
import { drawerLeft, drawerRight, seen } from '@wordpress/icons';
import HeaderSkeleton from '../header/header-skeleton';
import MoreMenu from '../more-menu';
import PostPreviewButton from '../post-preview-button';
import { ProposalActions, ProposalLabel, useViewedProposal } from '../proposal';
import RevisionsSlider from './revisions-slider';
import { store as editorStore } from '../../store';
import { sidebars } from '../sidebar/constants';
import { unlock } from '../../lock-unlock';

/**
 * Header component for revisions preview mode.
 *
 * @param props              Component props.
 * @param props.showDiff     Whether diff highlighting is enabled.
 * @param props.onToggleDiff Callback to toggle diff highlighting.
 * @return The revisions header component.
 */
function RevisionsHeader( {
	showDiff,
	onToggleDiff,
}: {
	showDiff: boolean;
	onToggleDiff: () => void;
} ) {
	const {
		currentRevisionId,
		isViewingBrowserBackup,
		browserBackupDate,
		isLocked,
		sidebarIsOpened,
	} = useSelect( ( select ) => {
		const editor = unlock( select( editorStore ) );
		return {
			currentRevisionId: editor.getCurrentRevisionId(),
			isViewingBrowserBackup: editor.isViewingBrowserBackup(),
			browserBackupDate: editor.getBrowserBackup()?.date,
			isLocked: editor.isPostContentLocked(),
			sidebarIsOpened:
				!! select( interfaceStore ).getActiveComplementaryArea(
					'core'
				),
		};
	}, [] );

	const proposal = useViewedProposal();

	const { setCurrentRevisionId, restoreRevision, restoreBrowserBackup } =
		unlock( useDispatch( editorStore ) );

	const { enableComplementaryArea, disableComplementaryArea } =
		useDispatch( interfaceStore );

	const canRestore =
		! isLocked && ( !! currentRevisionId || isViewingBrowserBackup );

	const handleRestore = () => {
		if ( isViewingBrowserBackup ) {
			restoreBrowserBackup();
		} else if ( currentRevisionId ) {
			restoreRevision( currentRevisionId );
		}
	};

	let browserBackupLabel: ReactNode;
	if ( proposal ) {
		browserBackupLabel = <ProposalLabel proposal={ proposal } />;
	} else if ( isViewingBrowserBackup ) {
		browserBackupLabel = browserBackupDate
			? sprintf(
					/* translators: %s: Date and time the backup was made. */
					__( 'Backup in this browser from %s' ),
					dateI18n(
						getDateSettings().formats.datetime,
						browserBackupDate
					)
				)
			: __( 'Backup in this browser' );
	}

	return (
		<HeaderSkeleton
			className="editor-revisions-header"
			toolbar={
				<WCButton
					__next40pxDefaultSize
					size="compact"
					icon={ seen }
					label={ _x( 'Show changes', 'revisions' ) }
					isPressed={ showDiff }
					onClick={ onToggleDiff }
				/>
			}
			center={
				isViewingBrowserBackup ? (
					<span className="editor-revisions-header__no-revisions">
						{ browserBackupLabel }
					</span>
				) : (
					<RevisionsSlider />
				)
			}
			settings={
				<>
					{ ! proposal && (
						<PostPreviewButton className="editor-header__post-preview-button" />
					) }

					<WCButton
						__next40pxDefaultSize
						icon={ isRTL() ? drawerLeft : drawerRight }
						label={ _x( 'Settings', 'panel button label' ) }
						isPressed={ sidebarIsOpened }
						aria-expanded={ sidebarIsOpened }
						onClick={ () => {
							if ( sidebarIsOpened ) {
								disableComplementaryArea( 'core' );
							} else {
								enableComplementaryArea(
									'core',
									sidebars.document
								);
							}
						} }
						size="compact"
					/>

					<WCButton
						__next40pxDefaultSize
						variant="secondary"
						size="compact"
						className={
							proposal ? 'editor-proposal__exit' : undefined
						}
						onClick={ () => setCurrentRevisionId( null ) }
					>
						{ __( 'Exit' ) }
					</WCButton>
					{ proposal ? (
						<ProposalActions proposal={ proposal } />
					) : (
						<WCButton
							__next40pxDefaultSize
							accessibleWhenDisabled
							variant="primary"
							size="compact"
							className="editor-revisions-header__restore-button"
							disabled={ ! canRestore }
							onClick={ handleRestore }
						>
							{ __( 'Restore' ) }
						</WCButton>
					) }
					<MoreMenu isRevisionMode />
				</>
			}
		/>
	);
}

export default RevisionsHeader;
