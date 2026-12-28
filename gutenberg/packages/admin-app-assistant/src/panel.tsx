import { speak } from '@wordpress/a11y';
import {
	createPortal,
	useEffect,
	useMemo,
	useRef,
	useState,
	useSyncExternalStore,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { closeSmall, fullscreen, plus } from '@wordpress/icons';
import { Button, ButtonLink, Icon, IconButton } from '@wordpress/ui';
import {
	describeState,
	isOver,
	type Assistant,
	type AssistantState,
} from './conversation';
import { Context } from './context';
import { Field } from './field';
import { getListedPages } from './markdown';
import { Scroller } from './scroller';
import { Stage } from './stage';
import { TurnView } from './turn';
import type { Context as OpenContext, Settings, Thing } from './types';

/** How many older requests the empty panel has. The page has all of them. */
const MAX_REQUESTS = 5;

/** Longer answers are only announced, and not read out. */
const MAX_SPOKEN = 400;

/**
 * Says what happens, to people who do not see it. The words of an answer come one after another, and a screen reader
 * would never stop. So it hears when the work starts, when a question waits, and the answer when all of it is there.
 *
 * @param state              The state.
 * @param state.conversation What is open.
 * @param state.isOffline    Whether the site can not be reached.
 */
function useAnnouncements( { conversation, isOffline }: AssistantState ) {
	const turn = conversation?.turns.at( -1 );
	const id = turn?.id;
	const isWorking = !! turn && ! isOver( turn.state );
	const questions =
		turn?.items.filter(
			( item ) => item.type === 'question' && item.at === null
		) ?? [];
	const question = questions.at( -1 );
	const message =
		isWorking && question?.type === 'question'
			? question.question.message
			: '';
	const wasWorkingRef = useRef( false );

	useEffect( () => {
		if ( message ) {
			speak( message );
		}
	}, [ message ] );
	useEffect( () => {
		if ( isWorking ) {
			speak( __( 'Working' ) );
		} else if ( wasWorkingRef.current && turn ) {
			const text = turn.items
				.flatMap( ( item ) =>
					item.type === 'text' ? [ item.text ] : []
				)
				.join( ' ' )
				.replace( /\[\[.*?\]\]|[*#`|]/g, ' ' )
				.trim();
			if ( turn.state === 'stopped' ) {
				speak( __( 'Stopped' ) );
			} else if ( turn.state === 'failed' ) {
				speak( turn.error || __( 'Something went wrong. Try again.' ) );
			} else {
				speak(
					text && text.length <= MAX_SPOKEN
						? text
						: __( 'The answer is ready.' )
				);
			}
		}
		wasWorkingRef.current = isWorking;
		// Only when the work starts and ends, and not with each word.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ isWorking ] );
	useEffect( () => {
		wasWorkingRef.current = isWorking;
		// Another conversation is no news.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ conversation?.id, id ] );
	useEffect( () => {
		if ( isOffline ) {
			speak( __( 'The site can’t be reached. The work goes on.' ) );
		}
	}, [ isOffline ] );
}

/**
 * Moves the focus to the field, next to the text of a conversation. On a phone, the keyboard would cover that text.
 *
 * @param field The field.
 */
function focusField( field: HTMLElement | null ) {
	if ( window.matchMedia( '(pointer: fine)' ).matches ) {
		field?.focus( { preventScroll: true } );
	}
}

/** What somebody has asked before. */
function OlderRequests( {
	assistant,
	list,
	pageUrl,
}: {
	assistant: Assistant;
	list: AssistantState[ 'list' ];
	pageUrl: string;
} ) {
	if ( ! list?.length ) {
		return null;
	}
	return (
		<nav className="assistant__list" aria-label={ __( 'Older requests' ) }>
			<h3>{ __( 'Older requests' ) }</h3>
			<ul>
				{ list.slice( 0, MAX_REQUESTS ).map( ( conversation ) => {
					const status = describeState( conversation );
					return (
						<li key={ conversation.id }>
							<button
								type="button"
								onClick={ () =>
									assistant.open( conversation.id )
								}
							>
								<span dir="auto">{ conversation.title }</span>
								{ status && (
									<em>
										{ status.type === 'progress'
											? sprintf(
													/* translators: 1: Number of things that are done. 2: Number of all things. */
													__( '%1$s of %2$s' ),
													status.done.toLocaleString(),
													status.total.toLocaleString()
												)
											: status.text }
									</em>
								) }
							</button>
						</li>
					);
				} ) }
			</ul>
			{ list.length > MAX_REQUESTS && (
				<a href={ pageUrl }>{ __( 'All requests' ) }</a>
			) }
		</nav>
	);
}

/** Questions to start with, for somebody who does not know what it can do. */
function Suggestions( {
	suggestions,
	onAsk,
}: {
	suggestions: string[];
	onAsk: ( text: string ) => void;
} ) {
	return (
		<ul
			className="assistant__suggestions"
			aria-label={ __( 'Suggestions' ) }
		>
			{ suggestions.map( ( text ) => (
				<li key={ text }>
					<button type="button" onClick={ () => onAsk( text ) }>
						<bdi>{ text }</bdi>
					</button>
				</li>
			) ) }
		</ul>
	);
}

/**
 * The assistant next to what is open.
 *
 * @param props
 * @param props.assistant  The conversation.
 * @param props.settings   What the server says about the assistant.
 * @param props.stage      The element for a page next to the text.
 * @param props.isOpen     Whether the panel is open.
 * @param props.getContext Returns what is open on the screen.
 * @param props.onClose    Closes the panel.
 */
export function Panel( {
	assistant,
	settings: { canAsk, pageUrl, suggestions },
	stage,
	isOpen,
	getContext,
	onClose,
}: {
	assistant: Assistant;
	settings: Settings;
	stage: HTMLElement;
	isOpen: boolean;
	getContext: () => OpenContext | null;
	onClose: () => void;
} ) {
	const state = useSyncExternalStore(
		assistant.subscribe,
		assistant.getState
	);
	const { conversation, isLoading, loadError, isOffline, list, added } =
		state;
	const [ thing, setThing ] = useState< Thing | null >( null );
	const inputRef = useRef< HTMLTextAreaElement >( null );
	const openerRef = useRef< Element | null >( null );
	const id = conversation?.id ?? '';
	const isNew = ! conversation && ! isLoading;
	useAnnouncements( state );

	const context = useMemo(
		() => ( {
			references: assistant.references,
			thing,
			open( next: Thing | null ) {
				if ( next ) {
					openerRef.current = stage.ownerDocument.activeElement;
				}
				setThing( next );
				if ( ! next && openerRef.current instanceof HTMLElement ) {
					// To the title that opened it.
					openerRef.current.focus();
				}
			},
			focusField: () => focusField( inputRef.current ),
		} ),
		[ assistant, thing, stage ]
	);

	useEffect( () => {
		if ( ! isOpen ) {
			setThing( null );
			return;
		}
		if ( id ) {
			focusField( inputRef.current );
		} else {
			inputRef.current?.focus( { preventScroll: true } );
		}
	}, [ isOpen, id === '' ] ); // eslint-disable-line react-hooks/exhaustive-deps
	useEffect( () => {
		// On the page with all requests, the panel is large. Next to something else, it has its usual width.
		const { classList } = document.documentElement;
		classList.toggle( 'has-assistant-stage', !! thing );
		return () => classList.remove( 'has-assistant-stage' );
	}, [ thing ] );
	useEffect( () => {
		if ( isOpen && isNew ) {
			void assistant.loadList();
		}
	}, [ isOpen, isNew, assistant ] );
	useEffect( () => {
		// Somebody else can have decided about a change in the meantime.
		const refresh = () =>
			! document.hidden && isOpen && assistant.references.refresh();
		document.addEventListener( 'visibilitychange', refresh );
		return () =>
			document.removeEventListener( 'visibilitychange', refresh );
	}, [ isOpen, assistant ] );

	const field = canAsk ? (
		<Field
			assistant={ assistant }
			state={ state }
			getContext={ getContext }
			inputRef={ inputRef }
		/>
	) : (
		<p className="assistant__no-ai">
			{ __(
				'No AI is connected to this site. You can still read what you have asked.'
			) }
		</p>
	);
	return (
		<Context.Provider value={ context }>
			<div
				className="assistant"
				role="presentation"
				onKeyDown={ ( event ) => {
					if ( event.key === 'Escape' && ! event.defaultPrevented ) {
						event.preventDefault();
						onClose();
					}
				} }
			>
				<header className="assistant__header">
					<h2 dir="auto">
						{ /* The first words are the heading of the text. Only with more of them, they need to be here too. */ }
						{ conversation && conversation.turns.length > 1
							? conversation.title
							: __( 'Assistant' ) }
					</h2>
					<ButtonLink
						className="assistant__to-page"
						size="compact"
						variant="minimal"
						tone="neutral"
						href={ pageUrl }
						// It is not on the page that it leads to.
						onClick={ () => focusField( inputRef.current ) }
						aria-label={ __( 'Open as a page' ) }
						title={ __( 'Open as a page' ) }
					>
						<Icon icon={ fullscreen } />
					</ButtonLink>
					{ ! isNew && canAsk && (
						<IconButton
							size="compact"
							variant="minimal"
							tone="neutral"
							icon={ plus }
							label={ __( 'New request' ) }
							onClick={ () => {
								setThing( null );
								assistant.open( '' );
							} }
						/>
					) }
					<IconButton
						size="compact"
						variant="minimal"
						tone="neutral"
						icon={ closeSmall }
						label={ __( 'Close' ) }
						onClick={ onClose }
					/>
				</header>
				{ isNew ? (
					<div className="assistant__start">
						{ loadError && (
							<p className="assistant__problem">{ loadError }</p>
						) }
						{ field }
						{ canAsk && (
							<Suggestions
								suggestions={ suggestions }
								onAsk={ ( text ) =>
									void assistant.send(
										text,
										getContext() ?? undefined
									)
								}
							/>
						) }
						<OlderRequests
							assistant={ assistant }
							list={ list }
							pageUrl={ pageUrl }
						/>
					</div>
				) : (
					<>
						<Scroller
							id={ id }
							last={ conversation?.turns.at( -1 )?.id ?? '' }
						>
							{ conversation?.more && (
								<Button
									size="compact"
									variant="minimal"
									tone="neutral"
									onClick={ () => void assistant.loadOlder() }
								>
									{ __( 'Show what came before' ) }
								</Button>
							) }
							{ conversation?.turns.map( ( turn, index ) => (
								<TurnView
									key={ turn.id }
									turn={ turn }
									isLast={
										canAsk &&
										index === conversation.turns.length - 1
									}
									next={
										conversation.turns[ index + 1 ]?.said ??
										''
									}
									before={ (
										conversation.turns[ index - 1 ]
											?.items ?? []
									)
										.flatMap( ( item ) =>
											item.type === 'text'
												? getListedPages( item.text )
												: []
										)
										.join( ' ' ) }
									assistant={ assistant }
								/>
							) ) }
							{ added.map( ( text, index ) => (
								<p
									key={ index }
									className="assistant__said"
									dir="auto"
								>
									{ text }
								</p>
							) ) }
							{ isOffline && (
								<p className="assistant__note">
									{ __(
										'The site can’t be reached. The work goes on.'
									) }
								</p>
							) }
						</Scroller>
						{ field }
					</>
				) }
			</div>
			{ thing && createPortal( <Stage thing={ thing } />, stage ) }
		</Context.Provider>
	);
}
