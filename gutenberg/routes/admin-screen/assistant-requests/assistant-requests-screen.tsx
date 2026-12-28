import {
	filterSortAndPaginate,
	type Action,
	type Field,
	type View,
} from '@wordpress/dataviews';
import {
	createContext,
	useContext,
	useEffect,
	useMemo,
	useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	AdminScreen,
	callFunction,
	useAdminScreen,
} from '@wordpress/routes-admin-app';
import {
	AdminList,
	getItemCount,
	type ItemWords,
} from '@wordpress/routes-admin-app/list';
import { deleteConversation, exportConversations } from '@wordpress/runs';
import { ConfirmDialog } from '../confirm-dialog';
import { getDeleteQuestion } from '../questions';
import type { AssistantRequest, AssistantRequestsData } from './types';

const getWords = (): ItemWords => [
	/* translators: %s: Number of requests to an assistant. */
	__( '%s request' ),
	/* translators: %s: Number of requests to an assistant. */
	__( '%s requests' ),
];

const getId = ( { id }: AssistantRequest ) => id;

/** From this number on, the days are headings. */
const MIN_REQUESTS_FOR_DAYS = 10;

/**
 * Says what is different about a request. Most of them are done, and that is no news.
 *
 * @param request
 * @param request.question
 * @param request.state
 * @param request.decide
 * @param request.done
 * @param request.total
 */
function getStatus( {
	question,
	state,
	decide,
	done,
	total,
}: AssistantRequest ) {
	if ( question ) {
		return __( 'Question' );
	}
	if ( state === 'queued' || state === 'running' ) {
		return total
			? sprintf(
					/* translators: 1: Number of things that are done. 2: Number of all things. */
					__( '%1$s of %2$s' ),
					( done ?? 0 ).toLocaleString(),
					total.toLocaleString()
				)
			: __( 'In progress' );
	}
	if ( decide ) {
		return sprintf(
			/* translators: %d: Number of suggestions that wait for a decision. */
			__( '%d to decide' ),
			decide
		);
	}
	if ( state === 'failed' ) {
		return __( 'Did not work' );
	}
	return state === 'stopped' ? __( 'Stopped' ) : '';
}

const getLocale = () => document.documentElement.lang || undefined;
const isToday = ( date: Date ) =>
	date.toDateString() === new Date().toDateString();

function getDay( { changed }: AssistantRequest ) {
	const date = new Date( changed * 1000 );
	return isToday( date )
		? __( 'Today' )
		: date.toLocaleDateString( getLocale(), { dateStyle: 'long' } );
}

/**
 * Returns when somebody last said something.
 *
 * @param request
 * @param request.changed
 * @param hasDay          Whether the day is above it.
 */
function getTime( { changed }: AssistantRequest, hasDay: boolean ) {
	const date = new Date( changed * 1000 );
	return hasDay || isToday( date )
		? date.toLocaleTimeString( getLocale(), { timeStyle: 'short' } )
		: date.toLocaleDateString( getLocale(), { dateStyle: 'medium' } );
}

/** The pages in the words of a person, such as `[[pages 12 34]]`, are for the assistant. */
const getLastWords = ( { last }: AssistantRequest ) =>
	last.replace( /\s*\[\[[^\]]*(\]\]|…$)/g, '' );

const HasDays = createContext( false );

function DetailsField( { item }: { item: AssistantRequest } ) {
	const hasDays = useContext( HasDays );
	const status = getStatus( item );
	const last = getLastWords( item );
	return (
		// One element, because the list puts a space between several.
		<span>
			{ status && <strong>{ status }</strong> }
			{ status && ' · ' }
			{ last && <bdi>{ last }</bdi> }
			{ last && ' · ' }
			{ getTime( item, hasDays ) }
		</span>
	);
}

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
	const [ asked, setAsked ] = useState< AssistantRequest | null >( null );
	const [ view, setView ] = useState< View >( {
		type: 'list',
		titleField: 'title',
		fields: [ 'details' ],
		perPage: 50,
		page: 1,
	} );
	const fields = useMemo(
		(): Field< AssistantRequest >[] => [
			{
				id: 'title',
				label: __( 'Request' ),
				enableGlobalSearch: true,
				filterBy: false,
				getValue: ( { item } ) =>
					`${ item.title } ${ getLastWords( item ) }`,
				render: ( { item } ) => <>{ item.title }</>,
			},
			{
				id: 'day',
				label: __( 'Day' ),
				filterBy: false,
				// They come in the right order.
				enableSorting: false,
				getValue: ( { item } ) => getDay( item ),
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
			callFunction< AssistantRequest[] >( 'assistant/get-requests' ).then(
				setRequests,
				// The list is only a little older then.
				() => {}
			);
		};
		document.addEventListener( 'wp-assistant-changed', onChange );
		return () =>
			document.removeEventListener( 'wp-assistant-changed', onChange );
	}, [] );

	const hasDays = requests.length >= MIN_REQUESTS_FOR_DAYS;
	const shownView = useMemo(
		(): View => ( {
			...view,
			groupBy: hasDays
				? { field: 'day', direction: 'desc', showLabel: false }
				: undefined,
		} ),
		[ view, hasDays ]
	);
	const { data: shown, paginationInfo } = useMemo(
		() => filterSortAndPaginate( requests, shownView, fields ),
		[ requests, shownView, fields ]
	);

	const remove = ( request: AssistantRequest ) =>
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

	const actions: Action< AssistantRequest >[] = [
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
				<HasDays.Provider value={ hasDays }>
					<AdminList
						data={ shown }
						fields={ fields }
						view={ shownView }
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
							requests.length
								? undefined
								: __( 'No requests yet' )
						}
						emptyText={
							screen.canAsk
								? __(
										'What you ask the assistant stays here until you delete it. Other people on this site can not read it.'
									)
								: __( 'No AI is connected to this site.' )
						}
					/>
				</HasDays.Provider>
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
