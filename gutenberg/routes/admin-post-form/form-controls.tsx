import {
	KnownValue,
	PendingControl,
	isKnownValue,
	isPendingControl,
	type ControlConfig,
	type EditProps,
	type RenderProps,
} from '@wordpress/core-fields/pending-controls';
import type { Field } from '@wordpress/dataviews';
import {
	Component,
	createContext,
	createElement,
	useContext,
	useEffect,
	useLayoutEffect,
	useMemo,
	useRef,
	useState,
	useSyncExternalStore,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { callFunction, waitForScripts } from '@wordpress/routes-admin-app';
import type { ComponentType, ReactNode, SyntheticEvent } from 'react';
import { resolveFieldsConfig } from '../../packages/editor/src/dataviews/fields-loader/resolve-fields-config';

/*
 * Controls such as the media library need the editor's scripts. A screen of the app does
 * not have them: PHP says what the value is, and the first use loads the rest.
 */

/** A script module of a plugin, with the IDs of the fields that it has JavaScript for. */
export type FieldModule = { id: string; fields: string[] };

/** What the controls show for values, by the ID of the field and of the item. */
export type KnownItems = Record< string, ControlConfig[ 'items' ] >;

/** What the server has added since the form has loaded, such as a category of a plugin. */
export const KnownItemsContext = createContext< KnownItems | undefined >(
	undefined
);

type FormField = Omit< Partial< Field< any > >, 'Edit' > & { Edit?: unknown };

/** The script module with the real controls. */
interface Controls {
	default: ( field: { Edit: ControlConfig } ) => Partial< Field< any > >;
	prepareControl: (
		config: ControlConfig,
		value: unknown
	) => Promise< void >;
}

const MODULE_ID = '@wordpress/core-fields/controls';

const FOCUSABLE =
	'button, [role="button"], input:not([aria-hidden="true"]), [role="textbox"]';

let loadingAssets: Promise< void > | undefined;
let loading: Promise< Controls > | undefined;
let controls: Controls | undefined;
const listeners = new Set< () => void >();

/**
 * Adds scripts and styles to the page that it does not have.
 *
 * @param html The elements.
 */
async function addAssets( html: string ) {
	const { content } = Object.assign( document.createElement( 'template' ), {
		innerHTML: html,
	} );
	let files: Promise< void >[] = [];
	for ( const element of Array.from( content.children ) ) {
		if ( element.id && document.getElementById( element.id ) ) {
			continue;
		}
		// A script that was parsed does not run, but its copy does.
		const copy = document.createElement( element.localName );
		for ( const { name, value } of Array.from( element.attributes ) ) {
			copy.setAttribute( name, value );
		}
		copy.textContent = element.textContent;
		if ( copy instanceof HTMLScriptElement ) {
			copy.async = false;
		}
		if (
			copy instanceof HTMLLinkElement ||
			( copy instanceof HTMLScriptElement && copy.src )
		) {
			// Files load at the same time, and scripts run in their order.
			files.push(
				new Promise( ( resolve ) => {
					copy.onload = copy.onerror = () => resolve();
				} )
			);
		} else {
			await Promise.all( files );
			files = [];
		}
		document.body.append( copy );
	}
	await Promise.all( files );
}

/** Loads the scripts and styles of the editor, once. */
function loadAssets() {
	// The import map for the modules is at the end of the page.
	loadingAssets ??= waitForScripts()
		.then( () => callFunction< string >( 'forms/get-control-assets' ) )
		.then( addAssets )
		.catch( ( error ) => {
			loadingAssets = undefined;
			throw error;
		} );
	return loadingAssets;
}

/** Loads the real controls, once. */
function loadControls() {
	loading ??= ( async () => {
		await loadAssets();
		const module: Controls = await import(
			/* webpackIgnore: true */ /* @vite-ignore */ MODULE_ID
		);
		controls = module;
		listeners.forEach( ( listener ) => listener() );
		return module;
	} )().catch( ( error ) => {
		loading = undefined;
		throw error;
	} );
	return loading;
}

const getName = ( element: Element ) =>
	element.getAttribute( 'aria-label' ) || element.textContent;

/**
 * What someone did with a control before the real one was there.
 */
interface Use {
	name: string | null;
	role: string | null;
	isClick: boolean;
}

/**
 * Continues in the real control where someone was.
 *
 * @param container The element with the control.
 * @param use       What they did.
 * @param text      What they typed.
 */
function continueUse( container: HTMLElement, use: Use, text: string ) {
	const elements = Array.from(
		container.querySelectorAll< HTMLElement >( FOCUSABLE )
	);
	const target =
		use.role === 'textbox'
			? elements.find( ( { isContentEditable } ) => isContentEditable )
			: ( elements.find(
					( element ) => getName( element ) === use.name
				) ?? elements[ 0 ] );
	target?.focus();
	if ( use.isClick && target && ! target.matches( 'input' ) ) {
		target.click();
	}
	if ( text ) {
		// React only notices what comes from an event of the browser.
		document.execCommand( 'insertText', false, text );
	}
}

function FormControl( props: EditProps< ControlConfig > ) {
	const { field, data } = props;
	const config = useKnownItems( props.config, field.id );
	const containerRef = useRef< HTMLDivElement >( null );
	const lastUseRef = useRef< Use >( undefined );
	const typedRef = useRef( '' );
	const [ Real, setReal ] = useState< ComponentType< any > >();
	const [ isBusy, setIsBusy ] = useState( false );
	const [ hasFailed, setHasFailed ] = useState( false );

	const load = async () => {
		try {
			const { default: getParts, prepareControl } = await loadControls();
			await prepareControl( config, field.getValue( { item: data } ) );
			typedRef.current =
				containerRef.current?.querySelector< HTMLInputElement >(
					'input:focus'
				)?.value ?? '';
			const { Edit } = getParts( { Edit: config } );
			setReal( () => Edit as ComponentType< any > );
		} catch ( error ) {
			// eslint-disable-next-line no-console
			console.error( error );
			setHasFailed( true );
		}
	};

	const onUse = ( { target, type }: SyntheticEvent ) => {
		const element = ( target as Element ).closest( FOCUSABLE );
		if ( element ) {
			lastUseRef.current = {
				name: getName( element ),
				role: element.getAttribute( 'role' ),
				isClick: type === 'click' || type === 'keydown',
			};
			setIsBusy( true );
		}
		void load();
	};

	useLayoutEffect( () => {
		if ( Real && lastUseRef.current && containerRef.current ) {
			continueUse(
				containerRef.current,
				lastUseRef.current,
				typedRef.current
			);
		}
	}, [ Real ] );

	if ( Real ) {
		return (
			<div ref={ containerRef } style={ { width: '100%' } }>
				<Real { ...props } />
			</div>
		);
	}
	return (
		// The elements inside of it have the roles.
		// eslint-disable-next-line jsx-a11y/no-static-element-interactions
		<div
			ref={ containerRef }
			style={ { width: '100%' } }
			// Usually, the control is there before the click.
			onPointerEnter={ () => void load() }
			onFocus={ onUse }
			onClick={ onUse }
			onKeyDown={ ( event ) => {
				if (
					[ 'Enter', ' ' ].includes( event.key ) &&
					( event.target as Element ).matches( '[role="button"]' )
				) {
					event.preventDefault();
					onUse( event );
				}
			} }
		>
			<PendingControl
				{ ...props }
				config={ config }
				isBusy={ isBusy && ! hasFailed }
			/>
			{ hasFailed && (
				<p role="alert">
					{ __(
						'This field could not be opened. Reload the page and try again.'
					) }
				</p>
			) }
		</div>
	);
}

/**
 * Adds to a configuration what the server has added since.
 *
 * @param config  The configuration of the control.
 * @param fieldId The ID of the field.
 */
function useKnownItems( config: ControlConfig, fieldId: string ) {
	const items = useContext( KnownItemsContext )?.[ fieldId ];
	return useMemo(
		() =>
			items
				? { ...config, items: { ...config.items, ...items } }
				: config,
		[ config, items ]
	);
}

function FormValue( props: RenderProps< ControlConfig > ) {
	const { field, item } = props;
	const config = useKnownItems( props.config, field.id );
	const loaded = useSyncExternalStore(
		( listener ) => {
			listeners.add( listener );
			return () => listeners.delete( listener );
		},
		() => controls,
		() => undefined
	);
	const render = useMemo(
		() => loaded?.default( { Edit: config } ).render,
		[ loaded, config ]
	);
	return render && ! isKnownValue( config, field.getValue( { item } ) ) ? (
		createElement( render as ComponentType< any >, props )
	) : (
		<KnownValue { ...props } config={ config } />
	);
}

/**
 * Remembers what a function returned for an argument, so that components stay the same.
 * With another component, a control would lose what someone is doing in it.
 *
 * @param create The function.
 */
function remember< K, V >( create: ( key: K ) => V ): ( key: K ) => V {
	const objects = new WeakMap< object, V >();
	const others = new Map< K, V >();
	return ( key ) => {
		const isObject = typeof key === 'object' || typeof key === 'function';
		const known = ( isObject && key !== null ? objects : others ) as Map<
			K,
			V
		>;
		if ( ! known.has( key ) ) {
			known.set( key, create( key ) );
		}
		return known.get( key )!;
	};
}

const getControlParts = remember( ( Edit: string | ControlConfig ) => {
	const config = (
		typeof Edit === 'string' ? { control: Edit } : Edit
	) as ControlConfig;
	return {
		Edit: ( props: any ) => <FormControl { ...props } config={ config } />,
		render: ( props: any ) => <FormValue { ...props } config={ config } />,
	};
} );

/**
 * Gives a field that names a control of `@wordpress/core-fields/controls` the
 * components to show and edit its value.
 *
 * @param field The field, from PHP.
 */
function addControl< T extends FormField >( field: T ): T {
	const config = (
		typeof field.Edit === 'string' ? { control: field.Edit } : field.Edit
	) as { control?: string; fields?: FormField[] } | undefined;
	if ( config?.fields ) {
		return {
			...field,
			Edit: {
				...config,
				fields: config.fields.map( addControl ),
			},
		};
	}
	if ( ! isPendingControl( config?.control ) ) {
		return field;
	}
	return {
		...field,
		...getControlParts( field.Edit as string | ControlConfig ),
	};
}

/** Keeps an error in the code of a plugin from breaking the form. */
class PartBoundary extends Component<
	{ children: ReactNode },
	{ hasError: boolean }
> {
	state = { hasError: false };

	static getDerivedStateFromError() {
		return { hasError: true };
	}

	render() {
		return this.state.hasError ? null : this.props.children;
	}
}

const withBoundary = remember( ( Part: unknown ) =>
	typeof Part === 'function'
		? ( props: any ) => {
				const PluginPart = Part as ComponentType< any >;
				return (
					<PartBoundary>
						<PluginPart { ...props } />
					</PartBoundary>
				);
			}
		: Part
);

const NO_MODULES: FieldModule[] = [];

/**
 * Prepares fields from PHP for a form. See `wp_admin_app_prepare_form_fields()`.
 *
 * What plugins add with JavaScript loads after the form is there, with the scripts that
 * they can use in the editor.
 *
 * @param fields  The fields.
 * @param modules The script modules of plugins.
 * @return The fields, for `useRecordForm()`.
 */
export function useFormFields< Item >(
	fields: Field< Item >[],
	modules: FieldModule[] = NO_MODULES
): Field< Item >[] {
	const [ resolved, setResolved ] = useState< {
		source: Field< Item >[];
		fields: Field< Item >[];
	} >();

	useEffect( () => {
		if ( ! modules.length ) {
			return;
		}
		let isCurrent = true;
		loadAssets()
			.then( () =>
				resolveFieldsConfig< Item >( {
					kind: 'postType',
					name: '',
					fields,
					script_modules: modules,
				} )
			)
			.then( ( newFields ) => {
				if ( isCurrent ) {
					setResolved( { source: fields, fields: newFields } );
				}
			} )
			.catch( ( error ) => {
				// The fields work without it.
				// eslint-disable-next-line no-console
				console.error( error );
			} );
		return () => {
			isCurrent = false;
		};
	}, [ fields, modules ] );

	const current = resolved?.source === fields ? resolved.fields : fields;
	return useMemo(
		() =>
			current.map( ( field ) => {
				const { Edit, render, ...rest } = addControl(
					field as FormField
				) as Field< Item >;
				return {
					...rest,
					// PHP can not send functions, so these are from a plugin or from here.
					...( Edit && { Edit: withBoundary( Edit ) } ),
					...( render && { render: withBoundary( render ) } ),
				} as Field< Item >;
			} ),
		[ current ]
	);
}
