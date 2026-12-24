import { Button as WCButton } from '@wordpress/components';
import { RecordForm, useRecordForm } from '@wordpress/dataviews';
import { useEffect, useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	callServer,
	inOrder,
	mergeValues,
	RequestError,
	useFormFields,
	type AdminScreenState,
} from '@wordpress/routes-admin-app';
import { Badge, Notice } from '@wordpress/ui';
import {
	getFieldErrors,
	prepareFields,
} from '../../packages/editor/src/components/post-record-form/utils';
import { savePost } from './actions';
import { getPostField } from './fields';
import type { PostFormData, SavedPost, Values } from './types';
import { usePostLock } from './use-post-lock';

const LIVE_STATUSES = [ 'publish', 'private', 'future' ];

/** A form shows one message at a time, so that a problem goes away with the next save. */
const MESSAGE_TOPIC = 'post-form';

const getSaveError = () => __( 'Not saved. Check the marked fields.' );

/** What someone changed, and the part of it that the server is saving. */
interface Changes {
	unsaved: Values;
	saving: Values | null;
}

interface PostFormOptions extends Pick<
	AdminScreenState,
	'change' | 'showMessage'
> {
	/** Called after the server saved the post. */
	onSaved?: ( saved: SavedPost, isFirstSave: boolean ) => void;
	/** Moves the post to the trash. */
	onTrash: ( title: string ) => void;
}

/**
 * Returns the message for a post that the server has saved.
 *
 * @param labels The labels of the post type.
 * @param before The status before.
 * @param status The status that was sent.
 * @param after  The status that the server has.
 */
function getSavedMessage(
	labels: PostFormData[ 'labels' ],
	before: string,
	status: string,
	after: string
) {
	if ( ! LIVE_STATUSES.includes( after ) ) {
		if ( LIVE_STATUSES.includes( before ) ) {
			return labels.reverted;
		}
		return status === 'pending' && before !== 'pending'
			? __( 'Submitted for review.' )
			: __( 'Draft saved.' );
	}
	if ( after === 'future' ) {
		return labels.scheduled;
	}
	return LIVE_STATUSES.includes( before ) ? labels.updated : labels.published;
}

/**
 * Returns the parts of the form of a post, for a page, a drawer, or the space next to
 * a list to lay out.
 *
 * A save shows at once. What someone types meanwhile stays, and when the server refuses
 * the values, they are back in the form as changes, with the messages at their fields.
 *
 * @param data                The form, from `wp_admin_app_get_post_form()`.
 * @param options
 * @param options.change      Runs a server function that changes something.
 * @param options.showMessage Shows a message for a moment.
 * @param options.onSaved     Called after the server saved the post.
 * @param options.onTrash     Moves the post to the trash.
 */
export function usePostForm(
	data: PostFormData,
	{ change, showMessage, onSaved, onTrash }: PostFormOptions
) {
	const { postType, nonce, id, form, labels, statuses, canPublish } = data;
	const [ saved, setSaved ] = useState( data.saved );
	const [ hasSaved, setHasSaved ] = useState( false );
	const [ { unsaved, saving }, setChanges ] = useState< Changes >( {
		unsaved: {},
		saving: null,
	} );
	const [ errors, setErrors ] = useState< Record< string, string > >();

	const { lockedBy, setLockedBy, takeOver } = usePostLock(
		data,
		( current ) => {
			setSaved( current );
			setChanges( { unsaved: {}, saving: null } );
		}
	);
	const isReadOnly = !! lockedBy;

	const item = useMemo(
		() => mergeValues( mergeValues( saved.item, saving ?? {} ), unsaved ),
		[ saved, saving, unsaved ]
	);

	const formFields = useFormFields( data.fields, data.modules );
	const fields = useMemo(
		() =>
			prepareFields( formFields.map( getPostField ), {
				editableMeta: saved.editableMeta,
				titlePlaceholder: data.titlePlaceholder,
				isExcerptInPanel: form.fields?.some(
					( field ) =>
						typeof field !== 'string' &&
						field.id === 'excerpt' &&
						field.layout?.type === 'panel'
				),
				hasTemplates: true,
				isReadOnly,
			} ),
		[
			formFields,
			saved.editableMeta,
			data.titlePlaceholder,
			form,
			isReadOnly,
		]
	);
	const { formProps, validate } = useRecordForm< Values >( {
		data: item,
		fields,
		form,
		errors,
		onChange: ( edits ) =>
			setChanges( ( old ) => ( {
				...old,
				unsaved: mergeValues( old.unsaved, edits ),
			} ) ),
	} );

	const hasChanges = Object.keys( unsaved ).length > 0;
	const isUnsafe = ( hasChanges || !! saving ) && ! isReadOnly;
	useEffect( () => {
		if ( ! isUnsafe ) {
			return;
		}
		const onBeforeUnload = ( event: Event ) => event.preventDefault();
		window.addEventListener( 'beforeunload', onBeforeUnload );
		return () =>
			window.removeEventListener( 'beforeunload', onBeforeUnload );
	}, [ isUnsafe ] );

	// Only a draft can be saved while required fields are empty.
	const save = ( status: string, isDraft: boolean ) => {
		if ( saving || isReadOnly ) {
			return;
		}
		if ( ! validate( { isDraft } ) ) {
			showMessage( { content: getSaveError(), topic: MESSAGE_TOPIC } );
			return;
		}
		const changes = { ...unsaved, status };
		setChanges( { unsaved: {}, saving: changes } );
		setErrors( undefined );
		const restore = () =>
			setChanges( ( { unsaved: newer } ) => ( {
				unsaved: mergeValues( unsaved, newer ),
				saving: null,
			} ) );
		change(
			async () => {
				let result;
				try {
					result = await inOrder( () =>
						callServer( () =>
							savePost( postType, nonce, id, changes )
						)
					);
				} catch ( error ) {
					restore();
					throw error instanceof RequestError
						? error
						: new RequestError(
								__(
									'The changes could not be saved. Copy them, reload the page and try again.'
								),
								{ cause: error }
							);
				}
				if ( 'lockedBy' in result ) {
					restore();
					setLockedBy( result.lockedBy );
					return __( 'Not saved.' );
				}
				setSaved( result.saved );
				if ( ! result.saved.isNew ) {
					onSaved?.( result.saved, saved.isNew );
				}
				if ( result.error ) {
					restore();
					const fieldErrors = getFieldErrors( result.error );
					setErrors( fieldErrors );
					return fieldErrors
						? getSaveError()
						: result.error.message || __( 'Saving failed.' );
				}
				setChanges( ( old ) => ( { ...old, saving: null } ) );
				setHasSaved( true );
				const { link } = result.saved;
				return {
					content: getSavedMessage(
						labels,
						saved.isNew ? '' : saved.item.status,
						status,
						result.saved.item.status
					),
					actions: link ? [ { label: labels.view, url: link } ] : [],
					topic: MESSAGE_TOPIC,
				};
			},
			undefined,
			MESSAGE_TOPIC
		);
	};

	// A save shows as if it was done.
	const currentStatus: string = saving?.status ?? saved.item.status;
	const isNew = saved.isNew && ! saving;
	const isLive = LIVE_STATUSES.includes( currentStatus );
	const isEditedLive = LIVE_STATUSES.includes( item.status );
	const draftStatus = item.status === 'pending' ? 'pending' : 'draft';
	let mainStatus = isEditedLive ? item.status : 'publish';
	let mainLabel: string = __( 'Publish' );
	if ( isLive ) {
		// The status field decides, so that a post can go back to a draft.
		mainStatus = item.status;
		mainLabel =
			hasSaved && ! hasChanges && ! saving ? __( 'Saved' ) : __( 'Save' );
	} else if ( ! canPublish ) {
		mainStatus = 'pending';
		mainLabel = __( 'Submit for review' );
	} else if (
		item.status === 'future' ||
		( unsaved.date && new Date( unsaved.date ) > new Date() )
	) {
		mainLabel = __( 'Schedule' );
	}
	const title: string = mergeValues( saved.item, saving ?? {} ).title;

	return {
		/** The values, with what is not saved yet. */
		item,
		saved,
		hasChanges,
		isReadOnly,
		heading: isNew ? labels.add : title || __( '(no title)' ),
		// Like in the list, a post says when it is not published.
		badge: ! isNew && currentStatus !== 'publish' && (
			<Badge intent="draft">
				{ statuses[ currentStatus ] ?? currentStatus }
			</Badge>
		),
		/** The buttons, for below the fields. With the keyboard, they have to come after them. */
		footer: ! isReadOnly && (
			<>
				{ data.canDelete && ! saved.isNew && (
					<WCButton
						__next40pxDefaultSize
						variant="tertiary"
						isDestructive
						onClick={ () => onTrash( saved.item.title ) }
					>
						{ __( 'Move to trash' ) }
					</WCButton>
				) }
				<div className="admin-post-form__buttons">
					{ ! isLive && (
						<WCButton
							variant="tertiary"
							__next40pxDefaultSize
							accessibleWhenDisabled
							disabled={ ! hasChanges || !! saving }
							onClick={ () => save( draftStatus, true ) }
						>
							{ __( 'Save draft' ) }
						</WCButton>
					) }
					<WCButton
						variant="primary"
						__next40pxDefaultSize
						accessibleWhenDisabled
						disabled={
							( ( isLive || ! canPublish ) && ! hasChanges ) ||
							!! saving
						}
						onClick={ () => save( mainStatus, false ) }
					>
						{ mainLabel }
					</WCButton>
				</div>
			</>
		),
		form: (
			<>
				{ lockedBy && (
					<Notice.Root
						intent="warning"
						className="admin-post-form__lock"
					>
						<Notice.Title>
							{ sprintf(
								/* translators: %s: Name of a user. */
								__( '%s is editing this now.' ),
								lockedBy.name
							) }
						</Notice.Title>
						<Notice.Description>
							{ hasChanges
								? __(
										'Your last changes are not saved. You can still copy them.'
									)
								: __(
										'You can see it, but not change it. When you take over, the other person can no longer save.'
									) }
						</Notice.Description>
						{ lockedBy.canTakeOver && (
							<Notice.Actions>
								<Notice.ActionButton
									onClick={ () =>
										change(
											takeOver,
											undefined,
											MESSAGE_TOPIC
										)
									}
								>
									{ __( 'Take over' ) }
								</Notice.ActionButton>
							</Notice.Actions>
						) }
					</Notice.Root>
				) }
				<RecordForm
					{ ...formProps }
					label={ labels.edit }
					onSubmit={ () => {
						if ( hasChanges ) {
							save( isLive ? mainStatus : draftStatus, ! isLive );
						}
					} }
				/>
			</>
		),
	};
}
