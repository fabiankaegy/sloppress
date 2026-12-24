'use client';

import { Button as WCButton } from '@wordpress/components';
import type { Field, View } from '@wordpress/dataviews';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { AdminScreen, useAdminScreen } from '@wordpress/routes-admin-app';
import { AdminList } from '@wordpress/routes-admin-app/list';
import { InputControl } from '@wordpress/ui';
// eslint-disable-next-line @typescript-eslint/no-restricted-imports -- `@wordpress/element` does not have it yet.
import { useOptimistic } from 'react';
import type { ExampleData, Note } from './types';

const fields: Field< Note >[] = [
	{ id: 'text', label: __( 'Note' ), enableHiding: false },
];

/**
 * This part renders on the server, and React continues with it in the browser.
 *
 * @param props
 * @param props.screen          The data of the screen. It is new after each change.
 * @param props.serverFunctions The functions of `actions.ts`.
 */
export function ExampleScreen( {
	screen,
	serverFunctions: { addNote, removeNote },
}: {
	screen: ExampleData;
	serverFunctions: typeof import( './actions' );
} ) {
	const admin = useAdminScreen( screen );
	const { nonce } = screen;
	const [ text, setText ] = useState( '' );
	const [ view, setView ] = useState< View >( {
		type: 'table',
		titleField: 'text',
	} );

	// Without the notes that the server is still removing. When it can not remove one,
	// that note is back, because this only lasts as long as the change.
	const [ notes, hideNote ] = useOptimistic(
		screen.notes,
		( current, id: string ) => current.filter( ( note ) => note.id !== id )
	);

	return (
		<AdminScreen admin={ admin }>
			<form
				className="admin-app__example-form"
				onSubmit={ ( event ) => {
					event.preventDefault();
					admin.change( async () => {
						await addNote( nonce, text );
						// Unless there is already something else.
						setText( ( current ) =>
							current === text ? '' : current
						);
						return __( 'Note added.' );
					} );
				} }
			>
				<InputControl
					label={ __( 'New note' ) }
					value={ text }
					onValueChange={ setText }
					required
				/>
				<WCButton
					variant="primary"
					type="submit"
					__next40pxDefaultSize
					isBusy={ admin.isChanging }
				>
					{ __( 'Add' ) }
				</WCButton>
			</form>
			<AdminList
				data={ notes }
				fields={ fields }
				view={ view }
				onChangeView={ setView }
				actions={ [
					{
						id: 'remove',
						label: __( 'Remove' ),
						isPrimary: true,
						callback: ( [ { id } ] ) =>
							admin.change( async () => {
								hideNote( id );
								await removeNote( nonce, id );
							}, __( 'The note could not be removed.' ) ),
					},
				] }
				paginationInfo={ { totalItems: notes.length, totalPages: 1 } }
				defaultLayouts={ { table: {} } }
				getItemId={ ( { id } ) => id }
				search={ false }
				emptyTitle={ __( 'No notes yet' ) }
			/>
		</AdminScreen>
	);
}
