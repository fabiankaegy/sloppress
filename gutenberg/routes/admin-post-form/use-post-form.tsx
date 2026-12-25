import { Button as WCButton } from '@wordpress/components';
import { useEvent } from '@wordpress/compose';
import { RecordForm, useRecordForm } from '@wordpress/dataviews';
import type { Field } from '@wordpress/dataviews';
import { useEffect, useMemo, useState } from '@wordpress/element';
import { decodeEntities } from '@wordpress/html-entities';
import { __, sprintf } from '@wordpress/i18n';
import {
	inOrder,
	NOT_ON_PHONE,
	RequestError,
	type AdminScreenState,
} from '@wordpress/routes-admin-app';
import { Badge, Notice } from '@wordpress/ui';
import {
	getFieldErrors,
	prepareFields,
} from '../../packages/editor/src/components/post-record-form/utils';
import {
	addClassicValues,
	CLASSIC_VALUES_FIELD,
	ClassicValues,
} from './classic-values';
import { ContentContext } from './content-control';
import { getPostField, withoutOnlyHeading } from './fields';
import { KnownItemsContext, useFormFields } from './form-controls';
import { getSavedBoxes, previewPostForm, savePostForm } from './functions';
import { mergeValues } from './merge-values';
import { withPluginMessage } from './plugin-message';
import type { PostBoxes, PostFormData, SavedPost, Values } from './types';
import { usePostBoxes } from './use-post-boxes';
import { usePostLock } from './use-post-lock';

const LIVE_STATUSES = [ 'publish', 'private', 'future' ];

/** The buttons have the IDs of the classic screen when there are boxes, because plugins look for them. */
const BUTTON_IDS = { draft: 'save-post', main: 'publish' };

/** A form shows one message at a time, so that a problem goes away with the next save. */
const MESSAGE_TOPIC = 'post-form';

/** It shows after the title when there are boxes. */
const CLASSIC_FIELD: Field< Values > = {
	id: CLASSIC_VALUES_FIELD,
	type: 'text',
	label: '',
	Edit: ClassicValues,
};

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
	/** What a newer version of the screen has for the post. */
	latest?: SavedPost;
	/** What plugins add to the classic screen. */
	boxes?: PostBoxes | null;
	/** Whether someone is working in the form, so that others can not. */
	isActive?: boolean;
	/** Called in the transition of a save, before the server answers. */
	onSaving?: (
		changes: Values,
		request: ReturnType< typeof savePostForm >
	) => void;
	/** Called after the server saved the post. */
	onSaved?: ( saved: SavedPost, isFirstSave: boolean ) => void;
	/** Moves the post to the trash. */
	onTrash: ( post: { id: number; title: string; status: string } ) => void;
}

/**
 * Returns the newer one of two versions of a post.
 *
 * @param old   The version that the form has.
 * @param other Another version, which can be from a request that took longer.
 */
const getNewer = ( old: SavedPost, other: SavedPost ) =>
	( other.item.modified_gmt ?? '' ) >= ( old.item.modified_gmt ?? '' )
		? other
		: old;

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
 * @param options.change      Runs what changes something on the server.
 * @param options.showMessage Shows a message for a moment.
 * @param options.latest      What a newer version of the screen has for the post.
 * @param options.boxes       What plugins add to the classic screen.
 * @param options.isActive    Whether someone is working in the form.
 * @param options.onSaving    Called in the transition of a save, before the server answers.
 * @param options.onSaved     Called after the server saved the post.
 * @param options.onTrash     Moves the post to the trash.
 */
export function usePostForm(
	data: PostFormData,
	{
		change,
		showMessage,
		latest = data.saved,
		boxes,
		isActive = true,
		onSaving,
		onSaved,
		onTrash,
	}: PostFormOptions
) {
	const { postType, id, labels, statuses, canPublish } = data;
	// The box of a plugin also has the status then.
	const hasOwnButtons = !! boxes?.hasOwnButtons;
	const form = useMemo(
		() =>
			withoutOnlyHeading(
				boxes && data.form.fields
					? {
							...data.form,
							fields: addClassicValues( data.form.fields ),
						}
					: data.form,
				!! boxes && /\bpostbox\b/.test( boxes.main )
			),
		[ boxes, data.form ]
	);
	const [ saved, setSaved ] = useState( data.saved );
	const [ lastLatest, setLastLatest ] = useState( latest );
	if ( latest !== lastLatest ) {
		setLastLatest( latest );
		setSaved( getNewer( saved, latest ) );
	}
	const [ hasSaved, setHasSaved ] = useState( false );
	const [ { unsaved, saving }, setChanges ] = useState< Changes >( {
		unsaved: {},
		saving: null,
	} );
	const [ errors, setErrors ] = useState< Record< string, string > >();

	const { lockedBy, setLockedBy, takeOver } = usePostLock(
		data,
		isActive,
		( current, isTakeOver ) => {
			setSaved( ( old ) =>
				isTakeOver
					? getNewer( old, current )
					: // The answer can be from before a save in the same second.
						getNewer( current, old )
			);
			if ( isTakeOver ) {
				setChanges( { unsaved: {}, saving: null } );
				if ( boxes ) {
					// The other person may have changed them, and only the server has their markup.
					window.location.reload();
				}
			}
		}
	);
	const isReadOnly = !! lockedBy;

	const defaults = saved.isNew ? data.defaults : undefined;
	const item = useMemo(
		() =>
			mergeValues(
				mergeValues( { ...saved.item, ...defaults }, saving ?? {} ),
				unsaved
			),
		[ saved, defaults, saving, unsaved ]
	);

	const formFields = useFormFields( data.fields, data.modules );
	const fields = useMemo(
		() => [
			CLASSIC_FIELD,
			...prepareFields( formFields.map( getPostField ), {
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
		],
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

	const postBoxes = usePostBoxes( boxes, {
		formRef: formProps.formRef,
		item,
		isReadOnly,
		getSaved: ( url ) => getSavedBoxes( postType, id, url ),
		onSubmit( button ) {
			if ( hasOwnButtons ) {
				if ( postBoxes?.isPreview() ) {
					preview();
				} else {
					save(
						undefined,
						! isLive && button?.getAttribute( 'name' ) !== 'publish'
					);
				}
			} else if ( button?.id === BUTTON_IDS.draft ) {
				save( draftStatus, true );
			} else if ( button?.id === BUTTON_IDS.main ) {
				save( mainStatus, false );
			} else {
				// A script of a plugin sends the form, and knows why.
				saveAsBefore();
			}
		},
	} );

	const contentContext = useMemo(
		() => ( { boxes, isReadOnly } ),
		[ boxes, isReadOnly ]
	);

	const hasChanges = Object.keys( unsaved ).length > 0;
	const onBeforeUnload = useEvent( ( event: Event ) => {
		if (
			! isReadOnly &&
			! postBoxes?.isLeaving() &&
			( hasChanges ||
				( saving && ! postBoxes?.isSaved() ) ||
				postBoxes?.hasChanges() )
		) {
			event.preventDefault();
		}
	} );
	const canBeUnsafe =
		( hasChanges || !! saving || !! postBoxes ) && ! isReadOnly;
	useEffect( () => {
		if ( ! canBeUnsafe ) {
			return;
		}
		window.addEventListener( 'beforeunload', onBeforeUnload );
		return () =>
			window.removeEventListener( 'beforeunload', onBeforeUnload );
	}, [ canBeUnsafe, onBeforeUnload ] );

	// Only a draft can be saved while required fields are empty.
	const save = (
		/** The box of a plugin can have it instead. */
		status: string | undefined,
		isDraft: boolean,
		/** Called when the save is over, without a result when it did not work. */
		onDone?: ( result?: SavedPost ) => void
	) => {
		if ( saving || isReadOnly ) {
			return;
		}
		if ( ! validate( { isDraft } ) ) {
			onDone?.();
			showMessage( { content: getSaveError(), topic: MESSAGE_TOPIC } );
			return;
		}
		const edits = { ...defaults, ...unsaved, ...postBoxes?.getTexts() };
		const changes: Values = status ? { ...edits, status } : edits;
		setChanges( { unsaved: {}, saving: changes } );
		setErrors( undefined );
		const sentBoxes = postBoxes?.read( changes );
		const restore = () => {
			sentBoxes?.keep();
			onDone?.();
			setChanges( ( { unsaved: newer } ) => ( {
				unsaved: mergeValues( edits, newer ),
				saving: null,
			} ) );
		};
		change(
			async () => {
				const request = inOrder( () =>
					savePostForm( postType, id, changes )
				);
				onSaving?.( changes, request );
				let result;
				try {
					result = await request;
				} catch ( error ) {
					restore();
					throw error instanceof RequestError
						? error
						: new RequestError(
								__(
									'The changes could not be saved. Copy them, reload the page and try again.'
								),
								undefined,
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
				const { link } = result.saved;
				const message = withPluginMessage(
					{
						content:
							! status && result.saved.item.status !== 'draft'
								? labels.updated
								: getSavedMessage(
										labels,
										saved.isNew ? '' : saved.item.status,
										status ?? 'draft',
										result.saved.item.status
									),
						actions: link
							? [ { label: labels.view, url: link } ]
							: [],
						topic: MESSAGE_TOPIC,
					},
					// The boxes can still change the status.
					status ? result.message : null
				);
				if ( sentBoxes ) {
					const { saved: newSaved, hasNewRevision } = result;
					let current;
					try {
						// WordPress saves them for a post that it has.
						current = await sentBoxes.save(
							message,
							hasNewRevision,
							() => onDone?.( newSaved )
						);
					} catch ( error ) {
						setChanges( ( old ) => ( { ...old, saving: null } ) );
						onDone?.();
						throw error;
					}
					if ( current ) {
						// Plugins can change the post when they save their boxes.
						setSaved( current );
						setChanges( ( old ) => ( { ...old, saving: null } ) );
						setHasSaved( true );
						if ( newSaved.isNew && ! current.isNew ) {
							onSaved?.( current, true );
						}
					}
					return undefined;
				}
				setChanges( ( old ) => ( { ...old, saving: null } ) );
				setHasSaved( true );
				onDone?.( result.saved );
				return message;
			},
			undefined,
			MESSAGE_TOPIC
		);
	};

	// A save shows as if it was done.
	const currentStatus: string = saving?.status ?? saved.item.status;
	const isNew = saved.isNew && ! saving;
	const canHaveChanges = hasChanges || !! postBoxes?.isUsed;
	const isLive = LIVE_STATUSES.includes( currentStatus );
	const isEditedLive = LIVE_STATUSES.includes( item.status );
	const draftStatus = item.status === 'pending' ? 'pending' : 'draft';
	let mainStatus = isEditedLive ? item.status : 'publish';
	let mainLabel: string = __( 'Publish' );
	if ( isLive ) {
		// The status field decides, so that a post can go back to a draft.
		mainStatus = item.status;
		mainLabel =
			hasSaved && ! canHaveChanges && ! saving
				? __( 'Saved' )
				: __( 'Save' );
	} else if ( ! canPublish ) {
		mainStatus = 'pending';
		mainLabel = __( 'Submit for review' );
	} else if (
		item.status === 'future' ||
		( unsaved.date && new Date( unsaved.date ) > new Date() )
	) {
		mainLabel = __( 'Schedule' );
	}
	const canSave = canHaveChanges && ! saving;
	const saveAsBefore = () =>
		save( isLive ? mainStatus : draftStatus, ! isLive );
	/** Opens the post with what is not saved. The changes of a post that visitors see go to an autosave. */
	const preview = () => {
		// Browsers only open a tab right after a click.
		const tab = window.open( '', `wp-preview-${ id }` );
		const show = ( url?: string | null ) => {
			if ( tab && url ) {
				tab.location.href = url;
			} else {
				tab?.close();
			}
		};
		if ( hasOwnButtons ? currentStatus === 'draft' : ! isLive ) {
			save( hasOwnButtons ? undefined : draftStatus, true, ( result ) =>
				show( result?.previewLink )
			);
			return;
		}
		const changes = { ...unsaved, ...postBoxes?.getTexts() };
		change( async () => {
			try {
				const { link, error } = await previewPostForm(
					postType,
					id,
					changes
				);
				if ( error ) {
					setErrors( getFieldErrors( error ) );
					throw new RequestError( error.message );
				}
				show( postBoxes ? await postBoxes.preview( changes ) : link );
			} catch ( error ) {
				show();
				throw error;
			}
		} );
	};

	// With boxes, a button sends the form, so that plugins can stop it.
	const getSaveProps = (
		button: keyof typeof BUTTON_IDS,
		onClick: () => void
	) =>
		postBoxes
			? ( {
					type: 'submit',
					form: postBoxes.formProps.attributes.id,
					id: BUTTON_IDS[ button ],
				} as const )
			: { onClick };
	const title: string = mergeValues( saved.item, saving ?? {} ).title;

	return {
		/** The values, with what is not saved yet. */
		item,
		saved,
		hasChanges,
		isReadOnly,
		heading: isNew
			? labels.add
			: decodeEntities( title ) || __( '(no title)' ),
		// Like in the list, a post says when it is not published.
		badge: ! isNew && currentStatus !== 'publish' && (
			<Badge intent="draft">
				{ statuses[ currentStatus ] ?? currentStatus }
			</Badge>
		),
		/** Opens the preview, when there is one. The footer has a button for it, but not on a phone. */
		preview:
			saved.previewLink && ! isReadOnly && ! hasOwnButtons
				? preview
				: undefined,
		/** The buttons, for below the fields. With the keyboard, they have to come after them. */
		footer: ! isReadOnly && ! hasOwnButtons && (
			<>
				{ data.canDelete && ! saved.isNew && (
					<WCButton
						__next40pxDefaultSize
						variant="tertiary"
						isDestructive
						onClick={ () => {
							const { title: name, status } = saved.item;
							onTrash( { id, title: name, status } );
						} }
					>
						{ __( 'Move to trash' ) }
					</WCButton>
				) }
				<div className="admin-post-form__buttons">
					{ /* Without the ID of the classic screen, whose script would send the form. */ }
					{ saved.previewLink && (
						<WCButton
							className={ NOT_ON_PHONE }
							variant="tertiary"
							__next40pxDefaultSize
							accessibleWhenDisabled
							disabled={ !! saving }
							onClick={ preview }
						>
							{ __( 'Preview' ) }
						</WCButton>
					) }
					{ ! isLive && (
						<WCButton
							variant="tertiary"
							__next40pxDefaultSize
							accessibleWhenDisabled
							disabled={ ! canSave }
							{ ...getSaveProps( 'draft', () =>
								save( draftStatus, true )
							) }
						>
							{ __( 'Save draft' ) }
						</WCButton>
					) }
					<WCButton
						variant="primary"
						__next40pxDefaultSize
						accessibleWhenDisabled
						disabled={
							isLive || ! canPublish ? ! canSave : !! saving
						}
						isBusy={ !! postBoxes && !! saving }
						{ ...getSaveProps( 'main', () =>
							save( mainStatus, false )
						) }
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
				<KnownItemsContext.Provider value={ saved.knownItems }>
					<ContentContext.Provider value={ contentContext }>
						<RecordForm
							{ ...formProps }
							{ ...postBoxes?.formProps }
							label={ labels.edit }
							onSubmit={ () => {
								if ( hasOwnButtons ) {
									postBoxes?.clickOwnButton();
								} else if ( postBoxes ) {
									document
										.getElementById(
											isLive
												? BUTTON_IDS.main
												: BUTTON_IDS.draft
										)
										?.click();
								} else if ( canSave ) {
									saveAsBefore();
								}
							} }
						/>
					</ContentContext.Provider>
				</KnownItemsContext.Provider>
			</>
		),
	};
}
