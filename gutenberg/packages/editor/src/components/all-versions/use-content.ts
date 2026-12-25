import {
	store as blocksStore,
	type Block,
	type BlockType,
} from '@wordpress/blocks';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { useMemo, useState } from '@wordpress/element';
import { decodeEntities } from '@wordpress/html-entities';
import { __ } from '@wordpress/i18n';
import type { PostContent, Version } from './get-versions';
import useReadyPost from './use-ready-post';
import { unlock } from '../../lock-unlock';

interface PostRecord {
	id: number;
	title?: { rendered?: string };
	featured_media?: number;
}

/** Enough posts to find a difficult one, with one request. */
const QUERY = {
	per_page: 100,
	status: 'publish',
	_fields: 'id,title,featured_media',
};

const getTitle = ( { title }: PostRecord ) =>
	decodeEntities( title?.rendered ?? '' ) || __( '(no title)' );

/**
 * Returns the posts to show in a component that has data of a post, such as a card. What works
 * with a good example often breaks with the longest title, or without a picture.
 *
 * @param blocks The blocks of the component.
 * @param size   The version with the screen size to show it at.
 */
export default function useContent( blocks: Block[], size: Version ) {
	const [ chosen, setChosen ] = useState< PostContent & { title: string } >();
	const hasPostData = useSelect(
		( select ) => {
			const { getBlockType, getBlockBindingsSource } = unlock(
				select( blocksStore )
			);
			const usesPost = ( type?: { usesContext?: string[] } ) =>
				!! type?.usesContext?.includes( 'postId' );
			// An image also knows the post, but has content of its own.
			const hasOwnContent = ( type?: BlockType ) =>
				Object.values( type?.attributes ?? {} ).some(
					( attribute ) => 'source' in attribute
				);
			const isFromPost = ( {
				name,
				attributes,
				innerBlocks,
			}: Block ): boolean => {
				const type = getBlockType( name );
				// It has posts of its own.
				if ( type?.usesContext?.includes( 'query' ) ) {
					return false;
				}
				const { bindings = {} } = ( attributes.metadata ?? {} ) as {
					bindings?: Record< string, { source: string } >;
				};
				return (
					( usesPost( type ) && ! hasOwnContent( type ) ) ||
					Object.values( bindings ).some( ( { source } ) =>
						usesPost( getBlockBindingsSource( source ) )
					) ||
					innerBlocks.some( isFromPost )
				);
			};
			return blocks.some( isFromPost );
		},
		[ blocks ]
	);
	const postType = chosen?.postType ?? 'post';
	const posts = useSelect(
		( select ) =>
			hasPostData
				? ( select( coreStore ).getEntityRecords(
						'postType',
						postType,
						QUERY
					) as PostRecord[] | null )
				: null,
		[ hasPostData, postType ]
	);

	const data = useMemo( () => {
		const first =
			posts?.find( ( { featured_media: picture } ) => picture ) ??
			posts?.[ 0 ];
		const shown =
			chosen ??
			( first && { id: first.id, postType, title: getTitle( first ) } );
		const longest = posts?.reduce< PostRecord | undefined >(
			( result, post ) =>
				result && getTitle( result ).length >= getTitle( post ).length
					? result
					: post,
			undefined
		);
		const withoutPicture = posts?.find(
			( { featured_media: picture } ) => picture === 0
		);
		const cases: [ string, string, PostRecord | undefined ][] = [
			[ 'longest', __( 'Longest title' ), longest ],
			[ 'no-picture', __( 'No picture' ), withoutPicture ],
		];
		return {
			hasPostData,
			/** The post that someone chose for all versions. */
			content: hasPostData ? shown : undefined,
			choose: setChosen,
			/**
			 * Returns the post before or after the one that shows, if there is one.
			 *
			 * @param step How many posts to go on.
			 */
			getNext: ( step: number ) => {
				const index =
					posts?.findIndex( ( { id } ) => id === shown?.id ) ?? -1;
				const post = index < 0 ? undefined : posts?.[ index + step ];
				return (
					post && { id: post.id, postType, title: getTitle( post ) }
				);
			},
			versions: cases.flatMap( ( [ name, label, post ] ): Version[] =>
				hasPostData && post && post.id !== shown?.id
					? [
							{
								...size,
								key: `content ${ name }`,
								label,
								detail: getTitle( post ),
								icon: undefined,
								content: { id: post.id, postType },
							},
						]
					: []
			),
		};
	}, [ posts, chosen, postType, hasPostData, size ] );
	// The bar has the post that someone chose at once, and the versions as soon as it is loaded.
	const shown = useReadyPost( data.content, data.getNext( 1 ) );
	return { ...data, shown: hasPostData ? shown : undefined };
}
