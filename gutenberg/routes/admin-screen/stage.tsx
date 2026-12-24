import { useMemo } from '@wordpress/element';
import { privateApis as routePrivateApis } from '@wordpress/route';
import { unlock } from '@wordpress/routes-lock-unlock';
import { ContentScreen } from './content-screen';
import { FormScreen } from './form-screen';
import { getListConfig } from './list-config';
import { ListScreen } from './list-screen';
import { parseListTable, type ListTable } from './list-table';
import { parseForm, type ParsedForm } from './parse-form';
import { ThemesScreen } from './screens/themes';
import { Tools } from './screens/tools';
import type { AdminScreen } from './types';
import './style.scss';

const { useMatches } = unlock( routePrivateApis );

interface Parsed {
	table?: ListTable;
	form?: ParsedForm;
}

/** What is in each screen. Reading a list moves its cells, so it happens once. */
const parsedScreens = new WeakMap< AdminScreen, Parsed >();

/** Screens with a form, but more important content. */
const CONTENT_FILES = [ 'my-sites.php' ];

function getLayout( { data }: AdminScreen ) {
	return Array.isArray( data.form ) ? undefined : data.form;
}

function parse( screen: AdminScreen ): Parsed {
	let parsed = parsedScreens.get( screen );
	if ( ! parsed ) {
		const table = parseListTable( screen.content );
		if ( table ) {
			getListConfig( screen ).prepare?.( table, screen );
		}
		const layout = getLayout( screen );
		const form = screen.content.querySelector< HTMLFormElement >(
			layout?.form ?? 'form:has(.form-table)'
		);
		parsed = {
			table,
			form:
				! table && form && ! CONTENT_FILES.includes( screen.data.file )
					? parseForm( form, layout )
					: undefined,
		};
		parsedScreens.set( screen, parsed );
	}
	return parsed;
}

/**
 * Shows a screen of the admin that the server renders: a list table as DataViews,
 * a form as DataForm, and anything else as it is.
 */
function Stage() {
	const matches = useMatches();
	const screen: AdminScreen =
		matches[ matches.length - 1 ].loaderData.adminScreen;
	const { table, form } = useMemo( () => parse( screen ), [ screen ] );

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
			<FormScreen key={ screen.name } screen={ screen } parsed={ form } />
		);
	}
	return (
		<ContentScreen key={ screen.name } screen={ screen }>
			{ screen.data.file === 'tools.php' && <Tools screen={ screen } /> }
		</ContentScreen>
	);
}

export const stage = Stage;
