import type { Action, RenderModalProps } from '@wordpress/dataviews';
import { useDispatch } from '@wordpress/data';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import { SelectControl, Stack, Text } from '@wordpress/ui';
import { getText } from './dom';
import { getRequest } from './form';
import type { ListTable, Row } from './list-table';
import { ModalActions } from './modal-actions';
import styles from './style.module.css';
import type { AdminScreen } from './types';

/** How the app shows an action of a list table that it knows. */
export interface KnownAction {
	icon?: Action< Row >[ 'icon' ];
	isPrimary?: boolean;
	label?: string;
	/** What to ask before the action, for one that can not be undone. */
	confirm?: ( items: Row[] ) => string;
	/** Whether plugins listen to the link, to ask something first. */
	hasListeners?: boolean;
	/** Selects the form of the page that the link leads to, which asks for the same. */
	confirmForm?: string;
	/** What the action does instead of the request of its link. */
	run?: ( items: Row[], screen: AdminScreen ) => Promise< unknown >;
}

interface SelectItem {
	label: string;
	value: string | null;
}

export interface ActionConfig {
	/** The actions that WordPress has, keyed by the name of the row action. */
	known: Record< string, KnownAction >;
	/** The row actions that the app does not show. */
	hidden?: string[];
	/** The row actions that are the same as a bulk action, keyed by the latter. */
	bulkNames?: Record< string, string >;
}

/**
 * Sends the request of a link, unless a script stops the click on it.
 *
 * @param link   The link.
 * @param screen The screen.
 */
export async function followLink(
	link: HTMLAnchorElement,
	screen: AdminScreen
) {
	let isStopped = false;
	const stop = ( event: Event ) => {
		isStopped = event.defaultPrevented;
		event.preventDefault();
	};
	window.addEventListener( 'click', stop );
	link.click();
	window.removeEventListener( 'click', stop );
	return isStopped ? undefined : screen.submit( link.href );
}

/**
 * Sends a request, and the form of the page that asks whether to really do it. The
 * user already said so.
 *
 * @param selector Selects the form.
 * @param screen   The screen.
 * @param url      The URL.
 * @param init     The options of the request.
 */
async function submitConfirmed(
	selector: string,
	screen: AdminScreen,
	url: string,
	init?: RequestInit
) {
	const response = await window.fetch( url, init );
	const form = new DOMParser()
		.parseFromString( await response.text(), 'text/html' )
		.querySelector< HTMLFormElement >( selector );
	// Without the form, WordPress did it already, or shows why it can not.
	return form
		? screen.submit( ...getRequest( form ) )
		: screen.submit( response.url );
}

/**
 * Returns the request for a bulk action, as the form of a list table sends it.
 *
 * @param table  The list table.
 * @param form   The form.
 * @param items  The selected rows.
 * @param values The controls of the form that say what to do.
 */
function getBulkRequest(
	table: ListTable,
	form: HTMLFormElement,
	items: Row[],
	values: Record< string, string >
): [ string, RequestInit | undefined ] {
	const ids = items.map( ( { id } ) => id );
	for ( const { id, element } of table.rows ) {
		const checkbox = element.querySelector< HTMLInputElement >(
			'.check-column input[type="checkbox"]'
		);
		if ( checkbox ) {
			checkbox.checked = ids.includes( id );
		}
	}
	const data = new FormData( form );
	data.delete( 'action2' );
	Object.entries( values ).forEach( ( [ name, value ] ) =>
		data.set( name, value )
	);
	const url = new URL(
		form.getAttribute( 'action' ) || window.location.href,
		window.location.href
	);
	if ( form.method === 'post' ) {
		return [ url.href, { method: 'POST', body: data } ];
	}
	url.search = new URLSearchParams( data as any ).toString();
	return [ url.href, undefined ];
}

/**
 * Sends the bulk action of a list table.
 *
 * @param table  The list table.
 * @param screen The screen.
 * @param items  The selected rows.
 * @param values The controls of the form that say what to do.
 */
export async function submitBulk(
	table: ListTable,
	screen: AdminScreen,
	items: Row[],
	values: Record< string, string >
) {
	return table.form
		? screen.submit( ...getBulkRequest( table, table.form, items, values ) )
		: undefined;
}

/**
 * Returns the texts of the notices that only confirm a change, and removes them.
 *
 * @param notices The admin notices.
 * @return The texts.
 */
function takeConfirmations( notices: Element ): string[] {
	return Array.from(
		notices.querySelectorAll( '.notice-success, .updated' )
	).flatMap( ( notice ) => {
		if ( notice.querySelector( 'a, button, input' ) ) {
			return [];
		}
		notice.remove();
		return getText( notice );
	} );
}

/**
 * Returns a function that runs something, and says whether it worked. The callback can
 * return the admin notices of the answer, or a text that says what it did.
 *
 * @param onDone Called when it worked.
 * @return The function.
 */
export function useRun( onDone?: () => void ) {
	const { createErrorNotice, createSuccessNotice } =
		useDispatch( noticesStore );
	const [ isBusy, setIsBusy ] = useState( false );
	const run = async ( callback: () => Promise< unknown > ) => {
		setIsBusy( true );
		try {
			const result = await callback();
			const texts =
				result instanceof Element
					? takeConfirmations( result )
					: [ result ].filter( ( text ) => typeof text === 'string' );
			texts.forEach( ( text ) => {
				void createSuccessNotice( text, { type: 'snackbar' } );
			} );
			onDone?.();
		} catch ( error ) {
			void createErrorNotice(
				( error as Error )?.message ||
					__(
						'Something went wrong. Reload the page and try again.'
					),
				{ type: 'snackbar' }
			);
		}
		setIsBusy( false );
	};
	return { run, isBusy };
}

function ConfirmModal( {
	closeModal,
	message,
	label,
	onConfirm,
}: RenderModalProps< Row > & {
	message: string;
	label: string;
	onConfirm: () => Promise< unknown >;
} ) {
	const { run, isBusy } = useRun( closeModal );
	return (
		<Stack direction="column" gap="xl">
			<Text>{ message }</Text>
			<ModalActions
				label={ label }
				isBusy={ isBusy }
				isDestructive
				onCancel={ closeModal }
				onConfirm={ () => run( onConfirm ) }
			/>
		</Stack>
	);
}

/**
 * Returns the actions of a list: the row actions, and the bulk actions.
 *
 * WordPress runs its own actions without a page load. The ones of plugins do what
 * their link or their script does.
 *
 * @param table  The list table.
 * @param screen The screen.
 * @param config The actions that the app knows.
 * @param run    Runs an action.
 * @return The actions.
 */
export function getActions(
	table: ListTable,
	screen: AdminScreen,
	config: ActionConfig,
	run: ( callback: () => Promise< unknown > ) => void
): Action< Row >[] {
	const names = new Map< string, { label?: string; bulkId?: string } >();
	for ( const { actions } of table.rows ) {
		for ( const [ name, control ] of Object.entries( actions ) ) {
			if ( ! names.has( name ) && ! config.hidden?.includes( name ) ) {
				names.set( name, { label: getLabel( control ) } );
			}
		}
	}
	for ( const { id, label } of table.bulkActions ) {
		const name = config.bulkNames?.[ id ] ?? id;
		if ( ! config.hidden?.includes( name ) ) {
			names.set( name, {
				label: names.get( name )?.label ?? label,
				bulkId: id,
			} );
		}
	}

	return Array.from( names, ( [ name, { label = name, bulkId } ] ) => {
		const known = config.known[ name ];
		const execute = ( items: Row[] ): Promise< unknown > => {
			const control = items[ 0 ].actions[ name ];
			const values = { action: bulkId ?? name };
			if ( known?.run ) {
				return known.run( items, screen );
			}
			if ( items.length === 1 && control ) {
				if ( known && control instanceof HTMLAnchorElement ) {
					if ( known.confirmForm ) {
						return submitConfirmed(
							known.confirmForm,
							screen,
							control.href
						);
					}
					return known.hasListeners
						? followLink( control, screen )
						: screen.submit( control.href );
				}
				control.click();
				return Promise.resolve();
			}
			return known?.confirmForm && table.form
				? submitConfirmed(
						known.confirmForm,
						screen,
						...getBulkRequest( table, table.form, items, values )
					)
				: submitBulk( table, screen, items, values );
		};
		const isEligible = ( row: Row ) =>
			!! row.actions[ name ] ||
			( !! bulkId && row.isSelectable && ! known );
		const action = {
			id: name,
			// Plugins can have different links with the same name.
			label: ( items: Row[] ) =>
				known?.label ??
				( ( items.length === 1 &&
					getLabel( items[ 0 ].actions[ name ] ) ) ||
					label ),
			icon: known?.icon,
			isPrimary: known?.isPrimary,
			supportsBulk: !! bulkId,
			isEligible,
		};
		const { confirm } = known ?? {};
		return confirm
			? {
					...action,
					modalHeader: action.label,
					modalSize: 'small' as const,
					RenderModal: ( props: RenderModalProps< Row > ) => (
						<ConfirmModal
							{ ...props }
							label={ action.label( props.items ) }
							message={ confirm( props.items ) }
							onConfirm={ () => execute( props.items ) }
						/>
					),
				}
			: {
					...action,
					callback: ( items: Row[] ) => run( () => execute( items ) ),
				};
	} );
}

function getLabel( control?: HTMLElement ) {
	return control?.textContent?.replace( /\s+/g, ' ' ).trim();
}

/**
 * Returns the action that changes the role of users.
 *
 * @param table  The list table.
 * @param screen The screen.
 * @return The action, or an empty list when the user can not do that.
 */
export function getRoleAction(
	table: ListTable,
	screen: AdminScreen
): Action< Row >[] {
	const select =
		table.form?.querySelector< HTMLSelectElement >( '#new_role' );
	if ( ! select ) {
		return [];
	}
	const options = Array.from( select.options, ( { value, text } ) => ( {
		value,
		label: text.trim(),
	} ) ).filter( ( { value } ) => value );

	return [
		{
			id: 'change-role',
			label: __( 'Change role' ),
			supportsBulk: true,
			modalSize: 'small',
			RenderModal: function RoleModal( { items, closeModal } ) {
				const [ role, setRole ] = useState< SelectItem | null >( null );
				const { run, isBusy } = useRun( closeModal );
				return (
					<Stack
						direction="column"
						gap="xl"
						className={ styles[ 'modal-form' ] }
					>
						<SelectControl
							label={ __( 'New role' ) }
							items={ options }
							value={ role }
							onValueChange={ setRole }
						/>
						<ModalActions
							label={ __( 'Change role' ) }
							isBusy={ isBusy }
							isDisabled={ ! role }
							onCancel={ closeModal }
							onConfirm={ () =>
								run( () =>
									submitBulk( table, screen, items, {
										action: '-1',
										new_role: role?.value ?? '',
										changeit: '1',
									} )
								)
							}
						/>
					</Stack>
				);
			},
		},
	];
}
