import { SearchControl as WCSearchControl } from '@wordpress/components';
import { useDebounce } from '@wordpress/compose';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { postAjaxJson } from '@wordpress/routes-admin-app';
import { RadioGroupControl, Spinner, Text } from '@wordpress/ui';
import { ActionDialog } from '../admin-screen/action-dialog';

interface Option {
	value: string;
	label: string;
	description: string;
}

/**
 * Searches in the posts of all types, as the dialog of the classic list does.
 *
 * @param search What to search for.
 * @param nonce  The nonce.
 * @return The posts.
 */
async function findPosts( search: string, nonce: string ): Promise< Option[] > {
	const html = await postAjaxJson< string >( {
		action: 'find_posts',
		ps: search,
		_ajax_nonce: nonce,
	} );
	const rows = new DOMParser()
		.parseFromString( html, 'text/html' )
		.querySelectorAll( 'tr.found-posts' );
	return Array.from( rows, ( row ) => {
		const [ , title, type, date, status ] = Array.from(
			row.querySelectorAll( 'td' ),
			( { textContent } ) => textContent?.trim() ?? ''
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
 * @param props.nonce      The nonce for the search.
 * @param props.closeModal Closes the dialog.
 * @param props.onConfirm  Gets the ID of the post.
 */
export function AttachDialog( {
	nonce,
	closeModal,
	onConfirm,
}: {
	nonce: string;
	closeModal?: () => void;
	onConfirm: ( postId: string ) => Promise< boolean >;
} ) {
	const [ input, setInput ] = useState( '' );
	const [ search, setSearch ] = useState( '' );
	const setSearchLater = useDebounce( setSearch, 250 );
	const [ options, setOptions ] = useState< Option[] >();
	const [ postId, setPostId ] = useState( '' );

	useEffect( () => {
		let isCurrent = true;
		void findPosts( search, nonce )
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
	}, [ search, nonce ] );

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
		<ActionDialog
			label={ __( 'Attach' ) }
			isDisabled={ ! options?.some( ( { value } ) => value === postId ) }
			closeModal={ closeModal }
			onConfirm={ () => onConfirm( postId ) }
		>
			<WCSearchControl
				label={ __( 'Search posts' ) }
				value={ input }
				onChange={ ( value ) => {
					setInput( value );
					setSearchLater( value );
				} }
			/>
			<div className="admin-app__post-results">{ results }</div>
		</ActionDialog>
	);
}
