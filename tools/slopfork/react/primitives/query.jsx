/** `Query` in the editor: the inner blocks show the first post, and previews of them the others. */

import { memo, use, useState } from 'react';
import { BlockContextProvider, store as blockEditorStore, useBlockEditContext, __experimentalUseBlockPreview as useBlockPreview } from '@wordpress/block-editor';
import { Spinner } from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { decodeEntities } from '@wordpress/html-entities';
import { __ } from '@wordpress/i18n';
import { Block, useValue } from './block';

/** Returns the same posts as `build_query_vars_from_query_block()` in PHP. */
function usePosts( { postType = 'post', perPage = 5, offset = 0, order = 'desc', orderBy = 'date', author, search, categoryIds, tagIds, exclude } ) {
	const query = JSON.stringify( { per_page: perPage, offset, order, orderby: orderBy, author, search: search || undefined, categories: categoryIds?.length ? categoryIds : undefined, tags: tagIds?.length ? tagIds : undefined, exclude, status: 'publish' } );
	return useSelect( ( select ) => select( coreStore ).getEntityRecords( 'postType', postType, JSON.parse( query ) ), [ postType, query ] );
}

const Preview = memo( function Preview( { blocks, onSelect } ) {
	const props = useBlockPreview( { blocks } );
	return (
		<div
			{ ...props }
			tabIndex={ 0 }
			role="button"
			aria-label={ __( 'Edit the blocks of this post' ) }
			onClick={ onSelect }
			onKeyDown={ ( event ) => {
				if ( event.key === 'Enter' || event.key === ' ' ) {
					event.preventDefault();
					onSelect();
				}
			} }
		/>
	);
} );

export function Query( { attribute, value, children: render } ) {
	const [ query ] = useValue( { attribute, value } );
	const posts = usePosts( query ?? {} );
	const { children } = use( Block );
	const { clientId } = useBlockEditContext();
	const blocks = useSelect( ( select ) => select( blockEditorStore ).getBlocks( clientId ), [ clientId ] );
	const [ selected, setSelected ] = useState();
	if ( ! posts ) {
		return <Spinner />;
	}
	if ( ! posts.length ) {
		return <p>{ __( 'No posts found.' ) }</p>;
	}
	const active = posts.some( ( { id } ) => id === selected ) ? selected : posts[ 0 ].id;
	return posts.map( ( post ) => (
		<BlockContextProvider key={ post.id } value={ { postId: post.id, postType: post.type } }>
			{ render( { id: post.id, type: post.type, title: decodeEntities( post.title?.rendered ?? '' ), url: post.link, date: post.date }, post.id === active ? children : <Preview blocks={ blocks } onSelect={ () => setSelected( post.id ) } /> ) }
		</BlockContextProvider>
	) );
}
