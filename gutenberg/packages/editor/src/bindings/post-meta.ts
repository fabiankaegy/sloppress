import { store as coreDataStore } from '@wordpress/core-data';
import type { BlockBindingsSource } from '@wordpress/blocks';
import { RichTextData } from '@wordpress/rich-text';
import { store as editorStore } from '../store';
import { unlock } from '../lock-unlock';
import type {
	BindingDispatch,
	BindingEntry,
	BindingSelect,
	PostMetaContext,
	PostMetaField,
	PostWithEditableMeta,
	RegisteredPostMetaItem,
} from './types';

/**
 * Gets a list of post meta fields with their values and labels
 * to be consumed in the needed callbacks.
 * If the value is not available based on context, like in templates,
 * it falls back to the default value, label, or key.
 *
 * @param select  The select function from the data store.
 * @param context The context provided.
 * @return List of post meta fields with their value and label.
 *
 * @example
 * ```js
 * {
 *     field_1_key: {
 *         label: 'Field 1 Label',
 *         value: 'Field 1 Value',
 *     },
 *     field_2_key: {
 *         label: 'Field 2 Label',
 *         value: 'Field 2 Value',
 *     },
 *     ...
 * }
 * ```
 */
function getPostMetaFields( select: BindingSelect, context?: PostMetaContext ) {
	const { getRegisteredPostMeta } = unlock( select( coreDataStore ) );

	const registeredFields = getRegisteredPostMeta(
		context?.postType
	) as Record< string, RegisteredPostMetaItem >;
	const metaFields: PostMetaField[] = [];
	Object.entries( registeredFields ).forEach( ( [ key, props ] ) => {
		// Don't include footnotes or private fields.
		if ( key === 'footnotes' || key.charAt( 0 ) === '_' ) {
			return;
		}

		metaFields.push( {
			label: props.title || key,
			args: { key },
			default: props.default,
			type: props.type,
		} );
	} );

	return metaFields;
}

function getValue( {
	select,
	context,
	args,
}: {
	select: BindingSelect;
	context?: PostMetaContext;
	args: { key: string };
} ) {
	const metaFields = getPostMetaFields( select, context );
	const metaField = metaFields.find(
		( field ) => field.args.key === args.key
	);

	// If the meta field was not found, it's either protected, inaccessible, or simply doesn't exist.
	if ( ! metaField ) {
		return args.key;
	}

	// Without a postId, we cannot look up a meta value.
	if ( ! context?.postId ) {
		// Return the default value for the meta field if available.
		return metaField.default || metaField.label || args.key;
	}

	const { getEditedEntityRecord } = select( coreDataStore );
	const entityMetaValues = (
		getEditedEntityRecord(
			'postType',
			context?.postType!,
			context?.postId
		) as { meta?: Record< string, unknown > }
	 ).meta;

	const value = entityMetaValues?.[ args.key ];
	// The post has the field, but no value for it.
	if ( value === null ) {
		return undefined;
	}
	return value ?? metaField?.label ?? args.key;
}

/**
 * Returns the text of a block as a field stores it.
 *
 * Rich text writes `&` as `&amp;`, which a form would show as it is. In HTML,
 * both mean the same, unless the text looks like an entity.
 *
 * @param value The value of the block attribute.
 */
function toFieldValue( value: unknown ) {
	return typeof value === 'string' || value instanceof RichTextData
		? value.toString().replace( /&amp;(?!#?\w+;)/g, '&' )
		: value;
}

const postMeta = {
	name: 'core/post-meta',
	getValues( {
		select,
		context,
		bindings,
	}: {
		select: BindingSelect;
		context?: PostMetaContext;
		bindings: Record< string, BindingEntry< { key: string } > >;
	} ) {
		const newValues: Record< string, unknown > = {};
		for ( const [ attributeName, binding ] of Object.entries( bindings ) ) {
			newValues[ attributeName ] = getValue( {
				select,
				context,
				args: binding.args,
			} );
		}
		return newValues;
	},
	setValues( {
		dispatch,
		context,
		bindings,
	}: {
		dispatch: BindingDispatch;
		context?: PostMetaContext;
		bindings: Record< string, BindingEntry< { key: string } > >;
	} ) {
		const newMeta: Record< string, unknown > = {};
		Object.values( bindings ).forEach( ( { args, newValue } ) => {
			newMeta[ args.key ] = toFieldValue( newValue );
		} );

		dispatch( coreDataStore ).editEntityRecord(
			'postType',
			context?.postType!,
			context?.postId!,
			{
				meta: newMeta,
			}
		);
	},
	canUserEditValue( {
		select,
		context,
		args,
	}: {
		select: BindingSelect;
		context?: PostMetaContext;
		args: { key: string };
	} ) {
		// Lock editing in query loop.
		if ( context?.query || context?.queryId ) {
			return false;
		}

		// Lock editing when `postType` is not defined.
		if ( ! context?.postType ) {
			return false;
		}

		const metaFields = getPostMetaFields( select, context );
		const hasMatchingMetaField = metaFields.some(
			( field ) => field.args.key === args.key
		);
		if ( ! hasMatchingMetaField ) {
			return false;
		}

		// Check that custom fields metabox is not enabled.
		const areCustomFieldsEnabled =
			select( editorStore ).getEditorSettings().enableCustomFields;
		if ( areCustomFieldsEnabled ) {
			return false;
		}

		// Check that the user has the capability to edit post meta.
		const canUserEdit = select( coreDataStore ).canUser( 'update', {
			kind: 'postType',
			name: context?.postType,
			id: context?.postId,
		} );
		if ( ! canUserEdit ) {
			return false;
		}

		// A field can require more than the permission to edit the post.
		const record = select( coreDataStore ).getEntityRecord(
			'postType',
			context.postType,
			context.postId!
		) as PostWithEditableMeta | undefined;
		const editableKeys =
			record?._links?.[ 'wp:action-edit-meta' ]?.[ 0 ]?.keys;
		if ( editableKeys && ! editableKeys.includes( args.key ) ) {
			return false;
		}

		return true;
	},
	getFieldsList( { select, context } ) {
		const metaFields = getPostMetaFields(
			select as BindingSelect,
			context as PostMetaContext
		);
		// Remove 'default' property from meta fields.
		return metaFields.map(
			( { default: defaultProp, ...otherProps } ) => ( {
				...otherProps,
			} )
		);
	},
} satisfies BlockBindingsSource;

export default postMeta;
