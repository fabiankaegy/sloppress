import { get_post_meta } from 'wordpress';
import { like } from './actions';
import { LikesButton } from './button';

/** This component only runs in PHP. */
export default function Likes( { blockProps, context } ) {
	const likes = Number( get_post_meta( context.postId, 'react_demo_likes', true ) || 0 );
	return <LikesButton { ...blockProps } likes={ likes } action={ like.bind( null, context.postId ) } />;
}
