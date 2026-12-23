import { store as coreStore } from '@wordpress/core-data';
import { useDispatch, useSelect } from '@wordpress/data';
import { useRecordForm, type Form } from '@wordpress/dataviews';
import { useMemo } from '@wordpress/element';
import usePostFields from '../post-fields';
import { getFieldErrors, prepareFields } from './utils';

type Post = Record< string, any >;

interface PostRecordFormOptions {
	postType: string;
	postId: number;
	/** Which fields to show, and how. */
	form: Form;
	/** The placeholder of an empty title. */
	titlePlaceholder?: string;
	/** The names of the page templates by file, in a classic theme. */
	templates?: Record< string, string > | null;
	/** Whether no field can be edited. */
	isReadOnly?: boolean;
}

/**
 * Returns the form of a post for `RecordForm`, and the edited post. The post has
 * to be loaded.
 *
 * @param options
 * @param options.postType
 * @param options.postId
 * @param options.form
 * @param options.titlePlaceholder
 * @param options.templates
 * @param options.isReadOnly
 */
export default function usePostRecordForm( {
	postType,
	postId,
	form,
	titlePlaceholder,
	templates,
	isReadOnly,
}: PostRecordFormOptions ) {
	const { record, edited, saveError } = useSelect(
		( select ) => {
			const {
				getEntityRecord,
				getEditedEntityRecord,
				getLastEntitySaveError,
			} = select( coreStore );
			const args = [ 'postType', postType, postId ] as const;
			return {
				record: getEntityRecord( ...args ) as Post | undefined,
				edited: getEditedEntityRecord( ...args ) as Post | false,
				saveError: getLastEntitySaveError( ...args ),
			};
		},
		[ postType, postId ]
	);

	const post = useMemo( (): Post => {
		const data: Post = { ...edited, available_templates: templates ?? {} };
		if ( record?.status !== 'auto-draft' ) {
			return data;
		}
		// The server names a new post "Auto Draft" until it is saved.
		return {
			...data,
			title: data.title === record.title?.raw ? '' : data.title,
			status: data.status === 'auto-draft' ? 'draft' : data.status,
		};
	}, [ edited, record, templates ] );

	const registeredFields = usePostFields( { postType } );
	const editableMeta = record?._links?.[ 'wp:action-edit-meta' ]?.[ 0 ]?.keys;
	const isExcerptInPanel = form.fields?.some(
		( field ) =>
			typeof field !== 'string' &&
			field.id === 'excerpt' &&
			field.layout?.type === 'panel'
	);
	const fields = useMemo(
		() =>
			prepareFields( registeredFields, {
				editableMeta: editableMeta ?? [],
				titlePlaceholder,
				isExcerptInPanel,
				hasTemplates:
					! templates || Object.keys( templates ).length > 0,
				isReadOnly,
			} ),
		[
			registeredFields,
			editableMeta,
			titlePlaceholder,
			isExcerptInPanel,
			templates,
			isReadOnly,
		]
	);
	const errors = useMemo( () => getFieldErrors( saveError ), [ saveError ] );

	const { editEntityRecord } = useDispatch( coreStore );
	const recordForm = useRecordForm< Post >( {
		data: post,
		fields,
		form,
		errors,
		onChange: ( edits ) =>
			editEntityRecord( 'postType', postType, postId, edits ),
	} );

	return {
		...recordForm,
		post,
		isReady: !! edited && fields.length > 0,
	};
}
