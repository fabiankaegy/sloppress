import { ChangedText, ChangeRow, getReadableLines } from '@wordpress/admin-ui';
import { speak } from '@wordpress/a11y';
import {
	Fragment,
	useContext,
	useEffect,
	useMemo,
	useRef,
	useState,
	useSyncExternalStore,
} from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { page as pageIcon } from '@wordpress/icons';
import { Button, ButtonLink, Checkbox, Icon } from '@wordpress/ui';
import type { ReactNode } from 'react';
import { TurnContext, useAssistant } from './context';
import { putInEditor, showInEditor, takeOut, useEditorState } from './editor';
import { getKey, type Reference } from './markdown';
import { showPlace } from './place';
import { getMessage, useIsSeen, useReference, type Action } from './references';
import type { ChangeData, ChangedImage, PageData } from './types';

/** How many changed lines show before somebody asks for all of them. */
const MAX_LINES = 3;

/** The words for what a person has decided, or still has to. */
export const getStatus = ( status: ChangeData[ 'status' ] ) =>
	( {
		waiting: __( 'Suggested' ),
		published: __( 'Published' ),
		edited: __( 'Published' ),
		declined: __( 'Not used' ),
		undone: __( 'Undone' ),
	} )[ status ];

/**
 * Something can not show. It never says what it was when the person may not know that.
 *
 * @param props
 * @param props.children The sentence.
 * @param props.action   What to do about it.
 */
function Problem( {
	children,
	action,
}: {
	children: ReactNode;
	action?: ReactNode;
} ) {
	return (
		<div className="assistant__problem">
			<p>{ children }</p>
			{ action }
		</div>
	);
}

/** Has the height of what comes, so that the text below it does not move. */
function Loading( { kind }: { kind: string } ) {
	return (
		<div className={ `assistant__loading is-${ kind }` }>
			<span className="screen-reader-text">{ __( 'Loading' ) }</span>
			<i />
			<i />
			<i />
		</div>
	);
}

/**
 * What a person can do with a change. The text, and the bar below the page, have the same.
 *
 * @param change The change.
 */
export function useChangeActions( change: ChangeData ) {
	const { references, open } = useAssistant();
	const editor = useEditorState( change );
	const isSeen = useIsSeen( references, change );
	const [ busy, setBusy ] = useState< Action | null >( null );
	const [ error, setError ] = useState( '' );
	const [ question, setQuestion ] = useState( '' );
	const [ asksFor, setAsksFor ] = useState< Action >( 'undo' );
	const placeRef = useRef< HTMLSpanElement >( null );
	const hadFocusRef = useRef( false );
	const { status, canUndo } = change;

	useEffect( () => {
		// The button that somebody has used is gone, and another one is in its place.
		if ( hadFocusRef.current ) {
			hadFocusRef.current = false;
			const next = placeRef.current?.querySelector( 'button' );
			( next ?? placeRef.current )?.focus( { preventScroll: true } );
		}
	}, [ status, question, editor ] );

	const act = async ( action: Action, isConfirmed = false ) => {
		hadFocusRef.current = !! placeRef.current?.contains(
			placeRef.current.ownerDocument.activeElement
		);
		setBusy( action );
		setError( '' );
		try {
			const answer = await references.act(
				getKey( 'change', String( change.id ) ),
				action,
				change.version,
				isConfirmed
			);
			setQuestion( answer.question );
			setAsksFor( action );
			const { reference } = answer;
			if ( answer.question ) {
				speak( answer.question );
			} else if (
				reference.state === 'ready' &&
				reference.kind === 'change'
			) {
				speak( answer.message || getStatus( reference.data.status ) );
			}
		} catch ( problem ) {
			hadFocusRef.current = false;
			setQuestion( '' );
			setError( getMessage( problem ) );
			speak( getMessage( problem ), 'assertive' );
		}
		setBusy( null );
	};
	/** Nobody publishes or uses words that did not show. The first click shows them, next to the text. */
	const showAll = () => {
		if ( ! isSeen ) {
			references.setSeen( change );
			open( null );
			speak( __( 'Look at all changes first.' ) );
		}
		return isSeen;
	};
	const publish = () => {
		if ( ! showAll() ) {
			return;
		}
		if ( change.warning ) {
			// More happens than the old and the new words say.
			hadFocusRef.current = true;
			setAsksFor( 'publish' );
			setQuestion( __( 'Publish it anyway?' ) );
		} else {
			void act( 'publish' );
		}
	};
	const props = ( action: Action ) => ( {
		size: 'compact' as const,
		tone: 'neutral' as const,
		loading: busy === action,
		disabled: !! busy,
		loadingAnnouncement: '',
	} );

	let buttons: ReactNode = null;
	if ( question ) {
		buttons = (
			<>
				<Button
					{ ...props( 'undo' ) }
					variant="minimal"
					loading={ false }
					onClick={ () => setQuestion( '' ) }
				>
					{ __( 'Cancel' ) }
				</Button>
				<Button
					{ ...props( asksFor ) }
					variant="outline"
					onClick={ () => void act( asksFor, true ) }
				>
					{ asksFor === 'publish'
						? __( 'Publish anyway' )
						: __( 'Undo' ) }
				</Button>
			</>
		);
	} else if ( editor === 'used' ) {
		buttons = (
			<Button
				{ ...props( 'undo' ) }
				variant="minimal"
				onClick={ () => {
					hadFocusRef.current = true;
					takeOut( change );
				} }
			>
				{ __( 'Undo' ) }
			</Button>
		);
	} else if ( status === 'waiting' && editor !== 'elsewhere' ) {
		// The next save of the editor would overwrite what somebody publishes here.
		buttons = (
			<>
				<Button
					{ ...props( 'decline' ) }
					variant="minimal"
					onClick={ () => void act( 'decline' ) }
				>
					{ __( 'Leave it' ) }
				</Button>
				{ editor === 'possible' ? (
					<Button
						{ ...props( 'publish' ) }
						tone="brand"
						onClick={ () => {
							if ( ! showAll() ) {
								return;
							}
							hadFocusRef.current = true;
							if (
								putInEditor( change, () =>
									references.refresh()
								)
							) {
								speak( __( 'In the post, not saved' ) );
							}
						} }
					>
						{ __( 'Use this' ) }
					</Button>
				) : (
					<ButtonLink
						size="compact"
						variant="outline"
						tone="neutral"
						href={ change.url }
					>
						{ __( 'Review' ) }
					</ButtonLink>
				) }
			</>
		);
	} else if ( status === 'waiting' ) {
		buttons = (
			<>
				<Button
					{ ...props( 'decline' ) }
					variant="minimal"
					onClick={ () => void act( 'decline' ) }
				>
					{ __( 'Leave it' ) }
				</Button>
				{ change.isOutdated ? (
					// There, it says what publishing would take back.
					<ButtonLink
						size="compact"
						variant="outline"
						tone="neutral"
						href={ change.url }
					>
						{ __( 'Review' ) }
					</ButtonLink>
				) : (
					<Button
						{ ...props( 'publish' ) }
						tone="brand"
						disabled={ !! busy || !! change.obstacle }
						onClick={ publish }
					>
						{ __( 'Publish' ) }
					</Button>
				) }
			</>
		);
	} else if ( canUndo ) {
		buttons = (
			<Button
				{ ...props( 'undo' ) }
				variant="minimal"
				onClick={ () => void act( 'undo' ) }
			>
				{ __( 'Undo' ) }
			</Button>
		);
	}

	return {
		editor,
		error,
		question,
		actions: (
			<span
				ref={ placeRef }
				tabIndex={ -1 }
				className="assistant__actions"
			>
				{ buttons }
			</span>
		),
	};
}

/**
 * Returns what somebody has to know before they publish something, or why it did not work.
 *
 * @param change            The change.
 * @param problems          What happened after the last click.
 * @param problems.error    Why it did not work.
 * @param problems.question What the person has to agree to.
 */
export const getNote = (
	change: ChangeData,
	{ error, question }: { error: string; question: string }
) =>
	[
		change.hasSpaces && __( 'Spaces change, too.' ),
		change.warning,
		change.obstacle,
		change.isOutdated &&
			__( 'The page has changed since this was suggested.' ),
		question,
		error,
	]
		.filter( Boolean )
		.join( ' ' ) || undefined;

/** A changed line of a text, or an image with another text. */
interface Line {
	key: string;
	name: string;
	parts: ReturnType< typeof getReadableLines >[ number ][ 'parts' ];
	code: ReturnType< typeof getReadableLines >[ number ][ 'code' ];
	text: string;
	image: ChangedImage | null;
}

/** An image with its old and its new text. */
function ImageText( { image }: { image: ChangedImage } ) {
	return (
		<div className="assistant__image-text">
			<Picture url={ image.url } />
			<div>
				<span className="assistant__field-name">
					{ __( 'Alternative text' ) }
				</span>
				<ChangedText
					parts={ [
						...( image.old
							? [ { type: 'old' as const, text: image.old } ]
							: [] ),
						...( image.new
							? [ { type: 'new' as const, text: image.new } ]
							: [] ),
					] }
				/>
				{ ! image.new && __( 'None' ) }
			</div>
		</div>
	);
}

/** The old words and the new ones. Only text, whatever is in the change. */
function ChangeWords( { change }: { change: ChangeData } ) {
	const { references } = useAssistant();
	const isOpen = useIsSeen( references, change );
	const lines = useMemo(
		() =>
			change.fields.flatMap(
				( { id, name, diff, images = [] } ): Line[] => {
					if ( images.length ) {
						return images.map( ( image, index ) => ( {
							key: `${ id }-image-${ index }`,
							name: index === 0 ? name : '',
							parts: [],
							code: [],
							text: '',
							image,
						} ) );
					}
					const changed = getReadableLines( diff ).filter(
						( { isChanged } ) => isChanged
					);
					if ( ! changed.length ) {
						// WordPress does not compare spaces.
						return [
							{
								key: id,
								name,
								parts: [],
								code: [],
								text: __( 'Only spaces are different.' ),
								image: null,
							},
						];
					}
					return changed.map( ( { parts, code }, index ) => ( {
						key: `${ id }-${ index }`,
						name: index === 0 ? name : '',
						parts,
						code,
						text: '',
						image: null,
					} ) );
				}
			),
		[ change.fields ]
	);
	const isAll = isOpen || lines.length <= MAX_LINES;
	useEffect( () => {
		if ( isAll ) {
			references.setSeen( change );
		}
	}, [ isAll, references, change ] );
	return (
		<div className="assistant__words">
			{ ( isAll ? lines : lines.slice( 0, MAX_LINES ) ).map(
				( { key, name, parts, code, text, image } ) => (
					<div key={ key } dir="auto">
						{ name && change.fields.length > 1 && (
							<span className="assistant__field-name">
								{ name }{ ' ' }
							</span>
						) }
						{ parts.length > 0 && (
							<ChangedText parts={ parts } isQuiet />
						) }
						{ code.length > 0 && (
							<code>
								<ChangedText parts={ code } isQuiet />
							</code>
						) }
						{ text }
						{ image && <ImageText image={ image } /> }
					</div>
				)
			) }
			{ ! isAll && (
				<Button
					size="compact"
					variant="minimal"
					tone="neutral"
					className="assistant__more"
					onClick={ () => references.setSeen( change ) }
				>
					{ sprintf(
						/* translators: %d: Number of changes. */
						_n(
							'Show all %d change',
							'Show all %d changes',
							lines.length
						),
						lines.length
					) }
				</Button>
			) }
		</div>
	);
}

function Change( { change }: { change: ChangeData } ) {
	const { thing, open } = useAssistant();
	const { actions, editor, ...problems } = useChangeActions( change );
	const id = String( change.id );
	const isCurrent = thing?.kind === 'change' && thing.id === id;
	return (
		<ChangeRow
			isInText
			title={ change.title }
			state={
				editor === 'used'
					? __( 'In the post, not saved' )
					: getStatus( change.status )
			}
			isCurrent={ isCurrent }
			onOpen={ () => {
				// The post is open already, so its place is there.
				if ( editor === 'elsewhere' || ! showInEditor( change ) ) {
					open( { kind: 'change', id } );
				}
			} }
			// The bar below the page has them then.
			actions={ isCurrent ? undefined : actions }
			note={ getNote( change, problems ) }
		>
			<ChangeWords change={ change } />
		</ChangeRow>
	);
}

/**
 * Returns the address of a page for a frame: without the toolbar, and links in it stay in the preview.
 *
 * @param url The address.
 */
export function getPreviewUrl( url: string ) {
	const preview = new URL( url, document.baseURI );
	preview.searchParams.set( 'wp_site_preview', '1' );
	return preview.href;
}

function Page( { page }: { page: PageData } ) {
	const { references, thing, open } = useAssistant();
	const id = String( page.id );
	const isCurrent = thing?.kind === 'page' && thing.id === id;
	return (
		<ChangeRow
			isInText
			title={ page.title }
			state={ page.status || undefined }
			isCurrent={ isCurrent }
			onOpen={
				page.viewUrl ? () => open( { kind: 'page', id } ) : undefined
			}
			href={ page.viewUrl ? undefined : page.editUrl || undefined }
		>
			{ page.viewUrl && (
				<div className="assistant__preview">
					<iframe
						title={ __( 'Preview' ) }
						src={ getPreviewUrl( page.viewUrl ) }
						loading="lazy"
						onLoad={ ( { currentTarget: { contentDocument } } ) => {
							const change = references.getChangeOf( page.id );
							if ( contentDocument && change ) {
								showPlace( contentDocument, change );
							}
						} }
						tabIndex={ -1 }
						// Without its scripts.
						sandbox="allow-same-origin"
					/>
				</div>
			) }
		</ChangeRow>
	);
}

/** One thing on a line of its own. */
function Thing( { kind, id }: { kind: string; id: string } ) {
	const { references } = useAssistant();
	const key = getKey( kind, id );
	const reference = useReference( references, key );
	useEffect( () => references.need( [ key ] ), [ references, key ] );

	switch ( reference.state ) {
		case 'loading':
			return <Loading kind={ kind } />;
		case 'error':
			return (
				<Problem
					action={
						<Button
							size="compact"
							variant="outline"
							tone="neutral"
							onClick={ () => references.retry( key ) }
						>
							{ __( 'Try again' ) }
						</Button>
					}
				>
					{ __( 'This did not load.' ) }
				</Problem>
			);
		case 'trash':
			return (
				<Problem>
					{ reference.data.since
						? sprintf(
								/* translators: 1: Title. 2: Date. */
								__( '“%1$s” is in the trash since %2$s.' ),
								reference.data.title,
								reference.data.since
							)
						: sprintf(
								/* translators: %s: Title. */
								__( '“%s” is in the trash.' ),
								reference.data.title
							) }
				</Problem>
			);
		case 'gone':
			return <Problem>{ __( 'This does not exist anymore.' ) }</Problem>;
		case 'hidden':
			return <Problem>{ __( 'You can’t see this.' ) }</Problem>;
		case 'unknown':
			return <Problem>{ __( 'This can’t be shown here.' ) }</Problem>;
	}
	return reference.kind === 'change' ? (
		<Change change={ reference.data } />
	) : (
		<Page page={ reference.data } />
	);
}

/** One page in a list. */
/**
 * A small image, or the icon of a page in its place. Its name is next to it.
 *
 * @param props
 * @param props.url The address. The server only gives the ones of this site.
 */
function Picture( { url }: { url: string } ) {
	const [ failed, setFailed ] = useState( '' );
	return (
		<span className="assistant__picture" aria-hidden>
			{ url && url !== failed ? (
				<img
					src={ url }
					alt=""
					loading="lazy"
					onError={ () => setFailed( url ) }
				/>
			) : (
				<Icon icon={ pageIcon } size={ 20 } />
			) }
		</span>
	);
}

function PageRow( {
	id,
	checked,
	hasChoice,
	onChange,
}: {
	id: string;
	checked: boolean;
	/** Whether the person can choose, or did. */
	hasChoice: boolean;
	/** Null when nobody can choose anymore. */
	onChange: ( ( isChecked: boolean ) => void ) | null;
} ) {
	const { references, thing } = useAssistant();
	const key = getKey( 'page', id );
	const state = useReference( references, key );
	useEffect( () => references.need( [ key ] ), [ references, key ] );
	const page =
		state.state === 'ready' && state.kind === 'page' ? state.data : null;
	return (
		<li
			className={
				thing?.kind === 'page' && thing.id === id ? 'is-open' : ''
			}
		>
			{ hasChoice && (
				<Checkbox
					// What nobody can see can not be chosen.
					checked={ checked && !! page }
					disabled={ ! page || ! onChange }
					aria-label={ page?.title ?? __( 'Page' ) }
					onCheckedChange={ onChange ?? undefined }
				/>
			) }
			<Picture url={ page?.image ?? '' } />
			<span className="assistant__page-name" dir="auto">
				<InlineThing kind="page" id={ id } />
			</span>
			{ page?.status && <small>{ page.status }</small> }
		</li>
	);
}

/** Several pages. The person says with which of them it goes on. */
function Pages( { ids }: { ids: string[] } ) {
	const { references } = useAssistant();
	const { choose, chosen } = useContext( TurnContext );
	const [ left, setLeft ] = useState< string[] >( [] );
	const unique = [ ...new Set( ids ) ];
	// Nobody can choose what they do not see, so it does not count.
	const ready = useSyncExternalStore( references.subscribe, () =>
		unique
			.filter(
				( id ) =>
					references.get( getKey( 'page', id ) ).state === 'ready'
			)
			.join( ' ' )
	);
	const selected = ready
		.split( ' ' )
		.filter( ( id ) => id && ! left.includes( id ) );
	return (
		<div className="assistant__part assistant__pages">
			<ul>
				{ unique.map( ( id ) => (
					<PageRow
						key={ id }
						id={ id }
						checked={
							chosen
								? chosen.includes( id )
								: ! left.includes( id )
						}
						hasChoice={ !! ( choose || chosen ) }
						onChange={
							choose &&
							( ( isChecked ) =>
								setLeft(
									isChecked
										? left.filter(
												( other ) => other !== id
											)
										: [ ...left, id ]
								) )
						}
					/>
				) ) }
			</ul>
			{ choose && (
				<footer>
					<Button
						size="compact"
						variant="outline"
						tone="neutral"
						disabled={ ! selected.length }
						onClick={ () =>
							choose( selected, ready.split( ' ' ).length )
						}
					>
						{ sprintf(
							/* translators: %d: Number of pages. */
							_n(
								'Go on with %d page',
								'Go on with %d pages',
								selected.length
							),
							selected.length
						) }
					</Button>
				</footer>
			) }
		</div>
	);
}

/**
 * Real things on a line of their own.
 *
 * @param props
 * @param props.reference What the model has named.
 */
export function Part( { reference }: { reference: Reference } ) {
	if ( reference.kind === 'pages' ) {
		return <Pages ids={ reference.ids } />;
	}
	return (
		<div className="assistant__part">
			{ reference.ids.map( ( id ) => (
				<Thing key={ id } kind={ reference.kind } id={ id } />
			) ) }
		</div>
	);
}

/** One thing in a sentence. */
function InlineThing( { kind, id }: { kind: string; id: string } ) {
	const { references, open } = useAssistant();
	const key = getKey( kind, id );
	const state = useReference( references, key );
	useEffect( () => references.need( [ key ] ), [ references, key ] );

	if ( state.state === 'loading' ) {
		return <span className="assistant__waiting" aria-hidden />;
	}
	if ( state.state !== 'ready' ) {
		return (
			<span className="assistant__missing">
				{ state.state === 'hidden'
					? __( 'something that you can’t see' )
					: __( 'something that is gone' ) }
			</span>
		);
	}
	if ( state.kind === 'change' ) {
		// Its words are in the text or below it, and only there somebody can decide.
		return <bdi>{ state.data.title }</bdi>;
	}
	return (
		<button
			type="button"
			className="assistant__link"
			onClick={ () => open( { kind: 'page', id } ) }
		>
			<Icon icon={ pageIcon } size={ 18 } />
			<bdi>{ state.data.title }</bdi>
		</button>
	);
}

/**
 * Things in a sentence: their titles. That of a page opens it.
 *
 * @param props
 * @param props.reference What the model has named.
 */
export function InlinePart( {
	reference: { kind, ids },
}: {
	reference: Reference;
} ) {
	return ids.map( ( id, index ) => (
		<Fragment key={ id }>
			{ index > 0 && ', ' }
			<InlineThing kind={ kind } id={ id } />
		</Fragment>
	) );
}
