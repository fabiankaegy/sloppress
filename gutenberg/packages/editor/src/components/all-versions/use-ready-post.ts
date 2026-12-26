import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { useEffect, useState } from '@wordpress/element';
import type { PostContent } from './get-versions';

/** A picture that takes longer comes later. */
const LONGEST = 3000;

/**
 * Loads the data and the picture of a post before they show, with the requests that the blocks make.
 *
 * @param post The post.
 * @return Whether all of it is there, and the address of the picture.
 */
function usePostData( post?: PostContent ) {
	const { id, postType } = post ?? {};
	return useSelect(
		( select ) => {
			if ( ! id ) {
				return { hasData: false, picture: undefined };
			}
			const { getEntityRecord, hasFinishedResolution } =
				select( coreStore );
			const record = getEntityRecord( 'postType', postType!, id ) as
				{ featured_media?: number } | undefined;
			const args = [
				'postType',
				'attachment',
				record?.featured_media,
				{ context: 'view' },
			] as const;
			const media = record?.featured_media
				? ( getEntityRecord(
						args[ 0 ],
						args[ 1 ],
						args[ 2 ]!,
						args[ 3 ]
					) as { source_url?: string } | undefined )
				: undefined;
			return {
				hasData:
					!! record &&
					( ! record.featured_media ||
						!! media ||
						hasFinishedResolution( 'getEntityRecord', [
							...args,
						] ) ),
				picture: media?.source_url,
			};
		},
		[ id, postType ]
	);
}

/**
 * Returns a post once everything of it is loaded, and the one before until then. So a version never
 * has an empty place for a picture.
 *
 * @param post  The post.
 * @param after The post that people most likely want to see next.
 * @return The post to show.
 */
export default function useReadyPost< Post extends PostContent >(
	post: Post | undefined,
	after: Post | undefined
) {
	const [ ready, setReady ] = useState< Post >();
	const { hasData, picture } = usePostData( post );
	const { picture: nextPicture } = usePostData( after );
	useEffect( () => {
		if ( ! post ) {
			return;
		}
		let isCurrent = true;
		const show = () => {
			if ( isCurrent ) {
				setReady( post );
			}
		};
		const timeout = window.setTimeout( show, LONGEST );
		if ( hasData ) {
			const image = new window.Image();
			image.src = picture ?? '';
			( picture ? image.decode() : Promise.resolve() ).then( show, show );
		}
		return () => {
			isCurrent = false;
			window.clearTimeout( timeout );
		};
	}, [ post, hasData, picture ] );
	useEffect( () => {
		if ( nextPicture ) {
			new window.Image().src = nextPicture;
		}
	}, [ nextPicture ] );
	return ready;
}
