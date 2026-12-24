import type { Field } from '@wordpress/dataviews';
import { __ } from '@wordpress/i18n';
import { getText } from '../dom';
import type { ListTable, Row } from '../list-table';
import styles from '../style.module.css';
import type { AdminScreen, NetworkUserData } from '../types';

const getAvatar = ( { cells }: Row ) =>
	cells.username?.querySelector< HTMLImageElement >( 'img' );

/** The name of a user. The classic list only has it next to the username. */
export function UserName( { item }: { item: Row } ) {
	const login = getText( item.cells.username?.querySelector( 'strong' ) );
	const name = getText( item.cells.name );
	const hasName = item.cells.name?.querySelector( '[aria-hidden]' ) === null;
	return hasName && name !== login ? (
		<span className={ styles.lines }>
			{ name }
			<span className={ styles.detail }>{ login }</span>
		</span>
	) : (
		<>{ login }</>
	);
}

/**
 * Returns the fields that show different from the columns of the classic list.
 *
 * @param table  The list table.
 * @param screen The screen.
 * @return The fields.
 */
export function getUserFields(
	table: ListTable,
	screen: AdminScreen
): Field< Row >[] {
	const plain = { enableSorting: false, filterBy: false as const };
	const fields: Field< Row >[] = [];
	// Avatars can be off.
	if ( table.rows.some( getAvatar ) ) {
		fields.push( {
			...plain,
			id: 'avatar',
			label: __( 'Avatar' ),
			render: ( { item } ) => {
				const image = getAvatar( item );
				return image ? <img src={ image.src } alt="" /> : null;
			},
		} );
	}
	const registered = table.columns.find( ( { id } ) => id === 'registered' );
	if ( registered && screen.data.items ) {
		fields.push( {
			...plain,
			id: 'registered',
			label: registered.label,
			enableSorting: true,
			// The classic list has the time as well.
			render: ( { item } ) => {
				const { username, registered: date } = item.cells;
				const user = screen.data.items?.[
					getText( username?.querySelector( 'strong a' ) )
				] as NetworkUserData | undefined;
				return (
					<span title={ getText( date ) }>
						{ user?.registered ?? getText( date ) }
					</span>
				);
			},
		} );
	}
	return fields;
}
