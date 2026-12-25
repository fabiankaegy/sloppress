import {
	useEffect,
	useId,
	useLayoutEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Icon, plugins, scheduled } from '@wordpress/icons';
import type { Problem } from './store';
import { getLongTime, getShortTime } from './time';
import type { Action, Item, Kind } from './types';

/** What people write stays when they look at another card first. */
const drafts = new Map< string, string >();

const getInitials = ( name: string ) => {
	const words = name.split( /[\s-]+/ ).filter( Boolean );
	const ends = words.length > 1 ? [ words[ 0 ], words.at( -1 )! ] : words;
	return ends.map( ( word ) => Array.from( word )[ 0 ] ).join( '' );
};

/** Round is a person, and square is the site or a plugin. */
export function Mark( {
	item,
	kind,
	isSmall,
}: {
	item: Item;
	kind?: Kind;
	isSmall?: boolean;
} ) {
	const icon = kind?.icon ? (
		// An icon that is registered on the server.
		<span dangerouslySetInnerHTML={ { __html: kind.icon } } />
	) : (
		<Icon icon={ plugins } />
	);
	const className = [
		'wp-admin-notifications__mark',
		isSmall && 'is-small',
		item.isBroken && 'is-broken',
		item.person && ! item.isBroken && 'is-person',
	]
		.filter( Boolean )
		.join( ' ' );
	return (
		<span className={ className } aria-hidden="true">
			{ item.person && ! item.isBroken ? (
				<>
					<b>{ getInitials( item.person ) }</b>
					<i>{ icon }</i>
				</>
			) : (
				icon
			) }
		</span>
	);
}

export function Time( { date }: { date: number | null } ) {
	return date === null ? null : (
		<time
			dateTime={ new Date( date * 1000 ).toISOString() }
			title={ getLongTime( date ) }
		>
			{ getShortTime( date ) }
		</time>
	);
}

/** Four lines, and all of it when someone wants to read on. */
function Text( { text }: { text: string } ) {
	const ref = useRef< HTMLParagraphElement >( null );
	const [ isLong, setIsLong ] = useState( false );
	const [ isWhole, setIsWhole ] = useState( false );
	useLayoutEffect( () => {
		const element = ref.current!;
		// The box has no size while it is closed.
		const observer = new ResizeObserver( () =>
			setIsLong( element.scrollHeight > element.clientHeight + 2 )
		);
		observer.observe( element );
		return () => observer.disconnect();
	}, [] );
	return (
		<>
			<p
				ref={ ref }
				dir="auto"
				className={ `wp-admin-notifications__text${
					isWhole ? ' is-whole' : ''
				}` }
			>
				{ text }
			</p>
			{ isLong && ! isWhole && (
				<button
					type="button"
					className="wp-admin-notifications__link"
					onClick={ ( event ) => {
						setIsWhole( true );
						event.currentTarget
							.closest< HTMLElement >( '[popover]' )
							?.focus( { preventScroll: true } );
					} }
				>
					{ __( 'Show all' ) }
				</button>
			) }
		</>
	);
}

function Label( { action }: { action: Action } ) {
	return action.short && action.short !== action.label ? (
		<>
			<span className="is-long">{ action.label }</span>
			<span className="is-short">{ action.short }</span>
		</>
	) : (
		<span>{ action.label }</span>
	);
}

interface CardProps {
	item: Item;
	kind?: Kind;
	/** The action that runs. */
	busy?: Action;
	problem?: Problem;
	onAction: (
		action: Action,
		text: string | undefined,
		event: UIEvent
	) => void;
	onLater: ( event: UIEvent ) => void;
}

type UIEvent = React.MouseEvent | React.FormEvent | React.KeyboardEvent;

/**
 * One notification, with everything to finish it.
 *
 * @param props
 * @param props.item     The notification.
 * @param props.kind     Its kind.
 * @param props.busy     The action that runs.
 * @param props.problem  Why the last action did not work.
 * @param props.onAction Runs an action.
 * @param props.onLater  Hides it until tomorrow.
 */
export function Card( {
	item,
	kind,
	busy,
	problem,
	onAction,
	onLater,
}: CardProps ) {
	const id = useId();
	const [ asked, setAsked ] = useState< Action >();
	const [ answered, setAnswered ] = useState< Action | undefined >( () =>
		drafts.has( item.id )
			? item.actions.find( ( { field } ) => field )
			: undefined
	);
	const [ text, setText ] = useState( drafts.get( item.id ) ?? '' );
	const footerRef = useRef< HTMLDivElement >( null );
	const fieldRef = useRef< HTMLTextAreaElement >( null );
	const [ main, ...others ] = item.actions;

	useEffect( () => {
		if ( asked ) {
			footerRef.current
				?.querySelector( 'button' )
				?.focus( { preventScroll: true } );
		}
	}, [ asked ] );
	useEffect( () => {
		if ( answered ) {
			fieldRef.current?.focus( { preventScroll: true } );
			fieldRef.current?.form?.scrollIntoView( { block: 'nearest' } );
		}
	}, [ answered ] );

	/** Shows the buttons again, with the focus where it was. */
	const back = ( action: Action ) => {
		setAsked( undefined );
		setAnswered( undefined );
		drafts.delete( item.id );
		window.requestAnimationFrame( () =>
			footerRef.current
				?.querySelector< HTMLElement >(
					`[data-action="${ item.actions.indexOf( action ) }"]`
				)
				?.focus( { preventScroll: true } )
		);
	};

	const choose = ( action: Action, event: UIEvent ) => {
		if ( busy ) {
			return;
		}
		if ( action.field ) {
			setAnswered( action );
		} else if ( action.question ) {
			setAsked( action );
		} else {
			onAction( action, undefined, event );
		}
	};

	const send = ( event: UIEvent ) => {
		event.preventDefault();
		if ( ! busy && text.trim() ) {
			onAction( answered!, text, event );
		}
	};

	const renderAction = ( action: Action, look: string ) => {
		const className = `wp-admin-notifications__button ${ look }`;
		const props = { 'data-action': item.actions.indexOf( action ) };
		return action.url ? (
			<a
				{ ...props }
				key={ action.label }
				className={ className }
				href={ action.url }
			>
				<Label action={ action } />
			</a>
		) : (
			<button
				{ ...props }
				key={ action.label }
				type="button"
				className={ `${ className }${
					busy === action ? ' is-busy' : ''
				}` }
				aria-disabled={ busy ? true : undefined }
				onClick={ ( event ) => choose( action, event ) }
			>
				<Label action={ action } />
			</button>
		);
	};

	return (
		// Escape goes back to the buttons, before it closes the box.
		// eslint-disable-next-line jsx-a11y/no-static-element-interactions -- It listens for what is in it.
		<div
			className="wp-admin-notifications__card"
			onKeyDown={ ( event ) => {
				const action = asked ?? answered;
				if ( event.key === 'Escape' && action && ! busy ) {
					event.preventDefault();
					event.stopPropagation();
					back( action );
				}
			} }
		>
			<div className="wp-admin-notifications__scroll">
				<div className="wp-admin-notifications__top">
					<Mark item={ item } kind={ kind } />
					<span>{ kind?.label }</span>
					<Time date={ item.date } />
				</div>
				<h3 dir="auto">{ item.longTitle }</h3>
				{ item.line && (
					<p className="wp-admin-notifications__line" dir="auto">
						{ item.line }
					</p>
				) }
				{ item.text && <Text text={ item.text } /> }
				{ item.facts.length > 0 && (
					<dl>
						{ item.facts.map( ( [ name, value ] ) => (
							<div key={ name }>
								<dt>{ name }</dt>
								<dd>{ value }</dd>
							</div>
						) ) }
					</dl>
				) }
				{ answered?.field && (
					<form
						className="wp-admin-notifications__form"
						onSubmit={ send }
					>
						<label htmlFor={ `${ id }-field` }>
							{ answered.field.label }
						</label>
						<textarea
							ref={ fieldRef }
							id={ `${ id }-field` }
							rows={ 3 }
							dir="auto"
							value={ text }
							readOnly={ !! busy }
							onChange={ ( event ) => {
								setText( event.target.value );
								drafts.set( item.id, event.target.value );
							} }
							onKeyDown={ ( event ) => {
								if (
									event.key === 'Enter' &&
									( event.metaKey || event.ctrlKey )
								) {
									send( event );
								}
							} }
						/>
					</form>
				) }
			</div>
			{ problem && (
				<p className="wp-admin-notifications__problem">
					<span>{ problem.reason }</span>{ ' ' }
					<button
						type="button"
						className="wp-admin-notifications__link"
						onClick={ ( event ) =>
							onAction( problem.action, problem.text, event )
						}
					>
						{ __( 'Try again' ) }
					</button>
				</p>
			) }
			<div
				ref={ footerRef }
				className="wp-admin-notifications__actions"
				{ ...( asked && {
					role: 'group',
					'aria-labelledby': `${ id }-question`,
				} ) }
			>
				{ asked && (
					<>
						<p id={ `${ id }-question` }>{ asked.question }</p>
						<button
							type="button"
							className="wp-admin-notifications__button is-quiet"
							aria-describedby={ `${ id }-question` }
							onClick={ () => back( asked ) }
						>
							{ __( 'Cancel' ) }
						</button>
						<button
							type="button"
							className="wp-admin-notifications__button is-primary"
							onClick={ ( event ) => {
								setAsked( undefined );
								onAction( asked, undefined, event );
							} }
						>
							{ asked.short ?? asked.label }
						</button>
					</>
				) }
				{ ! asked && answered?.field && (
					<>
						<button
							type="button"
							className="wp-admin-notifications__button is-quiet"
							aria-disabled={ busy ? true : undefined }
							onClick={ () => ! busy && back( answered ) }
						>
							{ __( 'Cancel' ) }
						</button>
						<button
							type="button"
							className={ `wp-admin-notifications__button is-primary${
								busy ? ' is-busy' : ''
							}` }
							aria-disabled={
								busy || ! text.trim() ? true : undefined
							}
							onClick={ send }
						>
							{ answered.field.send }
						</button>
					</>
				) }
				{ ! asked && ! answered && (
					<>
						<button
							type="button"
							className="wp-admin-notifications__button is-quiet is-later"
							aria-label={ __( 'Tomorrow' ) }
							aria-disabled={ busy ? true : undefined }
							onClick={ ( event ) => ! busy && onLater( event ) }
						>
							<Icon icon={ scheduled } />
							<span>{ __( 'Tomorrow' ) }</span>
						</button>
						{ others
							.slice( 0, 2 )
							.map( ( action ) =>
								renderAction( action, 'is-quiet' )
							) }
						{ main && renderAction( main, 'is-primary' ) }
					</>
				) }
			</div>
		</div>
	);
}

/** Forgets what someone wrote, after it was sent. */
export const forgetDraft = ( { id }: Item ) => void drafts.delete( id );
