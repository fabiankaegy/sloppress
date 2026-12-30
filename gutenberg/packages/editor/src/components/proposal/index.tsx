import apiFetch from '@wordpress/api-fetch';
import {
	Button as WCButton,
	__experimentalConfirmDialog as ConfirmDialog,
} from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import { Link, Notice } from '@wordpress/ui';
import PostPanelSection from '../post-panel-section';
import { store as editorStore } from '../../store';
import { unlock } from '../../lock-unlock';

/**
 * A change that an agent proposes for a published post. PHP puts it into the settings of the editor, when it is in the
 * address. See `wp_add_proposal_editor_setting()`.
 */
export interface Proposal {
	id: number;
	/** What it stands for. Publishing only works when the post is still the same. */
	version: string;
	title: string;
	content: string;
	excerpt: string;
	date: string;
	app: string;
	/** The person that the agent works for. */
	person: string;
	/** Whether somebody changed the same since the proposal was made. */
	isOutdated: boolean;
	/** Why, in the words of the app. Nobody has checked it. Can be empty. */
	reason: string;
	/** What the page does not show, such as a script or another site. Can be empty. */
	warning: string;
	/** Why this user can not publish it, such as code that only administrators can save. Can be empty. */
	obstacle: string;
	/** What happens to the other proposals for this post. Can be empty. */
	others: string;
	/** The newest revision, with its changes marked on the page. Empty without revisions. */
	newerUrl: string;
	/** Where the markup is, also of the newer changes. */
	markupUrl: string;
}

export const useViewedProposal = (): Proposal | null =>
	useSelect(
		( select ) =>
			( unlock( select( editorStore ) ).getBrowserBackup()?.proposal as
				Proposal | undefined ) ?? null,
		[]
	);

/**
 * Opens the proposal in the settings in the view for revisions, compared with the post as it is now.
 *
 * @param settings The settings of the editor. Its `proposal` is a sentence when the one in the address is gone.
 */
export function useProposal( settings: object ) {
	const { proposal } = settings as { proposal?: Proposal | string };
	const { viewProposal } = unlock( useDispatch( editorStore ) );
	const { createWarningNotice } = useDispatch( noticesStore );
	useEffect( () => {
		if ( typeof proposal === 'string' ) {
			// Who decided about it, and when.
			createWarningNotice( proposal, { id: 'proposal-gone' } );
		} else if ( proposal ) {
			viewProposal( proposal );
		}
		// Only when the editor opens. After that, people can leave this view.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );
}

/**
 * Says whose change it is, in the middle of the header.
 *
 * @param props
 * @param props.proposal The proposal.
 */
export function ProposalLabel( { proposal }: { proposal: Proposal } ) {
	return (
		<span className="editor-proposal__label">
			{ proposal.person
				? sprintf(
						/* translators: 1: Name of an app. 2: Name of the person that it works for. */
						__( 'Proposed by %1$s for %2$s' ),
						proposal.app,
						proposal.person
					)
				: sprintf(
						/* translators: %s: Name of an app. */
						__( 'Proposed by %s' ),
						proposal.app
					) }
		</span>
	);
}

const getQuestionTitle = ( { isOutdated }: Proposal ) =>
	isOutdated
		? __( 'Publish over the newer changes?' )
		: __( 'Publish this too?' );

/**
 * The buttons to publish and to decline a proposal.
 *
 * @param props
 * @param props.proposal The proposal.
 */
export function ProposalActions( { proposal }: { proposal: Proposal } ) {
	const { createErrorNotice } = useDispatch( noticesStore );
	const isLocked = useSelect(
		( select ) => unlock( select( editorStore ) ).isPostContentLocked(),
		[]
	);
	const { editProposal } = unlock( useDispatch( editorStore ) );
	const [ isAsking, setIsAsking ] = useState( false );
	const [ busy, setBusy ] = useState< 'publish' | 'decline' | null >( null );
	const decide = async ( action: 'publish' | 'decline' ) => {
		setBusy( action );
		try {
			const { url } = await apiFetch< { url: string } >( {
				path: `/wp-block-editor/v1/proposals/${ proposal.id }/${ action }`,
				method: 'POST',
				data: { version: proposal.version },
			} );
			window.location.assign( url );
		} catch ( error ) {
			setBusy( null );
			const { code, message } = ( error ?? {} ) as {
				code?: string;
				message?: string;
			};
			// The view for revisions has no other notices.
			createErrorNotice(
				message ||
					__(
						'That did not work. Look at the page before you try again.'
					),
				{
					id: 'proposal-error',
					type: 'snackbar',
					explicitDismiss: true,
					actions:
						code === 'proposal_outdated'
							? [
									{
										label: __( 'Show the newest version' ),
										onClick: () => window.location.reload(),
									},
								]
							: [],
				}
			);
		}
	};
	const props = {
		size: 'compact' as const,
		disabled: !! busy || isLocked,
		accessibleWhenDisabled: true,
	};
	const publishProps = {
		...props,
		disabled: props.disabled || !! proposal.obstacle,
		// The sidebar has it too, but it can be closed.
		description: proposal.obstacle || undefined,
		label: proposal.obstacle || undefined,
		showTooltip: !! proposal.obstacle,
	};
	return (
		<>
			<WCButton
				__next40pxDefaultSize
				{ ...props }
				variant="tertiary"
				isDestructive
				isBusy={ busy === 'decline' }
				onClick={ () => void decide( 'decline' ) }
			>
				{ __( 'Decline' ) }
			</WCButton>
			<WCButton
				__next40pxDefaultSize
				{ ...props }
				variant="secondary"
				onClick={ () => void editProposal() }
			>
				{ __( 'Edit' ) }
			</WCButton>
			{ proposal.isOutdated ? (
				<WCButton
					__next40pxDefaultSize
					{ ...publishProps }
					variant="secondary"
					isBusy={ busy === 'publish' }
					onClick={ () => setIsAsking( true ) }
				>
					{ __( 'Publish anyway' ) }
				</WCButton>
			) : (
				<WCButton
					__next40pxDefaultSize
					{ ...publishProps }
					variant="primary"
					isBusy={ busy === 'publish' }
					onClick={ () =>
						proposal.warning
							? setIsAsking( true )
							: void decide( 'publish' )
					}
				>
					{ __( 'Publish' ) }
				</WCButton>
			) }
			<ConfirmDialog
				isOpen={ isAsking }
				title={ getQuestionTitle( proposal ) }
				confirmButtonText={
					proposal.isOutdated
						? __( 'Publish anyway' )
						: __( 'Publish' )
				}
				size="small"
				onCancel={ () => setIsAsking( false ) }
				onConfirm={ () => {
					setIsAsking( false );
					void decide( 'publish' );
				} }
			>
				{ [
					proposal.warning,
					proposal.isOutdated &&
						__(
							'Somebody changed this after the proposal was made. Visitors will see the proposal, and the newer changes are only in the revisions.'
						),
				]
					.filter( Boolean )
					.join( ' ' ) }
			</ConfirmDialog>
		</>
	);
}

/**
 * What to know before deciding, in the sidebar.
 *
 * @param props
 * @param props.proposal The proposal.
 */
export function ProposalInfo( { proposal }: { proposal: Proposal } ) {
	const excerpt =
		useSelect(
			( select ) =>
				select( editorStore ).getEditedPostAttribute( 'excerpt' ) as
					string | undefined,
			[]
		) ?? '';
	return (
		<PostPanelSection className="editor-proposal__info">
			{ /* The header has no room for it on a phone. */ }
			<ProposalLabel proposal={ proposal } />
			{ proposal.reason && (
				<div className="editor-proposal__text">
					<h3>
						{ sprintf(
							/* translators: %s: Name of an app. */
							__( 'Why, in the words of %s' ),
							proposal.app
						) }
					</h3>
					<p>{ proposal.reason }</p>
				</div>
			) }
			{ proposal.others && <p>{ proposal.others }</p> }
			{ excerpt !== proposal.excerpt && (
				// The page marks everything else.
				<div className="editor-proposal__text">
					<h3>{ __( 'Excerpt' ) }</h3>
					{ excerpt && <del>{ excerpt }</del> }
					{ proposal.excerpt && <ins>{ proposal.excerpt }</ins> }
				</div>
			) }
			{ proposal.obstacle && (
				<Notice.Root intent="warning">
					<Notice.Description>
						{ proposal.obstacle }
					</Notice.Description>
				</Notice.Root>
			) }
			{ proposal.warning && (
				<Notice.Root intent="warning">
					<Notice.Description>
						{ proposal.warning }{ ' ' }
						<Link href={ proposal.markupUrl }>
							{ __( 'See the markup' ) }
						</Link>
					</Notice.Description>
				</Notice.Root>
			) }
			{ proposal.isOutdated && (
				<Notice.Root intent="warning">
					<Notice.Description>
						{ __(
							'Somebody changed this after the proposal was made. Publishing it also takes back these newer changes.'
						) }{ ' ' }
						<Link href={ proposal.newerUrl || proposal.markupUrl }>
							{ __( 'See the newer changes' ) }
						</Link>
					</Notice.Description>
				</Notice.Root>
			) }
			{ ! proposal.warning && (
				<Link href={ proposal.markupUrl }>
					{ __( 'See the changes as markup' ) }
				</Link>
			) }
		</PostPanelSection>
	);
}
