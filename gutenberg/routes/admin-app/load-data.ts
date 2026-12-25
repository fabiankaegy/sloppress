import { HEADER } from './navigation';
import { fetchAdmin } from './requests';
import type { AppData } from './router';
import { parseScreen, readScreen } from './screen-document';

/**
 * Requests the data of another screen, without opening it. For a list next to the form of one of its items.
 *
 * @param url The URL of the screen.
 * @return The data, or undefined when the app does not have the screen.
 */
export async function loadData( url: string ): Promise< AppData | undefined > {
	const response = await fetchAdmin( url, { headers: { [ HEADER ]: '1' } } );
	return readScreen( parseScreen( await response.text() ) )?.data;
}
