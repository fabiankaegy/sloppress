import { useSelect } from '@wordpress/data';
import {
	// eslint-disable-next-line @wordpress/use-recommended-components -- Existing usage; avoid UI migration during TypeScript conversion.
	ExternalLink,
	// eslint-disable-next-line @wordpress/use-recommended-components -- Existing usage; avoid UI migration during TypeScript conversion.
	__experimentalVStack as VStack,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { addQueryArgs } from '@wordpress/url';
import { store as editorStore } from '../../store';
import { unlock } from '../../lock-unlock';
import PluginRevisionInfo from '../plugin-revision-info';
import PostRevisionsTimeline from '../post-revisions-timeline';
import { ProposalInfo, useViewedProposal } from '../proposal';
import PostPanelSection from '../post-panel-section';
import PostCardPanel from '../post-card-panel';
import RevisionFieldsDiffPanel from '../revision-fields-diff';

export default function PostRevisionSummary() {
	const { revisionId, requestUrl, postId, isViewingBrowserBackup } =
		useSelect( ( select ) => {
			const editor = unlock( select( editorStore ) );
			return {
				revisionId: editor.getCurrentRevisionId(),
				// Only when an agent made this revision for somebody.
				requestUrl: editor.getCurrentRevision()?.request_url as
					string | undefined,
				postId: editor.getCurrentPostId(),
				isViewingBrowserBackup: editor.isViewingBrowserBackup(),
			};
		}, [] );
	const proposal = useViewedProposal();
	if ( ! revisionId && ! isViewingBrowserBackup ) {
		return null;
	}
	return (
		<>
			<PostPanelSection className="editor-post-summary">
				<VStack spacing={ 4 }>
					<PostCardPanel postId={ postId! } hideActions />
					{ ! isViewingBrowserBackup && requestUrl && (
						<ExternalLink href={ requestUrl }>
							{ __( 'Open the request that made this change' ) }
						</ExternalLink>
					) }
					{ ! isViewingBrowserBackup && (
						<ExternalLink
							href={ addQueryArgs( 'revision.php', {
								revision: revisionId!,
							} ) }
						>
							{ __( 'Open classic revisions screen' ) }
						</ExternalLink>
					) }
					{ ! isViewingBrowserBackup && <PluginRevisionInfo.Slot /> }
				</VStack>
			</PostPanelSection>
			{ proposal && <ProposalInfo proposal={ proposal } /> }
			<RevisionFieldsDiffPanel />
			{ ! isViewingBrowserBackup && <PostRevisionsTimeline /> }
		</>
	);
}
