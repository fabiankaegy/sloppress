import { store as coreStore } from '@wordpress/core-data';
import { useDispatch, useSelect } from '@wordpress/data';
import { useFormValidity, type Form } from '@wordpress/dataviews';
import { useMemo } from '@wordpress/element';
import { useFields } from '../../dataviews/fields-loader';
import { store as editorStore } from '../../store';
import type { FieldsViewSetting } from '../../store/utils/fields-view';
import { prepareFields, withoutRequired } from './utils';

type Post = Record< string, any >;

/**
 * Returns the props of the form for the current post, and whether it can be saved.
 *
 * @param setting The setting of the view.
 */
export default function useFieldsForm( setting: FieldsViewSetting ) {
	const { postType } = setting;
	const form = setting.form as Form;
	const { postId, post, editableMeta, titlePlaceholder } = useSelect(
		( select ) => {
			const { getCurrentPostId, getEditorSettings } =
				select( editorStore );
			const { getEntityRecord, getEditedEntityRecord } =
				select( coreStore );
			const args = [ 'postType', postType, getCurrentPostId()! ] as const;
			const record = getEntityRecord( ...args ) as Post | undefined;
			return {
				postId: args[ 2 ],
				post: getEditedEntityRecord( ...args ) as Post | false,
				editableMeta:
					record?._links?.[ 'wp:action-edit-meta' ]?.[ 0 ]?.keys,
				titlePlaceholder: getEditorSettings()
					.titlePlaceholder as string,
			};
		},
		[ postType ]
	);

	const { fields: registeredFields, isLoading } = useFields< Post >( {
		kind: 'postType',
		name: postType,
	} );
	const fields = useMemo(
		() =>
			prepareFields(
				registeredFields,
				editableMeta ?? [],
				titlePlaceholder
			),
		[ registeredFields, editableMeta, titlePlaceholder ]
	);
	const draftFields = useMemo( () => withoutRequired( fields ), [ fields ] );
	const data = post || {};
	const { validity, isValid } = useFormValidity( data, fields, form );
	const { isValid: isValidDraft } = useFormValidity(
		data,
		draftFields,
		form
	);

	const { editEntityRecord } = useDispatch( coreStore );

	return {
		isReady: ! isLoading && !! post,
		isValid,
		isValidDraft,
		formProps: {
			data,
			fields,
			form,
			validity,
			onChange: ( edits: Post ) =>
				editEntityRecord( 'postType', postType, postId, edits ),
		},
	};
}
