import { useMemo } from '@wordpress/element';
import { privateApis as routePrivateApis } from '@wordpress/route';
import { unlock } from '@wordpress/routes-lock-unlock';
import { ContentScreen } from './content-screen';
import { FormScreen } from './form-screen';
import { ListScreen } from './list-screen';
import { parseScreen } from './parse-screen';
import { TermList } from './screens/term-list';
import { ThemesScreen } from './screens/themes';
import { Tools } from './screens/tools';
import type { AdminScreen } from './types';
import './style.scss';

const { useMatches } = unlock( routePrivateApis );

/**
 * Shows a screen of the admin that the server renders: a list table as DataViews,
 * a form as DataForm, and anything else as it is.
 */
function Stage() {
	const matches = useMatches();
	const screen: AdminScreen =
		matches[ matches.length - 1 ].loaderData.adminScreen;
	const { table, form } = useMemo( () => parseScreen( screen ), [ screen ] );

	if ( table ) {
		return (
			<ListScreen
				key={ `${ screen.data.file }${
					new URLSearchParams( screen.name.split( '?' )[ 1 ] ).get(
						'taxonomy'
					) ?? ''
				}` }
				screen={ screen }
				table={ table }
			/>
		);
	}
	if ( screen.data.file === 'themes.php' ) {
		return <ThemesScreen screen={ screen } />;
	}
	if ( form ) {
		return (
			<>
				{ screen.data.file === 'term.php' && (
					<TermList screen={ screen } />
				) }
				<FormScreen
					key={ screen.name }
					screen={ screen }
					parsed={ form }
				/>
			</>
		);
	}
	return (
		<ContentScreen key={ screen.name } screen={ screen }>
			{ screen.data.file === 'tools.php' && <Tools screen={ screen } /> }
		</ContentScreen>
	);
}

export const stage = Stage;
