import { privateApis as routePrivateApis } from '@wordpress/route';
import { unlock } from '../../lock-unlock';
import styles from './screen-progress.module.scss';

const { useRouterState } = unlock( routePrivateApis );

/**
 * Shows that a screen is loading, while the last one is still there. The screen
 * reader hears its title when it opens.
 */
export default function ScreenProgress() {
	const isLoading = useRouterState( {
		select: ( state: { isLoading: boolean } ) => state.isLoading,
	} );
	return isLoading ? <div className={ styles.progress } /> : null;
}
