import { getUses, UsedBy, UsesList } from '@wordpress/admin-ui';
import type { UsedBySummary, Uses } from '@wordpress/admin-ui';
import apiFetch from '@wordpress/api-fetch';
import { Modal } from '@wordpress/components';
import type { Field } from '@wordpress/dataviews';
import {
	createContext,
	useContext,
	useEffect,
	useState,
} from '@wordpress/element';
import { decodeEntities } from '@wordpress/html-entities';
import { __, sprintf } from '@wordpress/i18n';
import { TEMPLATE_PART_POST_TYPE, PATTERN_TYPES } from '../../utils/constants';
import { isComponent } from './pattern-groups';
import type { PatternItem } from './types';

type UsedByItems = Map< string, UsedBySummary | null >;

type UsedByResponse = {
	id?: number | string;
	name?: string;
	used_by: UsedBySummary | null;
}[];

const PATHS: Record< string, string[] > = {
	[ PATTERN_TYPES.user ]: [
		'/wp/v2/blocks?context=edit&per_page=-1&_fields=id,used_by',
		'/wp/v2/block-patterns/patterns?context=edit&_fields=name,used_by',
	],
	[ TEMPLATE_PART_POST_TYPE ]: [
		'/wp/v2/template-parts?context=edit&per_page=-1&_fields=id,used_by',
	],
};

const getKey = ( item: Pick< PatternItem, 'type' | 'id' | 'name' > ) =>
	String( item.type === PATTERN_TYPES.theme ? item.name : item.id );

/**
 * A pattern that is not synced becomes a copy when it is inserted, so nobody can
 * tell where it is used.
 *
 * @param item The item.
 */
const hasUses = ( item: PatternItem ) =>
	item.type === TEMPLATE_PART_POST_TYPE || isComponent( item );

/**
 * Loads where the items are used. The list does not wait for it, because each item
 * needs a query.
 *
 * @param postType The post type.
 * @param isReady  Whether the list is there.
 * @return The uses of each item, or `undefined` while they load.
 */
export function useUsedBy( postType: string, isReady: boolean ) {
	const [ loaded, setLoaded ] = useState< {
		postType: string;
		items: UsedByItems;
	} >();

	useEffect( () => {
		if ( ! isReady ) {
			return;
		}
		let isCurrent = true;
		Promise.all(
			( PATHS[ postType ] ?? [] ).map( ( path ) =>
				apiFetch< UsedByResponse >( { path } ).catch(
					(): UsedByResponse => []
				)
			)
		).then( ( lists ) => {
			if ( isCurrent ) {
				setLoaded( {
					postType,
					items: new Map(
						lists
							.flat()
							.map( ( { id, name, used_by: usedBy } ) => [
								String( id ?? name ),
								usedBy,
							] )
					),
				} );
			}
		} );
		return () => {
			isCurrent = false;
		};
	}, [ postType, isReady ] );

	return loaded?.postType === postType ? loaded.items : undefined;
}

/**
 * The uses are not in the items, so that the previews do not render again when
 * they are there.
 */
export const UsedByContext = createContext< {
	usedBy?: UsedByItems;
	onShowPlaces: ( item: PatternItem ) => void;
} >( { onShowPlaces: () => {} } );

function UsedByField( { item }: { item: PatternItem } ) {
	const { usedBy, onShowPlaces } = useContext( UsedByContext );
	if ( ! hasUses( item ) ) {
		return null;
	}
	return (
		<UsedBy
			usedBy={ usedBy && ( usedBy.get( getKey( item ) ) ?? null ) }
			onShowPlaces={ () => onShowPlaces( item ) }
			isCompact
		/>
	);
}

export const usedByField: Field< PatternItem > = {
	id: 'used-by',
	type: 'text',
	label: __( 'Uses' ),
	header: __( 'Used by' ),
	render: UsedByField,
	elements: [
		{ value: 'used', label: __( 'Uses found' ) },
		{ value: 'none', label: __( 'No uses found' ) },
	],
	filterBy: { operators: [ 'is' ] },
	enableSorting: false,
	readOnly: true,
};

/**
 * Keeps the items that the filter asks for. One that is maybe used, or that
 * WordPress still has to look for, is in neither group.
 *
 * @param items  The items.
 * @param state  What the filter asks for.
 * @param usedBy The uses of each item.
 */
export const filterByUses = (
	items: PatternItem[],
	state: string,
	usedBy?: UsedByItems
) =>
	items.filter(
		( item ) =>
			hasUses( item ) && usedBy?.get( getKey( item ) )?.state === state
	);

/**
 * Tells whether WordPress has not counted everything yet.
 *
 * @param usedBy The uses of each item.
 */
export const isStillCounting = ( usedBy?: UsedByItems ) =>
	[ ...( usedBy?.values() ?? [] ) ].some(
		( entry ) => entry && ! entry.complete
	);

/**
 * Shows the names of the places where an item is used.
 *
 * @param props         The props.
 * @param props.item    The item.
 * @param props.onClose Called to close the dialog.
 */
export function PlacesModal( {
	item,
	onClose,
}: {
	item: PatternItem;
	onClose: () => void;
} ) {
	const [ uses, setUses ] = useState< Uses | null >();
	const title =
		typeof item.title === 'string'
			? item.title
			: ( item.title?.rendered ?? item.title?.raw ?? '' );

	useEffect( () => {
		getUses(
			item.type === PATTERN_TYPES.theme ? PATTERN_TYPES.user : item.type,
			getKey( item )
		).then( setUses, () => setUses( null ) );
	}, [ item ] );

	return (
		<Modal
			title={ sprintf(
				// translators: %s: Name of a pattern or a template part.
				__( 'Where “%s” is used' ),
				decodeEntities( title )
			) }
			onRequestClose={ onClose }
			size="small"
		>
			{ uses === undefined && (
				<p role="status">{ __( 'Looking for uses…' ) }</p>
			) }
			{ uses === null && (
				<p>{ __( 'Could not check where this is used.' ) }</p>
			) }
			{ uses && <UsesList uses={ uses } limit={ 20 } /> }
		</Modal>
	);
}
