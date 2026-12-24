import type { RenderModalProps } from '@wordpress/dataviews';
import { SearchControl as WCSearchControl } from '@wordpress/components';
import { useDebounce } from '@wordpress/compose';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { RadioGroupControl, Spinner, Stack, Text } from '@wordpress/ui';
import { submitBulk, useRun } from '../admin-screen/actions';
import { getText } from '../admin-screen/dom';
import type { ListTable, Row } from '../admin-screen/list-table';
import { ModalActions } from '../admin-screen/modal-actions';
import type { AdminScreen } from '../admin-screen/types';
import { requestAjax } from './ajax';
import styles from './style.module.css';

interface Option {
	value: string;
	label: string;
	description: string;
}

/**
 * Searches in the posts of all types, as the dialog of the classic list does.
 *
 * @param search What to search for.
 * @return The posts.
 */
async function findPosts( search: string ): Promise< Option[] > {
	const nonce = document.querySelector< HTMLInputElement >(
		'#find-posts [name="_ajax_nonce"]'
	);
	const html = await requestAjax< string >( {
		action: 'find_posts',
		ps: search,
		_ajax_nonce: nonce?.value ?? '',
	} );
	const rows = new DOMParser()
		.parseFromString( html, 'text/html' )
		.querySelectorAll( 'tr.found-posts' );
	return Array.from( rows, ( row ) => {
		const [ , title, type, date, status ] = Array.from(
			row.querySelectorAll( 'td' ),
			( cell ) => getText( cell )
		);
		return {
			value: row.querySelector( 'input' )?.value ?? '',
			label: title,
			description: [ type, status, date ].filter( Boolean ).join( ' · ' ),
		};
	} );
}

/**
 * Asks for the post that files belong to.
 *
 * @param props
 * @param props.items      The files.
 * @param props.closeModal Closes the dialog.
 * @param props.table      The list table.
 * @param props.screen     The screen.
 */
export function AttachModal( {
	items,
	closeModal,
	table,
	screen,
}: RenderModalProps< Row > & { table: ListTable; screen: AdminScreen } ) {
	const [ input, setInput ] = useState( '' );
	const [ search, setSearch ] = useState( '' );
	const setSearchLater = useDebounce( setSearch, 250 );
	const [ options, setOptions ] = useState< Option[] >();
	const [ postId, setPostId ] = useState( '' );
	const { run, isBusy } = useRun( closeModal );

	useEffect( () => {
		let isCurrent = true;
		void findPosts( search )
			// WordPress answers with an error when it finds nothing.
			.catch( () => [] )
			.then( ( posts ) => {
				if ( isCurrent ) {
					setOptions( posts );
				}
			} );
		return () => {
			isCurrent = false;
		};
	}, [ search ] );

	let results = <Spinner />;
	if ( options?.length ) {
		results = (
			<RadioGroupControl
				label={ __( 'Posts' ) }
				hideLabelFromVision
				items={ options }
				value={ postId }
				onValueChange={ setPostId }
			/>
		);
	} else if ( options ) {
		results = <Text>{ __( 'No posts found.' ) }</Text>;
	}

	return (
		<Stack direction="column" gap="lg">
			<WCSearchControl
				label={ __( 'Search posts' ) }
				value={ input }
				onChange={ ( value ) => {
					setInput( value );
					setSearchLater( value );
				} }
			/>
			<div className={ styles[ 'post-results' ] }>{ results }</div>
			<ModalActions
				label={ __( 'Attach' ) }
				isBusy={ isBusy }
				isDisabled={
					! options?.some( ( { value } ) => value === postId )
				}
				onCancel={ closeModal }
				onConfirm={ () =>
					run( () =>
						submitBulk( table, screen, items, {
							action: 'attach',
							found_post_id: postId,
						} )
					)
				}
			/>
		</Stack>
	);
}
