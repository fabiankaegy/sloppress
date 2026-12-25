import { useContext, useEffect, useRef, useState } from '@wordpress/element';
import { useEvent } from '@wordpress/compose';
import type { Form } from '@wordpress/dataviews';
import { ServerHtml } from '../admin-screen/server-html';
import { ContentContext } from './content-control';
import type { Values } from './types';

type FormFields = NonNullable< Form[ 'fields' ] >;

/** The field in the layout of the form that `ClassicValues` has. */
export const CLASSIC_VALUES_FIELD = 'classic-values';

const SLUG_TEXTS = [ 'editable-post-name', 'editable-post-name-full' ];

const escapeValue = ( value: string ) =>
	value
		.replaceAll( '&', '&amp;' )
		.replaceAll( '"', '&quot;' )
		.replaceAll( '<', '&lt;' );

const getHtml = ( values: Record< string, string | undefined > ) =>
	Object.entries( {
		title: 'post_title',
		excerpt: 'excerpt',
		slug: 'post_name',
	} )
		.filter( ( [ field ] ) => values[ field ] !== undefined )
		.map(
			( [ field, name ] ) =>
				`<input type="hidden" id="${
					field === 'slug' ? name : field
				}" name="${ name }" value="${ escapeValue( values[ field ]! ) }">`
		)
		.join( '' ) +
	SLUG_TEXTS.map(
		( id ) =>
			`<span id="${ id }" hidden>${ escapeValue( values.slug! ) }</span>`
	).join( '' );

/**
 * What the form has, in the inputs of the classic screen: for its scripts, which make autosaves
 * from it, and for those of plugins.
 *
 * On the classic screen, plugins put buttons next to the title, which write into it. So React does
 * not know what is in this element, and people see what a plugin adds to it. What a plugin writes
 * into the title is in the form after the click, or at the latest when someone saves. The slug is
 * saved with the boxes.
 *
 * @param props
 * @param props.data     The post.
 * @param props.onChange Changes the post. A post without a title does not need it.
 */
export function ClassicValues( {
	data: { title, excerpt, slug = '' },
	onChange,
}: {
	data: Values;
	onChange?: ( changes: Values ) => void;
} ) {
	const { boxes, isReadOnly } = useContext( ContentContext );
	const ref = useRef< HTMLDivElement >( null );
	const values = {
		title,
		excerpt: boxes?.pluginFields.includes( 'excerpt' )
			? undefined
			: excerpt,
		slug,
	};
	const [ html ] = useState( () => getHtml( values ) );

	const write = ( id: string, value?: string ) => {
		const input = ref.current!.querySelector< HTMLInputElement >(
			`#${ id }`
		);
		if ( input && value !== undefined && input.value !== value ) {
			input.value = value;
			input.dispatchEvent(
				new window.Event( 'input', { bubbles: true } )
			);
		}
	};
	useEffect( () => write( 'title', values.title ), [ values.title ] );
	useEffect( () => write( 'excerpt', values.excerpt ), [ values.excerpt ] );
	useEffect( () => {
		write( 'post_name', slug );
		for ( const id of SLUG_TEXTS ) {
			const text = ref.current!.querySelector( `#${ id }` );
			if ( text ) {
				text.textContent = slug;
			}
		}
	}, [ slug ] );

	const readTitle = useEvent( () => {
		const newTitle = getClassicTitle( ref.current );
		if ( newTitle !== undefined && newTitle !== title ) {
			onChange?.( { title: newTitle } );
		}
	} );
	useEffect( () => {
		const element = ref.current!;
		element.addEventListener( 'click', readTitle );
		return () => element.removeEventListener( 'click', readTitle );
	}, [ readTitle ] );

	return (
		<div
			ref={ ref }
			className="admin-post-form__classic-values"
			inert={ isReadOnly }
		>
			<ServerHtml name="values" html={ html } />
		</div>
	);
}

/**
 * Returns the title that is in the input of the classic screen.
 *
 * @param element The element with the input.
 */
export const getClassicTitle = ( element?: Element | null ) =>
	element?.querySelector< HTMLInputElement >( '#title' )?.value;

/**
 * Adds the values of the classic screen to the layout of a form, right after the title.
 *
 * @param fields The entries of the form.
 */
export const addClassicValues = ( fields: FormFields ): FormFields =>
	fields.flatMap( ( field ) => {
		if ( ( typeof field === 'string' ? field : field.id ) === 'title' ) {
			return [ field, CLASSIC_VALUES_FIELD ];
		}
		return typeof field === 'string' || ! field.children
			? field
			: { ...field, children: addClassicValues( field.children ) };
	} );
