import type { Action, RenderModalProps } from '@wordpress/dataviews';
import { useDispatch } from '@wordpress/data';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import { SelectControl, Stack, Text } from '@wordpress/ui';
import type { ListTable, Row } from './list-table';
import { ModalActions } from './modal-actions';
import type { AdminScreen } from './types';

/** How the app shows an action of a list table that it knows. */
export interface KnownAction {
	icon?: Action< Row >[ 'icon' ];
	isPrimary?: boolean;
	label?: string;
	/** What to ask before the action, for one that can not be undone. */
	confirm?: ( items: Row[] ) => string;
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
}

/**
 * Sends the bulk action of a list table, as its form does.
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
	const { form } = table;
	if ( ! form ) {
		return undefined;
	}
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
		return screen.submit( url.href, { method: 'POST', body: data } );
	}
	url.search = new URLSearchParams( data as any ).toString();
	return screen.submit( url.href );
}

/**
 * Returns a function that runs something, and shows a notice when it fails.
 *
 * @param onDone Called when it worked.
 * @return The function.
 */
export function useRun( onDone?: () => void ) {
	const { createErrorNotice } = useDispatch( noticesStore );
	const [ isBusy, setIsBusy ] = useState( false );
	const run = async ( callback: () => Promise< unknown > ) => {
		setIsBusy( true );
		try {
			await callback();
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
	const names = new Map< string, { label?: string; isBulk?: boolean } >();
	for ( const { actions } of table.rows ) {
		for ( const [ name, control ] of Object.entries( actions ) ) {
			if ( ! names.has( name ) && ! config.hidden?.includes( name ) ) {
				names.set( name, { label: getLabel( control ) } );
			}
		}
	}
	for ( const { id, label } of table.bulkActions ) {
		if ( ! config.hidden?.includes( id ) ) {
			names.set( id, {
				label: names.get( id )?.label ?? label,
				isBulk: true,
			} );
		}
	}

	return Array.from( names, ( [ name, { label = name, isBulk } ] ) => {
		const known = config.known[ name ];
		const execute = ( items: Row[] ): Promise< unknown > => {
			const control = items[ 0 ].actions[ name ];
			if ( items.length === 1 && control ) {
				if ( known && control instanceof HTMLAnchorElement ) {
					return screen.submit( control.href );
				}
				control.click();
				return Promise.resolve();
			}
			return submitBulk( table, screen, items, { action: name } );
		};
		const isEligible = ( row: Row ) =>
			!! row.actions[ name ] ||
			( !! isBulk && row.isSelectable && ! known );
		const action = {
			id: name,
			label: known?.label ?? label,
			icon: known?.icon,
			isPrimary: known?.isPrimary,
			supportsBulk: isBulk,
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
							label={ action.label }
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

function getLabel( control: HTMLElement ) {
	return control.textContent?.replace( /\s+/g, ' ' ).trim();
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
					<Stack direction="column" gap="xl">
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
