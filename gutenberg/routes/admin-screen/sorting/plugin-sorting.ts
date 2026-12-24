import { __ } from '@wordpress/i18n';
import { RequestError } from '@wordpress/routes-admin-app';

/** The parts of a widget of jQuery UI Sortable that tell a script about a move. */
interface Sortable {
	element: [ HTMLElement ];
	currentItem: unknown;
	helper: unknown;
	placeholder: unknown;
	domPosition: { prev: Element | null; parent: Element };
	_trigger: ( type: string, event: null, ui: object ) => void;
}

interface PluginRequest {
	status: number;
	responseText?: string;
	responseJSON?: { success?: boolean; data?: { message?: string } };
	always: ( callback: () => void ) => void;
}

const getJQuery = () => ( window as any ).jQuery;

const getBody = () =>
	document.querySelector< HTMLElement >(
		'.admin-app__server-html .wp-list-table #the-list, .admin-app__server-html .wp-list-table > tbody'
	);

/** Returns what the script of a plugin has added to the classic table, which is still in the page. */
function getSortable(): Sortable | undefined {
	const body = getBody();
	const $ = getJQuery();
	return body && $
		? ( $( body ).data( 'ui-sortable' ) ??
				$( body.closest( 'table' ) ).data( 'ui-sortable' ) )
		: undefined;
}

/** Checks whether the script of the plugin has started. Some only do for a certain order. */
export const canSort = () => !! getSortable();

/**
 * Checks the answer to a request of a plugin. Some do not answer at all when it worked, which
 * WordPress turns into a 0.
 *
 * @param  request              The request.
 * @param  request.status
 * @param  request.responseText
 * @param  request.responseJSON
 * @throws {RequestError} When it did not work.
 */
function checkRequest( { status, responseText, responseJSON }: PluginRequest ) {
	if (
		status < 200 ||
		status > 299 ||
		responseJSON?.success === false ||
		responseText?.trim() === '-1'
	) {
		throw new RequestError( responseJSON?.data?.message );
	}
}

/**
 * Moves a row of the classic table, and tells the script of the plugin about it, as if someone
 * had dragged it. The plugin saves the order with its own request.
 *
 * @param  id       The ID of the row.
 * @param  siblings The IDs of the row and the others that it moves among, in the new order.
 * @param  rows     The IDs of all rows in the new order.
 * @throws {RequestError} When the plugin does not allow it, or could not save it.
 */
export async function moveTableRow(
	id: string,
	siblings: string[],
	rows: string[]
) {
	const $ = getJQuery();
	const sortable = getSortable();
	const body = getBody();
	const elements = new Map(
		Array.from(
			body?.querySelectorAll< HTMLElement >( '[data-admin-app-row]' ) ??
				[],
			( element ) => [ element.dataset.adminAppRow!, element ]
		)
	);
	const item = elements.get( id );
	if ( ! sortable || ! body || ! item ) {
		throw new RequestError(
			__( 'This list can not be sorted in its current order.' )
		);
	}

	const before = Array.from( elements.values() );
	const sort = ( ids: string[] ) =>
		body.append( ...ids.flatMap( ( row ) => elements.get( row ) ?? [] ) );
	const restore = () => body.append( ...before );
	const requests: PluginRequest[] = [];
	const document$ = $( document );
	const onSend = ( _event: unknown, request: PluginRequest ) =>
		requests.push( request );

	// The scripts look at the rows before and after this one, and what is below a row in the
	// tree would be in between.
	if ( siblings.length < rows.length ) {
		elements.forEach( ( element, row ) => {
			if ( ! siblings.includes( row ) ) {
				element.remove();
			}
		} );
	}
	const ui = {
		item: $( item ),
		helper: $( '<tr>' ),
		placeholder: $( '<tr><td></td></tr>' ),
		position: { top: 0, left: 0 },
		originalPosition: { top: 0, left: 0 },
		offset: { top: 0, left: 0 },
		sender: null,
	};
	// This is what `cancel()` needs to put the row back.
	Object.assign( sortable, {
		currentItem: ui.item,
		helper: ui.helper,
		placeholder: ui.placeholder,
		domPosition: {
			prev: item.previousElementSibling,
			parent: item.parentElement,
		},
	} );
	document$.on( 'ajaxSend.admin-app', onSend );
	try {
		sortable._trigger( 'start', null, ui );
		sort( siblings );
		const next = item.nextElementSibling;
		sortable._trigger( 'update', null, ui );
		if ( item.nextElementSibling !== next ) {
			throw new RequestError( __( 'The row can not go there.' ) );
		}
		sortable._trigger( 'stop', null, ui );
		// Some send another one when the first is done.
		for ( let i = 0; i < requests.length; i++ ) {
			await new Promise< void >( ( resolve ) =>
				requests[ i ].always( resolve )
			);
			checkRequest( requests[ i ] );
		}
		sort( rows );
	} catch ( error ) {
		restore();
		throw error;
	} finally {
		document$.off( 'ajaxSend.admin-app', onSend );
		Object.assign( sortable, {
			currentItem: null,
			helper: null,
			placeholder: null,
		} );
	}
}
