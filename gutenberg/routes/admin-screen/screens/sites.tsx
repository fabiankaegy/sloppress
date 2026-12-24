import type { Field } from '@wordpress/dataviews';
import { __ } from '@wordpress/i18n';
import { Badge } from '@wordpress/ui';
import { getText } from '../dom';
import type { ListTable, Row } from '../list-table';
import styles from '../style.module.css';
import type { AdminScreen, SiteData } from '../types';

const getData = ( { id }: Row, screen: AdminScreen ) =>
	screen.data.items?.[ id ] as SiteData | undefined;

/** The address of a site, which the classic list has as its title. */
const getAddress = ( { cells }: Row ) =>
	getText( cells.blogname?.querySelector( 'a' ) );

/** The states that WordPress and plugins print after the address. */
const getStates = ( { cells }: Row ) =>
	Array.from(
		cells.blogname?.querySelectorAll( '.post-state' ) ?? [],
		( state ) => getText( state ).replace( /,$/, '' )
	);

/**
 * Gives each row the ID of its site. The main site has no checkbox with it.
 *
 * @param table The list table.
 */
export function prepareSites( table: ListTable ) {
	for ( const row of table.rows ) {
		row.id =
			new URLSearchParams( row.href?.split( '?' )[ 1 ] ).get( 'id' ) ??
			row.id;
	}
}

export function getSiteFields(
	table: ListTable,
	screen: AdminScreen
): Field< Row >[] {
	const getDateField = (
		id: 'lastupdated' | 'registered',
		name: 'updated' | 'registered'
	): Field< Row >[] => {
		const column = table.columns.find( ( other ) => other.id === id );
		return column
			? [
					{
						id,
						label: column.label,
						enableSorting: !! column.orderby,
						filterBy: false,
						render: ( { item } ) => (
							<span title={ getText( item.cells[ id ] ) }>
								{ getData( item, screen )?.[ name ] ||
									getText( item.cells[ id ] ) }
							</span>
						),
					},
				]
			: [];
	};
	return [
		{
			id: 'blogname',
			label: __( 'Site' ),
			enableSorting: true,
			enableHiding: false,
			filterBy: false,
			getValue: ( { item } ) => getAddress( item ),
			render: ( { item } ) => {
				const name = getData( item, screen )?.name;
				return (
					<span className={ styles.lines }>
						{ name || getAddress( item ) }
						{ name && (
							<span className={ styles.detail }>
								{ getAddress( item ) }
							</span>
						) }
					</span>
				);
			},
		},
		{
			id: 'status',
			label: __( 'Status' ),
			enableSorting: false,
			filterBy: false,
			getValue: ( { item } ) => getStates( item ).join( ', ' ),
			render: ( { item } ) => (
				<span className={ styles.badges }>
					{ getStates( item ).map( ( state ) => (
						<Badge
							key={ state }
							intent={
								// Nothing can happen to the main site.
								item.isSelectable ? 'medium' : 'draft'
							}
						>
							{ state }
						</Badge>
					) ) }
				</span>
			),
		},
		...getDateField( 'lastupdated', 'updated' ),
		...getDateField( 'registered', 'registered' ),
	];
}
