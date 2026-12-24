import { getListConfig } from './list-config';
import { parseListTable, type ListTable } from './list-table';
import { parseForm, type ParsedForm } from './parse-form';
import type { AdminScreen } from './types';

interface ParsedScreen {
	table?: ListTable;
	form?: ParsedForm;
}

/** Reading a list moves its cells, so it happens once for each screen. */
const parsedScreens = new WeakMap< AdminScreen, ParsedScreen >();

/** Screens with a form, but more important content. */
const CONTENT_FILES = [ 'my-sites.php' ];

/**
 * Reads what is in the markup of a screen: a list table, a form, or neither.
 *
 * @param screen The screen.
 * @param config What is special about its list.
 * @return The list table or the form.
 */
export function parseScreen(
	screen: AdminScreen,
	config = getListConfig( screen )
): ParsedScreen {
	let parsed = parsedScreens.get( screen );
	if ( ! parsed ) {
		const table = parseListTable( screen.content );
		if ( table ) {
			config.prepare?.( table, screen );
		}
		const { file, form: data } = screen.data;
		const layout = Array.isArray( data ) ? undefined : data;
		const form = screen.content.querySelector< HTMLFormElement >(
			layout?.form ?? 'form:has(.form-table)'
		);
		parsed = {
			table,
			form:
				! table && form && ! CONTENT_FILES.includes( file )
					? parseForm( form, layout )
					: undefined,
		};
		parsedScreens.set( screen, parsed );
	}
	return parsed;
}
