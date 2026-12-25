import { store as coreDataStore } from '@wordpress/core-data';
import { getBlockType } from '@wordpress/blocks';
import type { BlockBindingsSource } from '@wordpress/blocks';
import { store as blockEditorStore } from '@wordpress/block-editor';
import { store as editorStore } from '../store';
import { unlock } from '../lock-unlock';
import {
	findMetaPart,
	getListedParts,
	getMetaParts,
	isReference,
	selectPart,
	setPart,
} from './meta-parts';
import type { ListedField, MetaArgs } from './meta-parts';
import { toAttributeValue, toFieldValue } from './values';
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
	args: MetaArgs;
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
		if ( args.property ) {
			return findMetaPart( args, context?.postType )?.label ?? args.key;
		}
		// Return the default value for the meta field if available.
		return (
			( typeof metaField.default !== 'object' && metaField.default ) ||
			metaField.label ||
			args.key
		);
	}

	const { getEditedEntityRecord } = select( coreDataStore );
	const entityMetaValues = (
		getEditedEntityRecord(
			'postType',
			context?.postType!,
			context?.postId
		) as { meta?: Record< string, unknown > }
	 ).meta;

	if ( args.property ) {
		const part = findMetaPart( args, context.postType );
		// Nothing to show is empty, as on the site.
		return (
			( part &&
				selectPart(
					select,
					entityMetaValues?.[ args.key ],
					args.property,
					part
				) ) ??
			undefined
		);
	}

	const value = entityMetaValues?.[ args.key ];
	// The post has the field, but no value for it.
	if ( value === null ) {
		return undefined;
	}
	return value ?? metaField?.label ?? args.key;
}

const postMeta = {
	name: 'core/post-meta',
	getValues( {
		select,
		context,
		clientId,
		bindings,
	}: {
		select: BindingSelect;
		context?: PostMetaContext;
		clientId?: string;
		bindings: Record< string, BindingEntry< MetaArgs > >;
	} ) {
		const attributes =
			clientId &&
			getBlockType( select( blockEditorStore ).getBlockName( clientId )! )
				?.attributes;
		const newValues: Record< string, unknown > = {};
		for ( const [ attributeName, { args } ] of Object.entries(
			bindings
		) ) {
			newValues[ attributeName ] = toAttributeValue(
				getValue( { select, context, args } ),
				attributes ? attributes[ attributeName ]?.type : 'string',
				!! args.property
			);
		}
		return newValues;
	},
	setValues( {
		select,
		dispatch,
		context,
		bindings,
	}: {
		select: BindingSelect;
		dispatch: BindingDispatch;
		context?: PostMetaContext;
		bindings: Record< string, BindingEntry< MetaArgs > >;
	} ) {
		const { getEditedEntityRecord } = select( coreDataStore );
		const newMeta: Record< string, unknown > = {};
		Object.values( bindings ).forEach( ( { args, newValue } ) => {
			const part =
				args.property && findMetaPart( args, context?.postType );
			// The address of an image, for example, comes with its ID.
			if ( part && isReference( part ) ) {
				return;
			}
			if ( ! args.property ) {
				newMeta[ args.key ] = toFieldValue( newValue );
				return;
			}
			const { meta } = getEditedEntityRecord(
				'postType',
				context?.postType!,
				context?.postId!
			) as { meta?: Record< string, unknown > };
			newMeta[ args.key ] = setPart(
				{ ...meta, ...newMeta }[ args.key ],
				args.property,
				toFieldValue( newValue )
			);
		} );
		if ( ! Object.keys( newMeta ).length ) {
			return;
		}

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
		args: MetaArgs;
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

		// The name of another post, for example, is not a value of this one.
		const part = findMetaPart( args, context.postType );
		if ( args.property && ( ! part || isReference( part ) ) ) {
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
		const allParts = getMetaParts(
			( context as PostMetaContext | undefined )?.postType
		);
		// Remove 'default' property from meta fields.
		return getPostMetaFields(
			select as BindingSelect,
			context as PostMetaContext
		).flatMap( ( { default: defaultProp, ...field } ): ListedField[] => {
			const parts = allParts.filter(
				( { args } ) => args.key === field.args.key
			);
			const values = parts.filter( ( { type } ) => type !== 'list' );
			if ( values.some( ( { args } ) => args.property ) ) {
				return getListedParts( parts );
			}
			const lists = parts.filter( ( { type } ) => type === 'list' );
			// A text can show a list of texts.
			const isText = values.length && field.type === 'array';
			return [
				...( values.length || ! lists.length
					? [ { ...field, type: isText ? 'string' : field.type } ]
					: [] ),
				...getListedParts( lists ),
			];
		} );
	},
} satisfies BlockBindingsSource;

export default postMeta;
