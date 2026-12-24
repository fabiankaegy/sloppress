import { privateApis as routePrivateApis } from '@wordpress/route';
import { unlock } from '@wordpress/routes-lock-unlock';
import type { AdminScreen } from '../admin-screen/types';
import { EditMedia } from './edit-media';
import { MediaLibrary } from './media-library';
import './style.scss';

const { useMatches } = unlock( routePrivateApis );

/** Shows the media library, or one of its files. */
function Stage() {
	const matches = useMatches();
	const screen: AdminScreen =
		matches[ matches.length - 1 ].loaderData.adminScreen;
	if ( screen.data.file !== 'post.php' ) {
		return <MediaLibrary screen={ screen } />;
	}
	const args = new URLSearchParams( screen.name.split( '?' )[ 1 ] );
	const id = Number( args.get( 'post' ) );
	return <EditMedia key={ id } id={ id } screen={ screen } />;
}

export const stage = Stage;
