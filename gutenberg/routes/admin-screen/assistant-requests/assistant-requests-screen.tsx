import {
	filterSortAndPaginate,
	type Action,
	type Field,
	type View,
} from '@wordpress/dataviews';
import { useEffect, useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { AdminScreen, useAdminScreen } from '@wordpress/routes-admin-app';
import {
	AdminList,
	getItemCount,
	type ItemWords,
} from '@wordpress/routes-admin-app/list';
import {
	deleteConversation,
	exportConversations,
	getConversations,
	type ConversationSummary,
} from '@wordpress/runs';
import { ConfirmDialog } from '../confirm-dialog';
import { getDeleteQuestion } from '../questions';
import type { AssistantRequestsData } from './types';

const getWords = (): ItemWords => [
	/* translators: %s: Number of requests to an assistant. */
	__( '%s request' ),
	/* translators: %s: Number of requests to an assistant. */
	__( '%s requests' ),
];

const getId = ( { id }: ConversationSummary ) => id;

/**
 * Says what is different about a request. Most of them are done, and that is no news.
 *
 * @param request
 * @param request.question
 * @param request.state
 */
function getStatus( { question, state }: ConversationSummary ) {
	if ( question ) {
		return __( 'Needs you' );
	}
	switch ( state ) {
		case 'completed':
			return '';
		case 'failed':
			return __( 'Did not work' );
		case 'stopped':
			return __( 'Stopped' );
	}
	return __( 'In progress' );
}

function getDate( { changed }: ConversationSummary ) {
	const date = new Date( changed * 1000 );
	const locale = document.documentElement.lang || undefined;
	return date.toDateString() === new Date().toDateString()
		? date.toLocaleTimeString( locale, { timeStyle: 'short' } )
		: date.toLocaleDateString( locale, { dateStyle: 'medium' } );
}

const DetailsField = ( { item }: { item: ConversationSummary } ) => (
	<>
		{ [ getStatus( item ), getDate( item ) ]
			.filter( Boolean )
			.join( ' · ' ) }
	</>
);

/**
 * Opens a request in the panel of the assistant, which is not a part of the app. See `assistant.js`.
 *
 * @param id ID of the conversation, or an empty string for a new one.
 */
const show = ( id: string ) =>
	document.dispatchEvent(
		new window.CustomEvent( 'wp-assistant-show', { detail: { id } } )
	);

/** Saves all requests as a file, so that they do not depend on this site. */
async function download() {
	const url = window.URL.createObjectURL(
		new window.Blob( [ await exportConversations() ], {
			type: 'text/plain;charset=utf-8',
		} )
	);
	const link = document.createElement( 'a' );
	link.href = url;
	link.download = 'requests.txt';
	link.click();
	window.URL.revokeObjectURL( url );
}

/**
 * Everything that somebody has asked the assistant. The text of one is in its panel, which is as wide as the rest of the
 * page here.
 *
 * @param props
 * @param props.screen What `wp_admin_app_get_assistant_requests_screen()` returned.
 */
export function AssistantRequestsScreen( {
	screen,
}: {
	screen: AssistantRequestsData;
} ) {
	const admin = useAdminScreen( screen );
	const [ requests, setRequests ] = useState( screen.requests );
	const [ open, setOpen ] = useState( '' );
	const [ asked, setAsked ] = useState< ConversationSummary | null >( null );
	const [ view, setView ] = useState< View >( {
		type: 'list',
		titleField: 'title',
		fields: [ 'details' ],
		perPage: 50,
		page: 1,
	} );
	const fields = useMemo(
		(): Field< ConversationSummary >[] => [
			{
				id: 'title',
				label: __( 'Request' ),
				enableGlobalSearch: true,
				filterBy: false,
			},
			{
				id: 'details',
				label: __( 'Status' ),
				filterBy: false,
				render: DetailsField,
			},
		],
		[]
	);

	useEffect( () => {
		// The panel says what is open in it, and when that is different.
		const onChange = ( { detail }: any ) => {
			setOpen( detail.id );
			getConversations().then(
				( newest ) => {
					const ids = new Set( newest.map( getId ) );
					setRequests( ( old ) => [
						...newest,
						...old.filter( ( { id } ) => ! ids.has( id ) ),
					] );
				},
				// The list is only a little older then.
				() => {}
			);
		};
		document.addEventListener( 'wp-assistant-changed', onChange );
		return () =>
			document.removeEventListener( 'wp-assistant-changed', onChange );
	}, [] );

	const { data: shown, paginationInfo } = useMemo(
		() => filterSortAndPaginate( requests, view, fields ),
		[ requests, view, fields ]
	);

	const remove = ( request: ConversationSummary ) =>
		admin.change( async () => {
			setRequests( ( all ) =>
				all.filter( ( { id } ) => id !== request.id )
			);
			try {
				await deleteConversation( request.id );
			} catch ( error ) {
				setRequests( ( all ) =>
					[ ...all, request ].sort(
						( a, b ) => b.changed - a.changed
					)
				);
				throw error;
			}
			if ( request.id === open ) {
				show( '' );
			}
			return __( 'Request deleted.' );
		}, __( 'The request could not be deleted.' ) );

	const actions: Action< ConversationSummary >[] = [
		{
			id: 'delete',
			label: __( 'Delete' ),
			callback: ( [ request ] ) => setAsked( request ),
		},
	];

	return (
		<AdminScreen
			admin={ admin }
			count={
				requests.length
					? getItemCount( shown.length, requests.length, getWords() )
					: undefined
			}
			actions={
				requests.length
					? [
							{
								id: 'download',
								label: __( 'Download all' ),
								onClick: () =>
									admin.change(
										download,
										__(
											'The requests could not be downloaded.'
										)
									),
							},
						]
					: []
			}
		>
			<div className="admin-app__list">
				<AdminList
					data={ shown }
					fields={ fields }
					view={ view }
					onChangeView={ setView }
					actions={ actions }
					paginationInfo={ paginationInfo }
					defaultLayouts={ { list: {} } }
					getItemId={ getId }
					selection={ open ? [ open ] : [] }
					onChangeSelection={ ( [ id ] ) => id && show( id ) }
					searchLabel={ __( 'Search requests' ) }
					itemWords={ getWords() }
					emptyTitle={
						requests.length ? undefined : __( 'No requests yet' )
					}
					emptyText={
						screen.canAsk
							? __(
									'What you ask the assistant stays here until you delete it. Other people on this site can not read it.'
								)
							: __( 'No AI is connected to this site.' )
					}
				/>
			</div>
			{ asked && (
				<ConfirmDialog
					title={ getDeleteQuestion( [ asked.title ] ) }
					label={ __( 'Delete' ) }
					text={ __(
						'The words are gone for good. What the assistant has changed on the site stays.'
					) }
					isDestructive
					onConfirm={ () => remove( asked ) }
					onClose={ () => setAsked( null ) }
				/>
			) }
		</AdminScreen>
	);
}
