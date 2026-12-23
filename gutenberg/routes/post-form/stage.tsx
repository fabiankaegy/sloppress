import { Page } from '@wordpress/admin-ui';
import { Button as WCButton } from '@wordpress/components';
import { useEvent } from '@wordpress/compose';
import { store as coreStore } from '@wordpress/core-data';
import { useDispatch, useSelect } from '@wordpress/data';
import { DataForm, useFormValidity } from '@wordpress/dataviews';
import type { Form } from '@wordpress/dataviews';
import {
	PostLockedModal,
	PostTaxonomies,
	PostTrash,
	privateApis as editorPrivateApis,
	store as editorStore,
} from '@wordpress/editor';
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { decodeEntities } from '@wordpress/html-entities';
import { __ } from '@wordpress/i18n';
import { isKeyboardEvent } from '@wordpress/keycodes';
import { store as noticesStore } from '@wordpress/notices';
import { unlock } from '@wordpress/routes-lock-unlock';
import {
	Badge,
	// `Breadcrumbs` from `@wordpress/admin-ui` only links to routes of this page.
	// eslint-disable-next-line @wordpress/use-recommended-components
	Breadcrumb,
	Card,
	Text,
} from '@wordpress/ui';
import { useViewConfig } from '@wordpress/views';
import { getScreenData } from './screen-data';
import { prepareFields, splitForm, withoutRequired } from './utils';
import styles from './style.module.scss';

const { usePostFields } = unlock( editorPrivateApis );

const EMPTY_FORM: Form = { fields: [] };
const VIEW_CONFIG_FIELDS = [ 'form' ];
const LIVE_STATUSES = [ 'publish', 'private', 'future' ];

function PostForm() {
	const { postType, postId, titlePlaceholder, templates, editUrl, listUrl } =
		getScreenData();
	const formRef = useRef< HTMLFormElement >( null );
	const [ savingStatus, setSavingStatus ] = useState< string >();

	const { record, edited, hasEdits, type, statuses } = useSelect(
		( select ) => {
			const {
				getEntityRecord,
				getEditedEntityRecord,
				hasEditsForEntityRecord,
				getPostType,
				getEntityRecords,
			} = select( coreStore );
			const args = [ 'postType', postType, postId ] as const;
			return {
				record: getEntityRecord( ...args ) as Record< string, any >,
				edited: getEditedEntityRecord( ...args ) as Record<
					string,
					any
				>,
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

	// The server names a new post "Auto Draft" until it is saved.
	const post = useMemo( (): Record< string, any > => {
		const data = { ...edited, available_templates: templates ?? {} };
		if ( ! isNew ) {
			return data;
		}
		return {
			...data,
			title: edited.title === record.title?.raw ? '' : edited.title,
			status: edited.status === 'auto-draft' ? 'draft' : edited.status,
		};
	}, [ edited, isNew, record.title?.raw, templates ] );

	const { form = EMPTY_FORM } = useViewConfig( {
		kind: 'postType',
		name: postType,
		fields: VIEW_CONFIG_FIELDS,
	} );
	const { content, settings } = useMemo( () => splitForm( form ), [ form ] );

	const registeredFields = usePostFields( { postType } );
	const fields = useMemo(
		() =>
			prepareFields(
				// Without templates to choose from, there is no field for them.
				( registeredFields as any[] ).filter(
					( { id } ) =>
						id !== 'template' ||
						! templates ||
						Object.keys( templates ).length > 0
				),
				record._links?.[ 'wp:action-edit-meta' ]?.[ 0 ]?.keys ?? [],
				titlePlaceholder
			),
		[ registeredFields, record._links, templates, titlePlaceholder ]
	);
	const draftFields = useMemo( () => withoutRequired( fields ), [ fields ] );
	const { validity, isValid } = useFormValidity( post, fields, form );
	const { isValid: isValidDraft } = useFormValidity(
		post,
		draftFields,
		form
	);

	const { editEntityRecord, saveEditedEntityRecord } =
		useDispatch( coreStore );
	const { createSuccessNotice, createErrorNotice } =
		useDispatch( noticesStore );

	const onChange = ( edits: Record< string, any > ) =>
		editEntityRecord( 'postType', postType, postId, edits );

	// Only a draft can be saved while required fields are empty.
	const save = async ( status: string, isDraft: boolean ) => {
		if ( savingStatus ) {
			return;
		}
		if ( isDraft ? ! isValidDraft : ! isValid ) {
			// Shows the message of each field and moves the focus to the first.
			formRef.current?.reportValidity();
			createErrorNotice( __( 'Not saved. Check the marked fields.' ), {
				id: 'post-form-save',
				type: 'snackbar',
			} );
			return;
		}

		setSavingStatus( status );
		const previousStatus = edited.status;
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
			if ( isNew ) {
				// A reload would create another post.
				window.history.replaceState(
					window.history.state,
					'',
					editUrl
				);
			}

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
			createErrorNotice(
				( error as Error )?.message || __( 'Saving failed.' ),
				{ id: 'post-form-save', type: 'snackbar' }
			);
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

	// The save shortcut of the page only knows posts with a title or content.
	const onSaveShortcut = useEvent( () => {
		if ( hasEdits ) {
			save( isLive ? mainStatus : draftStatus, ! isLive );
		}
	} );
	useEffect( () => {
		const onKeyDown = ( event: KeyboardEvent ) => {
			if ( isKeyboardEvent.primary( event as any, 's' ) ) {
				event.preventDefault();
				event.stopPropagation();
				onSaveShortcut();
			}
		};
		window.addEventListener( 'keydown', onKeyDown, true );
		return () => window.removeEventListener( 'keydown', onKeyDown, true );
	}, [ onSaveShortcut ] );

	const statusName =
		statuses?.find( ( { slug } ) => slug === record.status )?.name ??
		record.status;
	const heading = isNew
		? type?.labels?.add_new_item
		: decodeEntities( post.title ) || __( '(no title)' );

	return (
		<Page
			ariaLabel={ type?.labels?.edit_item }
			breadcrumbs={
				<Breadcrumb.Root aria-label={ __( 'Breadcrumbs' ) }>
					<Breadcrumb.LinkItem href={ listUrl }>
						{ type?.labels?.name ?? '' }
					</Breadcrumb.LinkItem>
					<Breadcrumb.CurrentItem
						render={
							<Text variant="heading-lg" render={ <h1 /> } />
						}
					>
						{ heading ?? '' }
					</Breadcrumb.CurrentItem>
				</Breadcrumb.Root>
			}
			badges={
				! isNew && (
					<Badge
						intent={
							record.status === 'publish' ? 'stable' : 'draft'
						}
					>
						{ statusName }
					</Badge>
				)
			}
			actions={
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
			}
		>
			<form
				ref={ formRef }
				noValidate
				className={ styles.scroller }
				onSubmit={ ( event ) => {
					event.preventDefault();
					save( isLive ? mainStatus : draftStatus, ! isLive );
				} }
			>
				{ registeredFields.length > 0 && (
					<div className={ styles.columns }>
						<div className={ styles.content }>
							<DataForm
								data={ post }
								fields={ fields }
								form={ content }
								validity={ validity }
								onChange={ onChange }
							/>
						</div>
						<div className={ styles.settings }>
							<Card.Root>
								<Card.Content>
									<DataForm
										data={ post }
										fields={ fields }
										form={ settings }
										validity={ validity }
										onChange={ onChange }
									/>
								</Card.Content>
							</Card.Root>
							<PostTaxonomies
								taxonomyWrapper={ ( selector, taxonomy ) => (
									<Card.Root>
										<Card.Header>
											<Card.Title render={ <h2 /> }>
												{ taxonomy.labels.name }
											</Card.Title>
										</Card.Header>
										<Card.Content>
											{ selector }
										</Card.Content>
									</Card.Root>
								) }
							/>
							{ ! isNew && (
								<PostTrash
									onActionPerformed={ () => {
										window.location.href = listUrl;
									} }
								/>
							) }
						</div>
					</div>
				) }
			</form>
		</Page>
	);
}

/**
 * Makes the post the current one of the editor store, which the taxonomies,
 * the trash button, and the post lock read.
 */
function Stage() {
	const { postType, postId, postLock, postLockUtils } = getScreenData();
	const isReady = useSelect(
		( select ) => select( editorStore ).getCurrentPostId() === postId,
		[ postId ]
	);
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

	return (
		isReady && (
			<>
				<PostForm />
				<PostLockedModal />
			</>
		)
	);
}

export const stage = Stage;
