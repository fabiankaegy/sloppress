import type { Field } from '@wordpress/dataviews';
import { decodeEntities } from '@wordpress/html-entities';

type Post = Record< string, any >;

/**
 * Prepares the value of a control for the server. An empty text is not a valid
 * email address or date, for example, so there is no value then.
 *
 * @param field The field.
 * @param value The value of its control.
 */
function toMetaValue( field: Field< any >, value: any ): any {
	const { fields } = ( field.Edit ?? {} ) as { fields?: Field< any >[] };
	if ( fields && Array.isArray( value ) ) {
		return value.map( ( item ) => toMetaObject( fields, item ) );
	}
	if ( fields && value ) {
		return toMetaObject( fields, value );
	}
	const isText = field.type === undefined || field.type === 'text';
	return value === '' &&
		( ! isText || field.isValid?.pattern || field.isValid?.minLength )
		? undefined
		: value;
}

function toMetaObject( fields: Field< any >[], item: Record< string, any > ) {
	const values = Object.entries( item ).map( ( [ id, value ] ) => {
		const field = fields.find( ( candidate ) => candidate.id === id );
		return [ id, field ? toMetaValue( field, value ) : value ];
	} );
	return Object.fromEntries(
		values.filter( ( [ , value ] ) => ( value ?? undefined ) !== undefined )
	);
}

/**
 * Adapts a field of meta to what the server accepts.
 *
 * @param field The field. Its ID starts with `meta.`.
 */
export function prepareMetaField( field: Field< any > ): Field< any > {
	const name = field.id.slice( 'meta.'.length );
	return {
		...field,
		getValue: ( { item }: { item: Post } ) =>
			item.meta?.[ name ] ?? undefined,
		// `null` deletes the value.
		setValue: ( { value }: { value: any } ) => ( {
			meta: { [ name ]: toMetaValue( field, value ) ?? null },
		} ),
	};
}

/**
 * Adapts the fields of a post type to one post and the current user.
 *
 * @param fields                   The registered fields.
 * @param options
 * @param options.editableMeta     The meta that the user can edit.
 * @param options.titlePlaceholder The placeholder of an empty title.
 * @param options.isExcerptInPanel Whether the excerpt opens from a row, which says when it is empty.
 * @param options.hasTemplates     Whether there are templates to choose from.
 * @param options.isReadOnly       Whether no field can be edited.
 */
export function prepareFields(
	fields: Field< any >[],
	{
		editableMeta,
		titlePlaceholder,
		isExcerptInPanel,
		hasTemplates,
		isReadOnly,
	}: {
		editableMeta: string[];
		titlePlaceholder?: string;
		isExcerptInPanel?: boolean;
		hasTemplates: boolean;
		isReadOnly?: boolean;
	}
): Field< Post >[] {
	const availableFields = hasTemplates
		? fields
		: fields.filter( ( { id } ) => id !== 'template' );
	return availableFields.map( ( availableField ) => {
		const field = isReadOnly
			? { ...availableField, readOnly: true }
			: availableField;
		if ( field.id === 'title' ) {
			return {
				...field,
				placeholder: titlePlaceholder,
				// The registered field returns "(no title)" for an empty one.
				getValue: ( { item }: { item: Post } ) =>
					decodeEntities( item.title ?? '' ),
			};
		}
		if ( field.id === 'content' ) {
			// Its control also shows the content when nobody can change it.
			return availableField;
		}
		if ( field.id === 'excerpt' ) {
			return {
				...field,
				placeholder: isExcerptInPanel ? field.placeholder : undefined,
				// Without the link to the documentation of excerpts.
				description:
					typeof field.description === 'string'
						? field.description
						: undefined,
			};
		}
		if ( ! field.id.startsWith( 'meta.' ) ) {
			return field;
		}

		const metaField = prepareMetaField( field );
		const name = field.id.slice( 'meta.'.length );
		return {
			...metaField,
			readOnly: field.readOnly || ! editableMeta.includes( name ),
			// Meta that only some users can see is not there for the others.
			isVisible: ( item: Post ) =>
				name in ( item.meta ?? {} ) &&
				( field.isVisible?.( item ) ?? true ),
		};
	} );
}

type RestError = {
	message?: string;
	data?: {
		/** The field with the problem. */
		param?: string;
		/** The custom field with the problem. */
		key?: string;
		/** The messages by field, if the request was refused as a whole. */
		params?: Record< string, string >;
	};
	additional_errors?: RestError[];
};

/**
 * Returns the messages of a failed request by field.
 *
 * @param error The response of the server.
 */
export function getFieldErrors(
	error?: RestError
): Record< string, string > | undefined {
	const errors: Record< string, string > = {};
	const add = ( { message, data, additional_errors: others }: RestError ) => {
		const params = data?.params ?? {
			[ data?.key ? `meta.${ data.key }` : ( data?.param ?? '' ) ]:
				message ?? '',
		};
		Object.entries( params ).forEach( ( [ param, text ] ) => {
			// A problem inside of a list shows at the field with the list.
			const id = param.match( /^(meta\.)?[^.[]+/ )?.[ 0 ];
			if ( id && text ) {
				errors[ id ] ??= text;
			}
		} );
		others?.forEach( add );
	};
	if ( error ) {
		add( error );
	}
	return Object.keys( errors ).length > 0 ? errors : undefined;
}
