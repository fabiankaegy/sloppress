import { Button as WCButton } from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { useDispatch, useSelect } from '@wordpress/data';
import { RecordForm, type Form } from '@wordpress/dataviews';
import {
	PostTaxonomies,
	PostTrash,
	privateApis as editorPrivateApis,
	store as editorStore,
} from '@wordpress/editor';
import { useEffect, useState } from '@wordpress/element';
import { decodeEntities } from '@wordpress/html-entities';
import { __ } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import { unlock } from '@wordpress/routes-lock-unlock';
import { Badge, Card } from '@wordpress/ui';
import { useViewConfig } from '@wordpress/views';
import { getSaveErrorMessage } from './save-error';
import type { ScreenData } from './screen-data';

const { usePostRecordForm } = unlock( editorPrivateApis );

const EMPTY_FORM: Form = { fields: [] };
const VIEW_CONFIG_FIELDS = [ 'form' ];
const LIVE_STATUSES = [ 'publish', 'private', 'future' ];

interface PostFormOptions {
	/** Called after the post was saved. */
	onSave?: ( isFirstSave: boolean ) => void;
	/** Called after the post was moved to the trash. Without it, there is no button. */
	onTrash?: () => void;
}

/**
 * Returns the parts of the form of a post, for a page or a drawer to lay out.
 * The post has to be the one of `useEditedPost()`.
 *
 * @param screen  The data of the post's screen.
 * @param options What to do after an action.
 */
export function usePostForm( screen: ScreenData, options: PostFormOptions ) {
	const { postType, postId, titlePlaceholder, templates } = screen;
	const { onSave, onTrash } = options;
	const [ savingStatus, setSavingStatus ] = useState< string >();

	const { record, hasEdits, type, statuses } = useSelect(
		( select ) => {
			const {
				getEntityRecord,
				hasEditsForEntityRecord,
				getPostType,
				getEntityRecords,
			} = select( coreStore );
			const args = [ 'postType', postType, postId ] as const;
			return {
				record: getEntityRecord( ...args ) as Record< string, any >,
				hasEdits: hasEditsForEntityRecord( ...args ),
				type: getPostType( postType ),
				statuses: getEntityRecords( 'root', 'status' ) as
					{ slug: string; name: string }[] | null,
			};
		},
		[ postType, postId ]
	);

	const isNew = record.status === 'auto-draft';
	const isLive = LIVE_STATUSES.includes( record.status );
	const canPublish = !! record._links?.[ 'wp:action-publish' ];

	const { form = EMPTY_FORM } = useViewConfig( {
		kind: 'postType',
		name: postType,
		fields: VIEW_CONFIG_FIELDS,
	} );
	const { post, isReady, validate, formProps } = usePostRecordForm( {
		postType,
		postId,
		form,
		titlePlaceholder,
		templates,
	} );

	const { editEntityRecord, saveEditedEntityRecord } =
		useDispatch( coreStore );
	const { createSuccessNotice, createErrorNotice } =
		useDispatch( noticesStore );

	// Only a draft can be saved while required fields are empty.
	const save = async ( status: string, isDraft: boolean ) => {
		if ( savingStatus ) {
			return;
		}
		if ( ! validate( { isDraft } ) ) {
			createErrorNotice( getSaveErrorMessage(), {
				id: 'post-form-save',
				type: 'snackbar',
			} );
			return;
		}

		setSavingStatus( status );
		const previousStatus = post.status;
		editEntityRecord(
			'postType',
			postType,
			postId,
			{ status, title: post.title },
			{ undoIgnore: true }
		);
		try {
			const saved = ( await saveEditedEntityRecord(
				'postType',
				postType,
				postId,
				{ throwOnError: true }
			) ) as Record< string, any > | undefined;
			onSave?.( isNew );

			const labels = type?.labels as Record< string, string > | undefined;
			const isPublic = saved?.status === 'publish' && type?.viewable;
			let message = labels?.item_updated;
			if ( ! LIVE_STATUSES.includes( status ) ) {
				message = isDraft
					? __( 'Draft saved.' )
					: __( 'Submitted for review.' );
				if ( isLive ) {
					message = labels?.item_reverted_to_draft;
				}
			} else if ( saved?.status === 'future' ) {
				message = labels?.item_scheduled;
			} else if ( ! isLive ) {
				message = labels?.item_published;
			}
			createSuccessNotice( message ?? __( 'Saved.' ), {
				id: 'post-form-save',
				type: 'snackbar',
				actions: isPublic
					? [
							{
								label: labels?.view_item ?? __( 'View' ),
								url: saved.link,
							},
						]
					: [],
			} );
		} catch ( error ) {
			editEntityRecord(
				'postType',
				postType,
				postId,
				{ status: previousStatus },
				{ undoIgnore: true }
			);
			createErrorNotice( getSaveErrorMessage( error as Error ), {
				id: 'post-form-save',
				type: 'snackbar',
			} );
		} finally {
			setSavingStatus( undefined );
		}
	};

	const isEditedLive = LIVE_STATUSES.includes( post.status );
	const draftStatus = post.status === 'pending' ? 'pending' : 'draft';
	let mainStatus = isEditedLive ? post.status : 'publish';
	let mainLabel: string = __( 'Publish' );
	if ( isLive ) {
		// The status field decides, so that a post can go back to a draft.
		mainStatus = post.status;
		mainLabel = __( 'Save' );
	} else if ( ! canPublish ) {
		mainStatus = 'pending';
		mainLabel = __( 'Submit for review' );
	} else if ( post.status === 'future' ) {
		mainLabel = __( 'Schedule' );
	}

	const statusName =
		statuses?.find( ( { slug } ) => slug === record.status )?.name ??
		record.status;
	const heading = isNew
		? type?.labels?.add_new_item
		: decodeEntities( post.title ) || __( '(no title)' );

	return {
		type,
		heading,
		hasEdits,
		badge: ! isNew && (
			<Badge intent={ record.status === 'publish' ? 'stable' : 'draft' }>
				{ statusName }
			</Badge>
		),
		actions: (
			<>
				{ ! isLive && (
					<WCButton
						variant="tertiary"
						size="compact"
						accessibleWhenDisabled
						disabled={ ! hasEdits || !! savingStatus }
						isBusy={ savingStatus === draftStatus }
						onClick={ () => save( draftStatus, true ) }
					>
						{ __( 'Save draft' ) }
					</WCButton>
				) }
				<WCButton
					variant="primary"
					size="compact"
					accessibleWhenDisabled
					disabled={
						( ( isLive || ! canPublish ) && ! hasEdits ) ||
						!! savingStatus
					}
					isBusy={
						savingStatus === mainStatus &&
						savingStatus !== draftStatus
					}
					onClick={ () => save( mainStatus, false ) }
				>
					{ mainLabel }
				</WCButton>
			</>
		),
		form: isReady && (
			<RecordForm
				{ ...formProps }
				// The save shortcut of the page only knows posts with a title or content.
				onSubmit={ () => {
					if ( hasEdits ) {
						save( isLive ? mainStatus : draftStatus, ! isLive );
					}
				} }
				aside={
					<>
						<PostTaxonomies
							taxonomyWrapper={ ( selector, taxonomy ) => (
								<Card.Root>
									<Card.Header>
										<Card.Title render={ <h2 /> }>
											{ taxonomy.labels.name }
										</Card.Title>
									</Card.Header>
									<Card.Content>{ selector }</Card.Content>
								</Card.Root>
							) }
						/>
						{ onTrash && ! isNew && (
							<PostTrash onActionPerformed={ onTrash } />
						) }
					</>
				}
			/>
		),
	};
}

/**
 * Makes a post the current one of the editor store, which the taxonomies, the
 * trash button, and the post lock read.
 *
 * @param screen The data of the post's screen.
 * @return Whether the form can be shown.
 */
export function useEditedPost( screen: ScreenData ) {
	const { postType, postId, postLock, postLockUtils } = screen;
	const { setEditedPost, updateEditorSettings, updatePostLock } =
		useDispatch( editorStore );

	useEffect( () => {
		updateEditorSettings( { postLockUtils } );
		updatePostLock( postLock );
		setEditedPost( postType, postId );
	}, [
		postType,
		postId,
		postLock,
		postLockUtils,
		setEditedPost,
		updateEditorSettings,
		updatePostLock,
	] );

	return useSelect(
		( select ) => select( editorStore ).getCurrentPostId() === postId,
		[ postId ]
	);
}
