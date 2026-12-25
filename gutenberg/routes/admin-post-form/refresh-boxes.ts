import { getPageData } from '@wordpress/routes-admin-app';
import type { PostBoxes } from './types';

/*
 * Shows what the server has for the boxes of plugins after a save, without a new page.
 *
 * Scripts of plugins work with the elements, so these stay. Only values, texts and attributes
 * change, and only those that the server changed. That is enough when the page has the same
 * inputs as a new page would have. When it has others, such as a row that has an ID on the
 * server by now, only a new page is right, because the next save would add the row again.
 */

type Control = HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement;
type Controls = Map< string, Control[] >;

const PARTS = [ 'hidden', 'top', 'content', 'main', 'side' ] as const;
const BUTTON_TYPES = [ 'button', 'image', 'reset', 'submit' ];

const isCheckable = ( control: Control ): control is HTMLInputElement =>
	control.type === 'checkbox' || control.type === 'radio';

/**
 * Returns a text without what does not count as a change.
 *
 * @param value The text.
 */
export const normalize = ( value: string ) =>
	value.replace( /\r\n?/g, '\n' ).trim();

const getValue = ( control: Control ) => {
	if ( isCheckable( control ) ) {
		return String( control.checked );
	}
	return control instanceof HTMLSelectElement && control.multiple
		? JSON.stringify(
				Array.from( control.selectedOptions, ( { value } ) => value )
			)
		: normalize( control.value );
};

const getDefaultValue = ( control: Control ) => {
	if ( isCheckable( control ) ) {
		return String( control.defaultChecked );
	}
	return control instanceof HTMLSelectElement
		? getValue( control.cloneNode( true ) as Control )
		: normalize( control.defaultValue );
};

/**
 * Returns the inputs that a form sends, by what makes them different from others. Several can
 * have the same name, such as those of a list.
 *
 * @param roots The elements that they are in.
 */
function getControls( roots: Element[] ): Controls {
	const controls: Controls = new Map();
	for ( const root of roots ) {
		root.querySelectorAll< Control >(
			'input[name], select[name], textarea[name]'
		).forEach( ( control ) => {
			if ( ! control.name || BUTTON_TYPES.includes( control.type ) ) {
				return;
			}
			const key = isCheckable( control )
				? `${ control.name }=${ control.value }`
				: control.name;
			controls.set( key, [ ...( controls.get( key ) ?? [] ), control ] );
		} );
	}
	return controls;
}

/**
 * Returns what is in the boxes, as one text to compare. It finds what a script writes into a
 * hidden input without an event, or into a box from somewhere else. Moving a box changes nothing.
 *
 * @param form The form.
 */
export function getBoxValues( form: HTMLFormElement ) {
	const boxes: Record< string, string[] > = {};
	form.querySelectorAll< Control >(
		'[data-part] :is(input, select, textarea)[name]'
	).forEach( ( control ) => {
		if (
			BUTTON_TYPES.includes( control.type ) ||
			// WordPress renews its nonces there.
			control.closest( '[data-part="hidden"]' ) ||
			// An autosave cleans up the text of an editor.
			control.matches( '.wp-editor-area' )
		) {
			return;
		}
		const box = control.closest( '.postbox' )?.id ?? '';
		( boxes[ box ] ??= [] ).push(
			JSON.stringify( [
				control.name,
				getValue( control ),
				isCheckable( control ) && control.value,
				control.disabled,
			] )
		);
	} );
	return JSON.stringify( Object.entries( boxes ).sort() );
}

const getBoxIds = ( roots: Element[] ) =>
	roots
		.flatMap( ( root ) =>
			Array.from( root.querySelectorAll( '.postbox' ), ( { id } ) => id )
		)
		.sort()
		.join();

/**
 * Returns the elements in an element that people can see. WordPress prints styles and scripts
 * where they are needed first, so they can be in another place after a save.
 *
 * @param element The element.
 */
const getVisibleChildren = ( element: Element ) =>
	Array.from( element.children ).filter(
		( child ) => ! child.matches( 'link, script, style' )
	);

/**
 * Returns which elements are in an element, without what they say. Inputs do not count, because
 * they are compared by their names.
 *
 * @param element The element.
 */
const getShape = ( element: Element ): string =>
	`${ element.nodeName }(${ getVisibleChildren( element )
		.filter(
			( child ) =>
				! child.matches( '[name]' ) && ! child.querySelector( '[name]' )
		)
		.map( getShape ) })`;

const countButtons = ( roots: Element[] ) =>
	roots.flatMap( ( root ) =>
		Array.from(
			root.querySelectorAll< HTMLButtonElement >( 'button, input' )
		).filter( ( { type } ) => type === 'submit' )
	).length;

const count = ( controls: Controls, key: string ) =>
	controls.get( key )?.length ?? 0;

const getNames = ( controls: Controls ) =>
	Array.from( controls.values(), ( [ { name } ] ) => name );

/**
 * Gives an input the value of the server, unless someone has changed it since the save.
 *
 * @param control   The input on the page.
 * @param next      The one from the server.
 * @param sentValue What was saved.
 */
function updateControl( control: Control, next: Control, sentValue?: string ) {
	if ( control.type === 'file' ) {
		// The next save would add the file again.
		control.value = '';
		return;
	}
	const value = getValue( control );
	const isKept = value !== sentValue || value === getValue( next );
	if ( isCheckable( control ) ) {
		const { checked } = control;
		control.defaultChecked = ( next as HTMLInputElement ).defaultChecked;
		control.checked = isKept
			? checked
			: ( next as HTMLInputElement ).checked;
	} else if ( control instanceof HTMLSelectElement ) {
		// A script can make a list out of an input, for example when it knows the choices.
		const getSelected = ( element: Control ) =>
			element instanceof HTMLSelectElement
				? Array.from(
						element.selectedOptions,
						( option ) => option.value
					)
				: [ element.value ];
		const saved = getSelected( next );
		const selected = isKept ? getSelected( control ) : saved;
		for ( const option of control.options ) {
			option.defaultSelected = saved.includes( option.value );
		}
		for ( const option of control.options ) {
			option.selected = selected.includes( option.value );
		}
	} else {
		const current = control.value;
		control.defaultValue =
			next instanceof HTMLSelectElement ? next.value : next.defaultValue;
		control.value = isKept ? current : next.value;
	}
}

/**
 * Follows the boxes of a form.
 *
 * @param form The form.
 */
export function followBoxes( form: HTMLFormElement ) {
	const { elements } = getPageData()!;
	const getParts = () =>
		PARTS.flatMap( ( name ) => {
			const part = form.querySelector( `[data-part="${ name }"]` );
			return part ? [ part ] : [];
		} );
	/**
	 * Returns what the server printed for an element, before scripts changed it.
	 *
	 * @param element The element.
	 */
	const getOld = ( element: Element ) =>
		elements.get( element ) ??
		( element.firstElementChild &&
			elements.get( element.firstElementChild )?.parentElement );
	const getOldParts = () =>
		getParts().flatMap( ( part ) => getOld( part ) ?? [] );
	const getOldControls = () => getControls( getOldParts() );

	/** How many inputs scripts added or removed when they started, by input. */
	let differences: Map< string, number > | undefined;
	/** What scripts wrote into inputs when they started, such as the time in another format. */
	const scriptValues = new WeakMap< Control, string >();
	const compareWithServer = () => {
		if ( differences ) {
			return;
		}
		const old = getOldControls();
		const controls = getControls( getParts() );
		differences = new Map();
		for ( const [ key, all ] of old ) {
			const difference = count( controls, key ) - all.length;
			differences.set( key, difference );
			if ( ! difference ) {
				controls.get( key )!.forEach( ( control, index ) => {
					const value = getValue( control );
					if ( value !== getValue( all[ index ] ) ) {
						scriptValues.set( control, value );
					}
				} );
			}
		}
	};
	// The scripts have started when someone uses the form.
	const events = [ 'pointerdown', 'keydown', 'click', 'focusin' ];
	events.forEach( ( type ) =>
		form.addEventListener( type, compareWithServer, { capture: true } )
	);

	/** What someone chose. Scripts say so with an event for hidden inputs, but not when they only count something. */
	let choices = new Set< EventTarget | null >();
	const onChange = ( { target }: { target: EventTarget | null } ) =>
		void choices.add( target );
	const { jQuery } = window as unknown as {
		jQuery?: ( element: Element ) => {
			on: ( type: string, listener: typeof onChange ) => void;
			off: ( type: string, listener: typeof onChange ) => void;
		};
	};
	// Only jQuery gets its own events.
	jQuery?.( form ).on( 'change', onChange );

	/**
	 * Checks whether someone changed an input that only a script knows, such as the ones of a
	 * row, which a plugin loads later. Nobody can say what the server has for it then.
	 *
	 * @param controls The inputs of the page.
	 * @param names    The names that the server knows.
	 */
	const hasUnknownChanges = ( controls: Controls, names: string[] ) =>
		Array.from( controls.values() )
			.flat()
			.some(
				( control ) =>
					! control.disabled &&
					! names.includes( control.name ) &&
					getValue( control ) !== getDefaultValue( control )
			);

	/**
	 * Checks whether an element is in the box for custom fields while it is hidden. Plugins store
	 * new ones at any time, and nobody sees them there. WordPress ignores a row that is gone.
	 *
	 * @param element The element.
	 */
	const isUnseen = ( element: Element ) =>
		!! element.closest( '#postcustom' ) &&
		! form.querySelector( '#postcustom' )?.getClientRects().length;

	/**
	 * Checks whether the page has the same inputs as the server.
	 *
	 * @param controls The inputs of the page.
	 * @param server   The ones from the server.
	 * @param names    The names that the server knows.
	 */
	const hasSameControls = (
		controls: Controls,
		server: Controls,
		names: string[]
	) =>
		Array.from( new Map( [ ...controls, ...server ] ) ).every(
			( [ key, [ control ] ] ) =>
				! names.includes( control.name ) ||
				isUnseen( control ) ||
				count( controls, key ) ===
					count( server, key ) + ( differences?.get( key ) ?? 0 )
		);

	/**
	 * Finds out how to show the texts and attributes that the server changed.
	 *
	 * @param old         What the server had.
	 * @param next        What it has.
	 * @param getOnPage   Returns the element on the page.
	 * @param changes     Gets the functions that do it.
	 * @param isInnerPart Whether this is inside of a box that is updated.
	 * @return Whether the page can show all of it.
	 */
	const planElement = (
		old: Element,
		next: Element,
		getOnPage: ( old: Element ) => Element | undefined,
		changes: Array< () => void >,
		isInnerPart = false
	): boolean => {
		const element = getOnPage( old );
		if (
			! element ||
			element.matches( 'script, style, select, textarea' ) ||
			isUnseen( element ) ||
			// The editor knows whether it shows the code, and the server only knows it for the last one.
			( isInnerPart && element.matches( '.wp-editor-wrap' ) ) ||
			// The user can move the boxes, so each one is updated by itself.
			( isInnerPart && element.matches( '.meta-box-sortables' ) )
		) {
			return true;
		}
		for ( const name of new Set( [
			...old.getAttributeNames(),
			...next.getAttributeNames(),
		] ) ) {
			const value = next.getAttribute( name );
			// The text of a button is its value. Those of other inputs can be changed since the save.
			const isValue =
				[ 'value', 'checked' ].includes( name ) &&
				! BUTTON_TYPES.includes( ( next as Control ).type );
			if ( value === old.getAttribute( name ) || isValue ) {
				continue;
			}
			changes.push( () => {
				if ( name === 'class' ) {
					element.classList.remove( ...old.classList );
					element.classList.add( ...next.classList );
				} else if ( value === null ) {
					element.removeAttribute( name );
				} else {
					element.setAttribute( name, value );
				}
			} );
		}
		changes.push( () => elements.set( element, next ) );

		const oldNodes = Array.from( old.childNodes );
		const nextNodes = Array.from( next.childNodes );
		const isSame =
			oldNodes.length === nextNodes.length &&
			oldNodes.every(
				( node, index ) => node.nodeName === nextNodes[ index ].nodeName
			);
		if ( isSame ) {
			const nodes = Array.from( element.childNodes );
			const isUnchanged = nodes.length === oldNodes.length;
			return oldNodes.every( ( node, index ) => {
				const nextNode = nextNodes[ index ];
				if ( node instanceof Element ) {
					return planElement(
						node,
						nextNode as Element,
						getOnPage,
						changes,
						true
					);
				}
				if ( isUnchanged && node.nodeValue !== nextNode.nodeValue ) {
					changes.push( () => {
						nodes[ index ].nodeValue = nextNode.nodeValue;
					} );
				}
				return true;
			} );
		}
		const isFromServer =
			element.children.length === old.children.length &&
			Array.from( old.children ).every(
				( child, index ) =>
					getOnPage( child ) === element.children[ index ]
			);
		if (
			isFromServer &&
			! old.querySelector( '[name], script' ) &&
			! next.querySelector( '[name], script' )
		) {
			changes.push( () => {
				const copy = document.importNode( next, true );
				const copies = copy.querySelectorAll( '*' );
				next.querySelectorAll( '*' ).forEach( ( child, index ) =>
					elements.set( copies[ index ], child )
				);
				element.replaceChildren( ...copy.childNodes );
			} );
			return true;
		}
		const oldChildren = getVisibleChildren( old );
		const nextChildren = getVisibleChildren( next );
		if (
			oldChildren.map( ( { nodeName } ) => nodeName ).join() ===
			nextChildren.map( ( { nodeName } ) => nodeName ).join()
		) {
			return oldChildren.every( ( child, index ) =>
				planElement(
					child,
					nextChildren[ index ],
					getOnPage,
					changes,
					true
				)
			);
		}
		// A script can have done the same already, such as adding a row.
		return getShape( element ) === getShape( next );
	};

	return {
		stop() {
			events.forEach( ( type ) =>
				form.removeEventListener( type, compareWithServer, {
					capture: true,
				} )
			);
			jQuery?.( form ).off( 'change', onChange );
		},
		/** Remembers what is sent. */
		send() {
			compareWithServer();
			const sentChoices = choices;
			choices = new Set();
			const sent = getControls( getParts() );
			const old = getOldControls();
			const sentValues = new Map(
				Array.from( sent.values() )
					.flat()
					.map( ( control ) => [ control, getValue( control ) ] )
			);
			return {
				/** Whether it is likely that only a new page is right after the save. */
				mayNeedPage:
					hasUnknownChanges( sent, getNames( old ) ) ||
					! hasSameControls( sent, old, getNames( old ) ),
				/**
				 * Shows what the server has.
				 *
				 * @param boxes The boxes from the server.
				 * @return Whether it worked. Otherwise, nothing has changed, and only a new page is right.
				 */
				refresh( boxes: PostBoxes ): boolean {
					const parts = getParts();
					const nextParts = parts.map( ( part ) => {
						const nextDocument = new DOMParser().parseFromString(
							boxes[ part.getAttribute( 'data-part' ) as 'main' ],
							'text/html'
						);
						const nextPart = nextDocument.importNode( part, false );
						nextPart.append( ...nextDocument.body.childNodes );
						return nextPart;
					} );
					const controls = getControls( parts );
					const next = getControls( nextParts );
					const names = [ ...getNames( old ), ...getNames( next ) ];
					if (
						! hasSameControls( sent, next, names ) ||
						! hasSameControls( controls, next, names ) ||
						hasUnknownChanges( sent, names ) ||
						getBoxIds( getOldParts() ) !== getBoxIds( nextParts ) ||
						// The buttons to save can be others now, for example when the post is published.
						( boxes.hasOwnButtons &&
							countButtons( getOldParts() ) !==
								countButtons( nextParts ) )
					) {
						return false;
					}

					const pairs = Array.from( next ).flatMap(
						( [ key, all ] ) =>
							all.flatMap( ( nextControl, index ) => {
								const control = controls.get( key )?.[ index ];
								return control &&
									count( controls, key ) === all.length
									? [
											{
												control,
												nextControl,
												oldControl:
													old.get( key )?.[ index ],
											},
										]
									: [];
							} )
					);
					// The server did not take what someone chose, such as a picture, and a script shows it.
					const isRefused = pairs.some(
						( { control, nextControl } ) =>
							control.type === 'hidden' &&
							sentChoices.has( control ) &&
							sentValues.get( control ) !==
								getValue( nextControl )
					);
					if ( isRefused ) {
						return false;
					}
					// Only its script knows how to show what the server has now.
					const isOfScript = ( {
						control,
						nextControl,
					}: ( typeof pairs )[ 0 ] ) =>
						scriptValues.has( control ) &&
						sentValues.get( control ) !== getValue( nextControl );
					const isSameAsBefore = ( {
						control,
						nextControl,
						oldControl,
					}: ( typeof pairs )[ 0 ] ) =>
						!! oldControl &&
						getValue( oldControl ) === getValue( nextControl ) &&
						sentValues.get( control ) ===
							scriptValues.get( control );
					if (
						pairs.some(
							( pair ) =>
								isOfScript( pair ) && ! isSameAsBefore( pair )
						)
					) {
						return false;
					}
					const onPage = new Map< Element, Element >();
					form.querySelectorAll( '*' ).forEach( ( element ) => {
						const oldElement = elements.get( element );
						if ( oldElement ) {
							onPage.set( oldElement, element );
						}
					} );
					const getOnPage = ( element: Element ) =>
						onPage.get( element );
					const changes: Array< () => void > = [];
					let canShow = true;
					for ( const box of form.querySelectorAll(
						'.postbox[id]'
					) ) {
						const oldBox = elements.get( box );
						const nextBox = nextParts
							.map( ( part ) =>
								part.querySelector(
									`#${ window.CSS.escape( box.id ) }`
								)
							)
							.find( Boolean );
						if ( oldBox && nextBox ) {
							canShow &&= planElement(
								oldBox,
								nextBox,
								getOnPage,
								changes
							);
						}
					}
					parts.forEach( ( part, index ) => {
						const oldPart = getOld( part );
						if ( oldPart ) {
							onPage.set( oldPart, part );
							canShow &&= planElement(
								oldPart,
								nextParts[ index ],
								getOnPage,
								changes
							);
						}
					} );
					if ( ! canShow ) {
						return false;
					}
					for ( const pair of pairs ) {
						if ( ! isOfScript( pair ) ) {
							updateControl(
								pair.control,
								pair.nextControl,
								sentValues.get( pair.control )
							);
						}
					}
					changes.forEach( ( change ) => change() );
					return true;
				},
			};
		},
	};
}
