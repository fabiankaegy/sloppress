import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';

/** What plugins add to one post. Both hold markup, keyed by name. */
export interface Row {
	cells: Record< string, string >;
	actions: Record< string, string >;
}

/** The names of terms, keyed by the REST base of their taxonomy, and by ID. */
export type TermNames = Record< string, Record< number, string > >;

/** The parts of the classic screen that the REST API does not have. */
export interface ScreenData {
	postType: string;
	userId: number;
	/** The columns of plugins, and the comments column. */
	columns: { id: string; label: string; isHidden: boolean }[];
	/** Whether a plugin changes the row actions. */
	hasRowActions: boolean;
	/** The bulk actions of plugins. */
	bulkActions: { id: string; label: string }[];
	bulkUrl: string;
	newUrl: string;
	classicUrl: string;
	/** Whether a plugin adds filters above the classic list. */
	hasFilters: boolean;
	/** The scripts and styles of plugins on the screen, with their data. */
	assets: string[];
	/** What plugins add to the posts that the screen shows first. */
	rows: Record< string, Row >;
	/** The names of the terms of these posts. */
	terms: TermNames;
	/** The admin notices of the screen. */
	notices: HTMLElement;
	/** Whether the screen needs a script or a style that this page does not have. */
	needsPageLoad: boolean;
}

type ScreenResponse = Omit< ScreenData, 'notices' | 'needsPageLoad' > & {
	notices: string;
	preload: Record< string, unknown >;
};

const requests = new Map< string, Promise< ScreenData > >();
let pageAssets: Set< string > | undefined;

/**
 * Takes the notices out of the page, to show them in the app.
 *
 * They are above the screen's heading, or below it once `common.js` moved them.
 * The marker that scripts add new notices after moves with them.
 */
function takeNotices(): HTMLElement {
	const notices = document.createElement( 'div' );
	const wrap = document.querySelector( '#wpbody-content > .wrap' );
	const marker = wrap?.querySelector( ':scope > .wp-header-end' );
	if ( marker ) {
		notices.append( marker );
	}
	let element = wrap?.previousElementSibling;
	while ( element ) {
		const previous = element.previousElementSibling;
		if ( ! element.matches( '#screen-meta, #screen-meta-links' ) ) {
			marker?.after( element );
		}
		element = previous;
	}
	wrap?.querySelectorAll( ':scope > :is(.notice, .updated, .error)' ).forEach(
		( notice ) => notices.append( notice )
	);
	return notices;
}

function readPage(): ScreenData | undefined {
	const data = document.getElementById( 'wp-admin-app-screen' )?.textContent;
	return data
		? {
				...JSON.parse( data ),
				notices: takeNotices(),
				needsPageLoad: false,
			}
		: undefined;
}

async function requestScreen( postType: string ): Promise< ScreenData > {
	const { preload, notices, ...data } = await apiFetch< ScreenResponse >( {
		url: addQueryArgs( 'edit.php', {
			post_type: postType,
			admin_app: 'screen',
		} ),
	} );
	apiFetch.use( apiFetch.createPreloadingMiddleware( preload ) );

	const element = document.createElement( 'div' );
	element.innerHTML = notices;
	return {
		...data,
		notices: element,
		needsPageLoad: data.assets.some(
			( asset ) => ! pageAssets?.has( asset )
		),
	};
}

/**
 * Loads the data of a post type's screen: from the page when it was loaded for
 * this screen, or else from the server.
 *
 * @param postType The post type.
 * @return The data of the screen.
 */
export function loadScreen( postType: string ): Promise< ScreenData > {
	if ( ! pageAssets ) {
		const page = readPage();
		pageAssets = new Set( page?.assets );
		if ( page ) {
			requests.set( page.postType, Promise.resolve( page ) );
		}
	}

	let request = requests.get( postType );
	if ( ! request ) {
		request = requestScreen( postType );
		requests.set( postType, request );
		// Lets the next navigation try again.
		request.catch( () => requests.delete( postType ) );
	}
	return request;
}

/**
 * Requests what plugins add to the given posts.
 *
 * @param postType The post type.
 * @param ids      The IDs of the posts.
 * @return The rows, keyed by post ID.
 */
export function fetchRows(
	postType: string,
	ids: number[]
): Promise< Record< string, Row > > {
	return apiFetch( {
		url: addQueryArgs( 'edit.php', {
			post_type: postType,
			admin_app: 'rows',
			ids: ids.join( ',' ),
		} ),
	} );
}
