import { Button as WCButton } from '@wordpress/components';
import { dateI18n, getSettings } from '@wordpress/date';
import { RawHTML, useEffect, useState } from '@wordpress/element';
import { __, _x, sprintf } from '@wordpress/i18n';
import { fetchAdmin, postAjax } from '@wordpress/routes-admin-app';
import { InputControl, Skeleton, Stack } from '@wordpress/ui';
import type { CommunityEvent, Events, WidgetProps } from '../types';

const getTimeZone = () =>
	Intl.DateTimeFormat().resolvedOptions().timeZone ?? '';

const getDay = ( time: number, timeZone?: string ) =>
	dateI18n( 'Y-m-d', time, timeZone );

function formatEventDate(
	{
		type,
		start_unix_timestamp: start,
		end_unix_timestamp: end,
	}: CommunityEvent,
	timeZone?: string
) {
	const startTime = start * 1000;
	const endTime = ( end || start ) * 1000;
	if ( getDay( startTime, timeZone ) !== getDay( endTime, timeZone ) ) {
		return `${ dateI18n( __( 'M j' ), startTime, timeZone ) } – ${ dateI18n(
			__( 'M j, Y' ),
			endTime,
			timeZone
		) }`;
	}
	const day = dateI18n( __( 'D, M j, Y' ), startTime, timeZone );
	return type === 'wordcamp'
		? day
		: sprintf(
				/* translators: 1: Date, 2: Time. */
				__( '%1$s, %2$s' ),
				day,
				dateI18n( getSettings().formats.time, startTime, timeZone )
			);
}

function EventList( { events }: { events: CommunityEvent[] } ) {
	// The server only knows the time zone of the site.
	const [ timeZone, setTimeZone ] = useState< string >();
	useEffect( () => setTimeZone( getTimeZone() || undefined ), [] );
	return (
		<ul className="admin-app__rows">
			{ events.slice( 0, 3 ).map( ( event ) => (
				<li key={ event.url } className="admin-app__event">
					<div>
						<a href={ event.url } target="_blank" rel="noreferrer">
							{ event.title }
						</a>
						<p>{ event.location.location }</p>
					</div>
					<time>{ formatEventDate( event, timeZone ) }</time>
				</li>
			) ) }
		</ul>
	);
}

/**
 * Asks for the events near someone.
 *
 * @param nonce The nonce.
 * @param city  A city. Otherwise it is the one from before, or the one of the IP address.
 */
async function loadEvents( nonce: string, city = '' ): Promise< Events > {
	const { success, data } = JSON.parse(
		await postAjax( {
			action: 'get-community-events',
			_wpnonce: nonce,
			timezone: getTimeZone(),
			...( city && { location: city } ),
		} )
	);
	if ( ! success ) {
		throw new Error( data?.error );
	}
	return data;
}

function EventsNearby( {
	serverEvents,
	nonce,
}: {
	serverEvents: Events | null;
	nonce: string;
} ) {
	const [ loadedEvents, setLoadedEvents ] = useState< Events >();
	const [ isLoading, setIsLoading ] = useState( false );
	const [ isEditing, setIsEditing ] = useState( false );
	const [ city, setCity ] = useState( '' );
	const [ error, setError ] = useState( '' );
	const events = loadedEvents ?? serverEvents;

	useEffect( () => {
		if ( ! serverEvents ) {
			// Nobody asked for it, so it does not say what went wrong.
			loadEvents( nonce ).then( setLoadedEvents, () =>
				setLoadedEvents( { location: false, events: [] } )
			);
		}
	}, [ serverEvents, nonce ] );

	if ( ! events ) {
		return <Loading />;
	}

	const { location } = events;
	const place = location ? location.description : undefined;
	const search = async ( event: React.FormEvent ) => {
		event.preventDefault();
		if ( ! city.trim() ) {
			return;
		}
		setIsLoading( true );
		setError( '' );
		try {
			const found = await loadEvents( nonce, city.trim() );
			if ( found.error ) {
				setError(
					sprintf(
						/* translators: %s: The name of a city. */
						__(
							'We couldn’t locate %s. Please try another nearby city. For example: Kansas City; Springfield; Portland.'
						),
						city
					)
				);
			} else {
				setLoadedEvents( found );
				setIsEditing( false );
				setCity( '' );
			}
		} catch {
			setError( __( 'An error occurred. Please try again.' ) );
		}
		setIsLoading( false );
	};

	let text: string = __( 'Enter your closest city to find nearby events.' );
	if ( place ) {
		/* translators: %s: The name of a city. */
		text = sprintf( __( 'Attend an upcoming event near %s.' ), place );
	} else if ( location && location.ip ) {
		text = __( 'Attend an upcoming event near you.' );
	}

	return (
		<>
			<Stack
				direction="row"
				gap="sm"
				justify="space-between"
				align="center"
			>
				<p>{ text }</p>
				{ ! isEditing && (
					<WCButton
						className="admin-app__events-location"
						variant="tertiary"
						size="small"
						onClick={ () => setIsEditing( true ) }
					>
						{ place
							? __( 'Change location' )
							: __( 'Select location' ) }
					</WCButton>
				) }
			</Stack>
			{ isEditing && (
				<form className="admin-app__inline-form" onSubmit={ search }>
					<InputControl
						label={ __( 'City' ) }
						placeholder={ __( 'Cincinnati' ) }
						value={ city }
						onValueChange={ setCity }
						// eslint-disable-next-line jsx-a11y/no-autofocus -- It opens when someone clicks the button.
						autoFocus
					/>
					<WCButton
						__next40pxDefaultSize
						variant="secondary"
						type="submit"
						isBusy={ isLoading }
						disabled={ isLoading }
						accessibleWhenDisabled
					>
						{ __( 'Search' ) }
					</WCButton>
					<WCButton
						__next40pxDefaultSize
						variant="tertiary"
						onClick={ () => setIsEditing( false ) }
					>
						{ __( 'Cancel' ) }
					</WCButton>
				</form>
			) }
			{ error && <p role="alert">{ error }</p> }
			{ events.events.length > 0 && (
				<EventList events={ events.events } />
			) }
			{ !! location && ! events.events.length && (
				<p>
					{ __(
						'There are no events scheduled near you at the moment.'
					) }
				</p>
			) }
		</>
	);
}

const Loading = () => (
	<div className="admin-app__loading">
		<span className="screen-reader-text">{ __( 'Loading…' ) }</span>
		<Skeleton />
		<Skeleton />
		<Skeleton />
	</div>
);

/**
 * The news, as WordPress keeps them for the classic widget.
 *
 * @param props
 * @param props.serverNews The markup, when the server had it.
 * @param props.page       The ID of the screen.
 */
function News( {
	serverNews,
	page,
}: {
	serverNews: string | null;
	page: string;
} ) {
	const [ loadedNews, setLoadedNews ] = useState< string >();
	useEffect( () => {
		if ( serverNews !== null ) {
			return;
		}
		const url = `${
			( window as { ajaxurl?: string } ).ajaxurl
		}?action=dashboard-widgets&widget=dashboard_primary&pagenow=${ page }`;
		fetchAdmin( url )
			.then( async ( response ) =>
				setLoadedNews( response.ok ? await response.text() : '' )
			)
			.catch( () => setLoadedNews( '' ) );
	}, [ serverNews, page ] );

	const news = serverNews ?? loadedNews;
	if ( news === undefined ) {
		return <Loading />;
	}
	return news ? (
		<RawHTML className="admin-app__news">{ news }</RawHTML>
	) : (
		<p>{ __( 'The news could not be loaded.' ) }</p>
	);
}

const LINKS = [
	[
		() => __( 'Meetups' ),
		'https://make.wordpress.org/community/meetups-landing-page',
	],
	[ () => __( 'WordCamps' ), 'https://central.wordcamp.org/schedule/' ],
] as const;

/**
 * Events near the user, and the news of WordPress.
 *
 * @param props
 * @param props.data      What the server had already.
 * @param props.dashboard The dashboard.
 */
export function EventsNews( {
	data,
	dashboard,
}: WidgetProps< {
	events: Events | null;
	news: string | null;
	newsUrl: string;
} > ) {
	const { events, news, newsUrl } = data;
	const { nonces, page } = dashboard;
	return (
		<>
			<EventsNearby serverEvents={ events } nonce={ nonces.events } />
			<h3>{ _x( 'News', 'Events and News dashboard widget' ) }</h3>
			<News serverNews={ news } page={ page } />
			<p className="admin-app__links">
				{ [
					...LINKS.map( ( [ getLabel, url ] ) => [
						getLabel(),
						url,
					] ),
					[ __( 'News' ), newsUrl ],
				].map( ( [ label, url ] ) => (
					<a
						key={ url }
						href={ url }
						target="_blank"
						rel="noreferrer"
					>
						{ label }{ ' ' }
						<span className="screen-reader-text">
							{ __( '(opens in a new tab)' ) }
						</span>
					</a>
				) ) }
			</p>
		</>
	);
}
