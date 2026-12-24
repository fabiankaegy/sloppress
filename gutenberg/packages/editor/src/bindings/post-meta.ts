import { store as coreDataStore } from '@wordpress/core-data';
import { getBlockType } from '@wordpress/blocks';
import type {
	BlockBindingsSource,
	BlockBindingsSourceField,
} from '@wordpress/blocks';
import { store as blockEditorStore } from '@wordpress/block-editor';
import { RichTextData } from '@wordpress/rich-text';
import { getPlainText } from '../components/bits/html';
import { toList } from '../components/bits/select-value';
import { store as editorStore } from '../store';
import { unlock } from '../lock-unlock';
import {
	findMetaPart,
	getMetaParts,
	selectMetaPart,
	setMetaPart,
} from './meta-parts';
import type { MetaArgs } from './meta-parts';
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
				selectMetaPart( select, entityMetaValues, args, part ) ) ??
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

/** A field in the menu that connects a block. */
type ListedField = {
	label: string;
	args: Record< string, unknown >;
	type?: string;
	alongside?: Record< string, MetaArgs >;
};

/**
 * Returns the parts of an image that a block gets together with its address.
 *
 * @param args          The arguments of the address.
 * @param args.key
 * @param args.property
 * @param parts         All parts.
 */
function getImageParts(
	{ key, property }: MetaArgs,
	parts: BlockBindingsSourceField[]
) {
	const path = property!.split( '.' ).slice( 0, -1 );
	const find = ( name?: string ) => {
		const other = [ ...path, name ].filter( Boolean ).join( '.' );
		return parts.find(
			( { args } ) =>
				args.key === key && ( args.property ?? '' ) === other
		)?.args;
	};
	return Object.fromEntries(
		[
			[ 'id', find() ],
			[ 'alt', find( 'alt' ) ],
		].filter( ( [ , args ] ) => args )
	) as Record< string, MetaArgs >;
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
			const type = attributes
				? attributes[ attributeName ]?.type
				: 'string';
			let value = getValue( { select, context, args } );
			// A list in a text reads like a sentence. Other lists and objects are not texts.
			if (
				value &&
				( type === 'string' || type === 'rich-text' ) &&
				typeof value === 'object'
			) {
				value =
					Array.isArray( value ) &&
					value.every( ( item ) => typeof item !== 'object' )
						? toList( value.map( String ) )
						: undefined;
			}
			// The parts are HTML, but an attribute such as `alt` is plain text.
			newValues[ attributeName ] =
				args.property && type === 'string' && typeof value === 'string'
					? getPlainText( value )
					: value;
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
			if ( part && ( part.entity || part.elements ) ) {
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
			newMeta[ args.key ] = setMetaPart(
				{ ...meta, ...newMeta },
				args,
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
		if ( args.property && ( ! part || part.entity || part.elements ) ) {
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
			if ( ! parts.some( ( { args } ) => args.property ) ) {
				// A text can show a list of texts.
				const isList = parts.length && field.type === 'array';
				return [ { ...field, type: isList ? 'string' : field.type } ];
			}
			return parts
				.filter( ( { type } ) => type !== 'raw' )
				.map( ( { label, args, type } ) => ( {
					label,
					args,
					type: type === 'id' ? 'number' : 'string',
					...( args.property?.match( /(^|\.)url$/ ) && {
						alongside: getImageParts( args as MetaArgs, parts ),
					} ),
				} ) );
		} );
	},
} satisfies BlockBindingsSource;

export default postMeta;
