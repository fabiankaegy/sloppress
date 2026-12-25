import {
	createInterpolateElement,
	useEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Link } from '@wordpress/ui';

/**
 * Returns what a form sends.
 *
 * @param form The form.
 */
const getValues = ( form: HTMLFormElement ) =>
	new URLSearchParams(
		Array.from( new FormData( form ) ).filter(
			( entry ): entry is [ string, string ] =>
				typeof entry[ 1 ] === 'string'
		)
	).toString();

/**
 * Puts values into a form.
 *
 * @param form   The form.
 * @param values What `getValues()` returned.
 */
function setValues( form: HTMLFormElement, values: string ) {
	const params = new URLSearchParams( values );
	const lists = new Map< string, string[] >();
	for ( const element of form.elements ) {
		if (
			! (
				element instanceof HTMLInputElement ||
				element instanceof HTMLTextAreaElement ||
				element instanceof HTMLSelectElement
			) ||
			! element.name
		) {
			continue;
		}
		const list = lists.get( element.name ) ?? params.getAll( element.name );
		lists.set( element.name, list );
		if ( element instanceof HTMLSelectElement ) {
			for ( const option of element.options ) {
				option.selected = list.includes( option.value );
			}
		} else if ( [ 'checkbox', 'radio' ].includes( element.type ) ) {
			( element as HTMLInputElement ).checked = list.includes(
				element.value
			);
		} else if ( element.type !== 'file' ) {
			element.value = list.shift() ?? '';
		}
	}
}

/**
 * The fields that plugins add to an item of a classic menu, with the HTML that they print.
 *
 * @param props
 * @param props.id         The ID of the item in the database.
 * @param props.values     What someone changed.
 * @param props.load       Gets the HTML from the server.
 * @param props.classicUrl The classic screen, where the scripts of plugins run.
 * @param props.onChange   Called with the values, as a form sends them.
 */
export function PluginFields( {
	id,
	values,
	load,
	classicUrl,
	onChange,
}: {
	id: number;
	values?: string;
	load: ( id: number ) => Promise< string >;
	classicUrl?: string;
	onChange: ( values: string ) => void;
} ) {
	const ref = useRef< HTMLFormElement >( null );
	const [ html, setHtml ] = useState( '' );
	useEffect( () => {
		let isWanted = true;
		load( id )
			.then( ( result ) => isWanted && setHtml( result ) )
			// eslint-disable-next-line no-console -- The other settings still work.
			.catch( console.error );
		return () => void ( isWanted = false );
	}, [ id, load ] );

	// React does not know the controls, so they get the values here, also after undo.
	useEffect( () => {
		const form = ref.current;
		if ( ! form ) {
			return;
		}
		if ( values === undefined ) {
			form.reset();
		} else if ( getValues( form ) !== values ) {
			setValues( form, values );
		}
	}, [ html, values ] );

	const [ markup, setMarkup ] = useState( { __html: '' } );
	if ( markup.__html !== html ) {
		setMarkup( { __html: html } );
	}
	useEffect( () => {
		const form = ref.current;
		if ( ! form ) {
			return;
		}
		const listener = () => onChange( getValues( form ) );
		const onSubmit = ( event: Event ) => event.preventDefault();
		// Scripts of plugins only send the native events.
		form.addEventListener( 'input', listener );
		form.addEventListener( 'change', listener );
		form.addEventListener( 'submit', onSubmit );
		return () => {
			form.removeEventListener( 'input', listener );
			form.removeEventListener( 'change', listener );
			form.removeEventListener( 'submit', onSubmit );
		};
	}, [ markup, onChange ] );

	return (
		markup.__html && (
			<>
				<form
					ref={ ref }
					className="admin-app__menu-plugins menu-item-settings"
					dangerouslySetInnerHTML={ markup }
				/>
				{ classicUrl && (
					<p>
						{ createInterpolateElement(
							__(
								'Plugins add these settings. If one does not work here, use the <a>classic screen</a>.'
							),
							{ a: <Link href={ classicUrl } /> }
						) }
					</p>
				) }
			</>
		)
	);
}
