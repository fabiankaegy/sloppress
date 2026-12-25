import {
	getDeleteTitle,
	UsedBy,
	UsesBeforeDelete,
	UsesDialog,
	useUsesOfItems,
	type UsedBySummary,
} from '@wordpress/admin-ui';
import type { Action, Field } from '@wordpress/dataviews';
import {
	createContext,
	useContext,
	useEffect,
	useMemo,
	useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { callFunction } from '@wordpress/routes-admin-app';
import type { ReactNode } from 'react';
import { ActionForm, type ActionParts } from '../admin-post-list/post-actions';

/** What `wp_admin_app_get_uses()` says about the items of a list. */
type UsesOfItems = { id: string; usedBy: UsedBySummary | null }[];

/** Something that can be used: its post type, and the ID that `wp_get_uses()` takes. */
export interface UsedItem {
	type: string;
	id: string;
	title: string;
}

type UsedByItems = Map< string, UsedBySummary | null >;

/** The name of the field, also in the configuration of the views. */
export const USED_BY = 'used-by';

const NO_USES: UsedByItems = new Map();

/**
 * Loads where the items of a list are used. The list does not wait for it, because each item
 * needs a query.
 *
 * @param type The post type of the items.
 * @param ids  Their IDs. Changes in the list load all of them again.
 * @return The uses of each item, or `undefined` while they load for the first time.
 */
export function useUsedBy( type: string, ids: string[] ) {
	const [ uses, setUses ] = useState< UsedByItems >();
	const key = ids.join( '\n' );
	useEffect( () => {
		let isWanted = true;
		( key
			? callFunction< UsesOfItems >( 'uses/get', type, key.split( '\n' ) )
			: Promise.resolve( [] )
		).then(
			( loaded ) =>
				isWanted &&
				setUses(
					new Map(
						loaded.map( ( { id, usedBy } ) => [ id, usedBy ] )
					)
				),
			() => isWanted && setUses( NO_USES )
		);
		return () => void ( isWanted = false );
	}, [ type, key ] );
	return uses;
}

const UsedByContext = createContext< {
	uses?: UsedByItems;
	onShowPlaces: ( item: UsedItem ) => void;
} >( { onShowPlaces: () => {} } );

/**
 * Gives the field the uses, and has the dialog with the names of the places. The uses are not in
 * the items, so that the previews do not render again when they are there.
 *
 * @param props
 * @param props.uses     The uses, from `useUsedBy()`.
 * @param props.children The list.
 */
export function UsedByProvider( {
	uses,
	children,
}: {
	uses?: UsedByItems;
	children: ReactNode;
} ) {
	const [ item, setItem ] = useState< UsedItem | null >( null );
	const context = useMemo(
		() => ( { uses, onShowPlaces: setItem } ),
		[ uses ]
	);
	return (
		<UsedByContext.Provider value={ context }>
			{ children }
			{ item && (
				<UsesDialog { ...item } onClose={ () => setItem( null ) } />
			) }
		</UsedByContext.Provider>
	);
}

function UsedByCell( { item }: { item: UsedItem } ) {
	const { uses, onShowPlaces } = useContext( UsedByContext );
	return (
		<UsedBy
			usedBy={ uses && ( uses.get( item.id ) ?? null ) }
			onShowPlaces={ () => onShowPlaces( item ) }
			isCompact
		/>
	);
}

/**
 * Returns the field with the uses, and its filter.
 *
 * @param getUsedItem Returns what an item of the list is, or null when nobody can tell where it is used.
 * @param uses        The uses, only while the filter needs them. The list stays the same without them.
 */
export const getUsedByField = < T, >(
	getUsedItem: ( item: T ) => UsedItem | null,
	uses?: UsedByItems
): Field< T > => ( {
	id: USED_BY,
	type: 'text',
	label: __( 'Uses' ),
	header: __( 'Used by' ),
	getValue: ( { item } ) => uses?.get( getUsedItem( item )?.id ?? '' )?.state,
	render: ( { item } ) => {
		const used = getUsedItem( item );
		return used && <UsedByCell item={ used } />;
	},
	// One that is maybe used, or that WordPress still has to look for, is in neither group.
	elements: [
		{ value: 'used', label: __( 'Uses found' ) },
		{ value: 'none', label: __( 'No uses found' ) },
	],
	filterBy: { operators: [ 'is' ] },
	enableSorting: false,
	enableGlobalSearch: false,
	readOnly: true,
} );

/**
 * Says that the filter has nothing because WordPress has not counted everything yet.
 *
 * @param uses The uses of the items.
 */
export const getCountingMessage = ( uses?: UsedByItems ) =>
	Array.from( uses?.values() ?? [] ).some( ( use ) => use && ! use.complete )
		? __(
				'WordPress is still counting where things are used. Try again in a few minutes.'
			)
		: undefined;

function DeleteForm< T >( {
	items,
	usedItems,
	...props
}: {
	items: T[];
	usedItems: UsedItem[];
	closeModal?: () => void;
	parts: ActionParts< T >;
	run: ( items: T[], value?: string ) => void;
} ) {
	const uses = useUsesOfItems( usedItems );
	return (
		<ActionForm { ...props } items={ items } isWaiting={ ! uses }>
			<UsesBeforeDelete items={ usedItems } uses={ uses } />
		</ActionForm>
	);
}

/**
 * Returns the dialog of an action that deletes something, which says from where it disappears.
 *
 * @param getUsedItem Returns what an item of the list is.
 * @param parts       The parts of the action, without a question.
 * @param run         Runs the action.
 */
export const getDeleteDialog = < T, >(
	getUsedItem: ( item: T ) => UsedItem,
	parts: ActionParts< T >,
	run: ( items: T[] ) => void
) =>
	( {
		modalHeader: ( items: T[] ) =>
			getDeleteTitle( items.map( getUsedItem ) ),
		modalSize: 'medium',
		RenderModal: ( { items, closeModal } ) => (
			<DeleteForm
				items={ items }
				usedItems={ items.map( getUsedItem ) }
				closeModal={ closeModal }
				parts={ parts }
				run={ run }
			/>
		),
	} ) satisfies Partial< Action< T > >;
