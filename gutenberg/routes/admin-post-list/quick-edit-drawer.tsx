import { Button as WCButton } from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { useDispatch, useSelect } from '@wordpress/data';
import {
	RecordForm,
	useRecordForm,
	type Field,
	type Form,
} from '@wordpress/dataviews';
import { privateApis as editorPrivateApis } from '@wordpress/editor';
import {
	useEffect,
	useLayoutEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { decodeEntities } from '@wordpress/html-entities';
import { __, sprintf } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import { unlock } from '@wordpress/routes-lock-unlock';
import {
	// eslint-disable-next-line @wordpress/use-recommended-components
	Drawer,
} from '@wordpress/ui';
import { addQueryArgs } from '@wordpress/url';
import { getSaveErrorMessage } from '../post-form/save-error';
import ListDrawer, { ListDrawerHeader } from './list-drawer';

const { usePostFields, usePostRecordForm } = unlock( editorPrivateApis );

type Edits = Record< string, any >;

const LIVE_STATUSES = [ 'publish', 'private', 'future' ];
const BULK_FIELDS = [ 'status', 'date', 'author', 'discussion' ];

// The property of the post that a field shows, if it has another name.
const FIELD_PROPERTIES: Record< string, string > = {
	publish_date: 'date',
	discussion: 'comment_status',
};

const toCard = ( id: string, children: Form[ 'fields' ] ) => ( {
	id,
	layout: { type: 'card' as const, withHeader: false as const },
	children: children ?? [],
} );

interface EditorProps {
	postType: string;
	form: Form;
	save: () => void;
	hasEdits: boolean;
	isSaving: boolean;
}

function Footer( {
	hasEdits,
	isSaving,
	onSave,
}: {
	hasEdits: boolean;
	isSaving: boolean;
	onSave: () => void;
} ) {
	return (
		<Drawer.Footer>
			<WCButton
				variant="primary"
				size="compact"
				accessibleWhenDisabled
				disabled={ ! hasEdits || isSaving }
				isBusy={ isSaving }
				onClick={ onSave }
			>
				{ __( 'Save' ) }
			</WCButton>
		</Drawer.Footer>
	);
}

function PostEditor( {
	postType,
	postId,
	form,
	save,
	hasEdits,
	isSaving,
}: EditorProps & { postId: string } ) {
	const { createErrorNotice } = useDispatch( noticesStore );
	// The title is what the post is, and the other fields are its settings.
	const quickEditForm = useMemo(
		(): Form => ( {
			...form,
			fields: [ toCard( 'content', [ 'title' ] ), ...form.fields! ],
		} ),
		[ form ]
	);
	const { post, isReady, validate, formProps } = usePostRecordForm( {
		postType,
		postId: Number( postId ),
		form: quickEditForm,
	} );

	const onSave = () => {
		if ( ! hasEdits || isSaving ) {
			return;
		}
		if (
			validate( { isDraft: ! LIVE_STATUSES.includes( post.status ) } )
		) {
			save();
		} else {
			createErrorNotice( getSaveErrorMessage(), {
				id: 'post-form-save',
				type: 'snackbar',
			} );
		}
	};

	return (
		<>
			<ListDrawerHeader
				title={ decodeEntities( post.title ) || __( '(no title)' ) }
				pageUrl={ addQueryArgs( 'post.php', {
					post: postId,
					action: 'edit',
				} ) }
			/>
			<Drawer.Content>
				{ isReady && (
					<RecordForm { ...formProps } onSubmit={ onSave } />
				) }
			</Drawer.Content>
			<Footer
				hasEdits={ hasEdits }
				isSaving={ isSaving }
				onSave={ onSave }
			/>
		</>
	);
}

/**
 * Returns what several posts have in common.
 *
 * @param postType
 * @param postIds
 */
function useCommonValues( postType: string, postIds: string[] ) {
	const posts = useSelect(
		( select ) =>
			postIds.map( ( id ) =>
				select( coreStore ).getEntityRecord( 'postType', postType, id )
			) as ( Edits | undefined )[],
		[ postType, postIds ]
	);
	return useMemo( () => {
		const [ first, ...others ] = posts;
		return Object.fromEntries(
			Object.entries( first ?? {} ).filter( ( [ key, value ] ) =>
				others.every( ( post ) => post?.[ key ] === value )
			)
		);
	}, [ posts ] );
}

function BulkEditor( {
	postType,
	postIds,
	title,
	form,
	edits,
	onChange,
	save,
	hasEdits,
	isSaving,
}: EditorProps & {
	postIds: string[];
	title: string;
	edits: Edits;
	onChange: ( edits: Edits ) => void;
} ) {
	const bulkForm = useMemo(
		(): Form => ( {
			...form,
			fields: [
				toCard(
					'settings',
					form.fields?.filter( ( field ) =>
						BULK_FIELDS.includes(
							typeof field === 'string' ? field : field.id
						)
					)
				),
			],
		} ),
		[ form ]
	);
	const values = useCommonValues( postType, postIds );
	const data = useMemo(
		(): Edits => ( { ...values, ...edits } ),
		[ values, edits ]
	);
	const postFields: Field< Edits >[] = usePostFields( { postType } );
	const fields = useMemo(
		() =>
			postFields.map( ( field ) =>
				( FIELD_PROPERTIES[ field.id ] ?? field.id ) in data
					? field
					: { ...field, render: () => <>{ __( 'Mixed' ) }</> }
			),
		[ postFields, data ]
	);
	const { formProps } = useRecordForm< Edits >( {
		data,
		fields,
		form: bulkForm,
		onChange,
	} );
	const onSave = () => {
		if ( hasEdits && ! isSaving ) {
			save();
		}
	};

	return (
		<>
			<ListDrawerHeader title={ title } />
			<Drawer.Content>
				<RecordForm { ...formProps } onSubmit={ onSave } />
			</Drawer.Content>
			<Footer
				hasEdits={ hasEdits }
				isSaving={ isSaving }
				onSave={ onSave }
			/>
		</>
	);
}

/**
 * Gives the focus back to what opened the drawer. After a save, the drawer cannot
 * do that, because the list does not take the focus while it loads.
 *
 * @param isOpen
 * @param isListLoading
 */
function useReturnedFocus( isOpen: boolean, isListLoading: boolean ) {
	const openerRef = useRef< HTMLElement | null >( null );
	useLayoutEffect( () => {
		if ( isOpen ) {
			// eslint-disable-next-line @wordpress/no-global-active-element -- The list is not in a frame.
			openerRef.current = document.activeElement as HTMLElement | null;
		}
	}, [ isOpen ] );
	useEffect( () => {
		if ( isOpen || isListLoading ) {
			return;
		}
		const opener = openerRef.current;
		openerRef.current = null;
		if ( opener?.ownerDocument.activeElement === document.body ) {
			opener.focus();
		}
	}, [ isOpen, isListLoading ] );
}

interface QuickEditDrawerProps {
	postType: string;
	/** The posts to edit. The drawer is closed without any. */
	postIds: string[];
	form: Form;
	isListLoading: boolean;
	onClose: () => void;
	/** Called after the posts were saved. */
	onSave: () => void;
}

/**
 * Edits the settings of one post, or of several at once, over the list.
 *
 * @param props
 * @param props.postType
 * @param props.postIds
 * @param props.form
 * @param props.isListLoading
 * @param props.onClose
 * @param props.onSave
 */
export default function QuickEditDrawer( {
	postType,
	postIds,
	form,
	isListLoading,
	onClose,
	onSave,
}: QuickEditDrawerProps ) {
	useReturnedFocus( postIds.length > 0, isListLoading );
	// They stay while the drawer closes, so that its content does not vanish.
	const [ shownIds, setShownIds ] = useState( postIds );
	if ( postIds.length > 0 && postIds !== shownIds ) {
		setShownIds( postIds );
	}
	const isBulk = shownIds.length > 1;
	const [ isClosing, setIsClosing ] = useState( false );
	const [ isSaving, setIsSaving ] = useState( false );
	const [ bulkEdits, setBulkEdits ] = useState< Edits >( {} );

	const { labels, hasPostEdits } = useSelect(
		( select ) => {
			const { getPostType, hasEditsForEntityRecord } =
				select( coreStore );
			return {
				labels: getPostType( postType )?.labels,
				hasPostEdits:
					shownIds.length === 1 &&
					hasEditsForEntityRecord(
						'postType',
						postType,
						shownIds[ 0 ]
					),
			};
		},
		[ postType, shownIds ]
	);
	const hasEdits = isBulk
		? Object.keys( bulkEdits ).length > 0
		: hasPostEdits;

	const { editEntityRecord, saveEditedEntityRecord, clearEntityRecordEdits } =
		useDispatch( coreStore );
	const { createSuccessNotice, createErrorNotice } =
		useDispatch( noticesStore );
	const clearPostEdits = () =>
		shownIds.forEach( ( id ) =>
			clearEntityRecordEdits( 'postType', postType, id )
		);

	const save = async () => {
		setIsSaving( true );
		const results = await Promise.allSettled(
			shownIds.map( async ( id ) => {
				if ( isBulk ) {
					await editEntityRecord(
						'postType',
						postType,
						id,
						bulkEdits
					);
				}
				await saveEditedEntityRecord( 'postType', postType, id, {
					throwOnError: true,
				} );
			} )
		);
		setIsSaving( false );
		const failures = results.filter(
			( result ) => result.status === 'rejected'
		);
		if ( failures.length < results.length ) {
			onSave();
		}
		if ( failures.length > 0 ) {
			createErrorNotice( getSaveErrorMessage( failures[ 0 ].reason ), {
				id: 'post-form-save',
				type: 'snackbar',
			} );
			if ( isBulk ) {
				// Only the drawer keeps the changes, for another try.
				clearPostEdits();
			}
			return;
		}
		createSuccessNotice(
			( ! isBulk && labels?.item_updated ) || __( 'Saved.' ),
			{ id: 'post-form-save', type: 'snackbar' }
		);
		setBulkEdits( {} );
		onClose();
	};

	const editorProps = { postType, form, save, hasEdits, isSaving };
	return (
		<ListDrawer
			isOpen={ postIds.length > 0 }
			isClosing={ isClosing }
			setIsClosing={ setIsClosing }
			hasEdits={ hasEdits }
			isSaving={ isSaving }
			onDiscard={ () => {
				clearPostEdits();
				setBulkEdits( {} );
			} }
			onClose={ onClose }
			onClosed={ () => setShownIds( [] ) }
		>
			{ isBulk && (
				<BulkEditor
					{ ...editorProps }
					postIds={ shownIds }
					title={ sprintf(
						/* translators: 1: Number of selected items. 2: Name of the post type, such as "Posts". */
						__( '%1$d %2$s' ),
						shownIds.length,
						labels?.name ?? ''
					) }
					edits={ bulkEdits }
					onChange={ ( edits ) =>
						setBulkEdits( ( current ) => ( {
							...current,
							...edits,
						} ) )
					}
				/>
			) }
			{ shownIds.length === 1 && (
				<PostEditor
					key={ shownIds[ 0 ] }
					{ ...editorProps }
					postId={ shownIds[ 0 ] }
				/>
			) }
		</ListDrawer>
	);
}
