import * as serverFunctions from './actions';
import { CollectionScreen } from './collection-screen';
import { LibraryScreen } from './library-screen';
import type { FontsData } from './types';

/**
 * The fonts of the site, at `font-library.php`. This part runs on the server only.
 *
 * @param props
 * @param props.screen What `wp_admin_app_get_fonts_screen()` returned.
 */
export function Fonts( { screen }: { screen: FontsData } ) {
	if ( screen.collection ) {
		return (
			<CollectionScreen
				key={ screen.collection.slug }
				screen={ screen }
				collection={ screen.collection }
				serverFunctions={ { ...serverFunctions } }
			/>
		);
	}
	return (
		<LibraryScreen
			screen={ screen }
			serverFunctions={ { ...serverFunctions } }
		/>
	);
}
