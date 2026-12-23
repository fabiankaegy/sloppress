import type { Field, Form } from '@wordpress/dataviews';
import { decodeEntities } from '@wordpress/html-entities';

type Post = Record< string, any >;
type FormField = NonNullable< Form[ 'fields' ] >[ number ];

/**
 * Splits a form into the cards, which hold what the post consists of, and the
 * settings next to them.
 *
 * @param form The form of a post type.
 */
export function splitForm( form: Form ): { content: Form; settings: Form } {
	const isCard = ( field: FormField ) =>
		typeof field !== 'string' && field.layout?.type === 'card';
	const fields = form.fields ?? [];
	return {
		content: { ...form, fields: fields.filter( isCard ) },
		settings: {
			...form,
			fields: fields.filter( ( field ) => ! isCard( field ) ),
		},
	};
}

/**
 * Adapts the fields of a post type to one post and the current user.
 *
 * @param fields           The registered fields.
 * @param editableMeta     The meta that the user can edit.
 * @param titlePlaceholder The placeholder of an empty title.
 */
export function prepareFields(
	fields: Field< Post >[],
	editableMeta: string[],
	titlePlaceholder: string
): Field< Post >[] {
	return fields.map( ( field ) => {
		if ( field.id === 'title' ) {
			return {
				...field,
				placeholder: titlePlaceholder,
				// The registered field returns "(no title)" for an empty one.
				getValue: ( { item }: { item: Post } ) =>
					decodeEntities( item.title ?? '' ),
			};
		}
		if ( field.id === 'excerpt' ) {
			return { ...field, placeholder: undefined };
		}
		if ( ! field.id.startsWith( 'meta.' ) ) {
			return field;
		}

		const name = field.id.slice( 'meta.'.length );
		// An empty text is not a valid email address or date, for example.
		const needsNull =
			field.type !== 'text' ||
			!! field.isValid?.pattern ||
			!! field.isValid?.minLength;
		return {
			...field,
			readOnly: field.readOnly || ! editableMeta.includes( name ),
			getValue: ( { item }: { item: Post } ) =>
				item.meta?.[ name ] ?? undefined,
			// `null` deletes the value.
			setValue: ( { value }: { value: any } ) => ( {
				meta: {
					[ name ]:
						value === '' && needsNull ? null : ( value ?? null ),
				},
			} ),
		};
	} );
}

/**
 * Returns the fields without the rule that they need a value, because a draft
 * can be incomplete.
 *
 * @param fields The fields.
 */
export function withoutRequired( fields: Field< Post >[] ): Field< Post >[] {
	return fields.map( ( field ) =>
		field.isValid?.required
			? { ...field, isValid: { ...field.isValid, required: false } }
			: field
	);
}
