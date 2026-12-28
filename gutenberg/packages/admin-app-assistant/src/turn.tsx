import { ChangeProgress, ChangeQuestion } from '@wordpress/admin-ui';
import { memo, useMemo, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { chevronRight } from '@wordpress/icons';
import type {
	ConversationItem as Item,
	ConversationTurn as Turn,
} from '@wordpress/runs';
import { Button, ButtonLink, Icon } from '@wordpress/ui';
import { isOver, type Assistant } from './conversation';
import { getKey, getShownReferences, readText } from './markdown';
import { Part } from './parts';
import { Text } from './text';

type Step = Extract< Item, { type: 'step' } >;
type QuestionItem = Extract< Item, { type: 'question' } >;

/** Things that belong together, such as the steps between two texts. */
type Group =
	| { type: 'steps'; steps: Step[] }
	| Exclude< Item, { type: 'step' | 'change' } >;

/**
 * Puts the steps that follow each other into one line.
 *
 * @param items What happened.
 */
function groupItems( items: Item[] ): Group[] {
	const groups: Group[] = [];
	for ( const item of items ) {
		if ( item.type === 'step' ) {
			const last = groups.at( -1 );
			if ( last?.type === 'steps' ) {
				last.steps.push( item );
			} else {
				groups.push( { type: 'steps', steps: [ item ] } );
			}
		} else if ( item.type !== 'change' ) {
			groups.push( item );
		}
	}
	return groups;
}

/**
 * Returns the changes that wait for the person, and that the text does not show. So a model can not hide one.
 *
 * @param items What happened.
 */
function getForgottenChanges( items: Item[] ) {
	const shown = new Set(
		items.flatMap( ( item ) =>
			item.type === 'text'
				? getShownReferences( readText( item.text ) )
				: []
		)
	);
	const ids = items.flatMap( ( item ) =>
		item.type === 'change' && item.action === 'propose'
			? [ String( item.object.id ) ]
			: []
	);
	return [ ...new Set( ids ) ].filter(
		( id ) => ! shown.has( getKey( 'change', id ) )
	);
}

/** What it did on the way, in one line that opens. */
function Steps( { steps, isNow }: { steps: Step[]; isNow: boolean } ) {
	const [ isOpen, setIsOpen ] = useState( false );
	const last = steps.at( -1 )!;
	if ( isNow && last.total ) {
		return (
			<div className="assistant__progress">
				<ChangeProgress
					label={ last.label }
					done={ last.done ?? 0 }
					total={ last.total }
					details={ last.label }
				/>
			</div>
		);
	}
	if ( isNow ) {
		return <p className="assistant__steps is-now">{ last.label }…</p>;
	}
	if ( steps.length === 1 ) {
		return <p className="assistant__steps">{ last.label }</p>;
	}
	return (
		<div className="assistant__steps">
			<button
				type="button"
				aria-expanded={ isOpen }
				onClick={ () => setIsOpen( ! isOpen ) }
			>
				{ sprintf(
					/* translators: %d: Number of steps. */
					_n( '%d step', '%d steps', steps.length ),
					steps.length
				) }
				<Icon icon={ chevronRight } size={ 18 } />
			</button>
			{ isOpen && (
				<ul>
					{ steps.map( ( { id, label, state } ) => (
						<li key={ id }>
							{ state === 'failed'
								? sprintf(
										/* translators: %s: What was tried. */
										__( '%s: did not work' ),
										label
									)
								: label }
						</li>
					) ) }
				</ul>
			) }
		</div>
	);
}

/** Something that only the person knows, or decides. */
function Question( {
	turn,
	item: { id, question, answer, at },
	assistant,
}: {
	turn: Turn;
	item: QuestionItem;
	assistant: Assistant;
} ) {
	const { message } = question;
	const fields = Object.entries( ( question as any ).fields ?? {} ) as [
		string,
		{ enum?: string[]; examples?: string[] },
	][];
	const choices =
		fields.length === 1
			? ( fields[ 0 ][ 1 ].enum ?? fields[ 0 ][ 1 ].examples )
			: undefined;
	if ( at !== null || isOver( turn.state ) ) {
		const given = ( answer as any )?.content;
		const text = given ? Object.values( given ).join( ', ' ) : '';
		return (
			<p className="assistant__answered">
				{ message } { text && <strong>{ text }</strong> }
			</p>
		);
	}
	return (
		<div className="assistant__part assistant__question">
			{ choices ? (
				<ChangeQuestion
					question={ message }
					answers={ choices }
					onAnswer={ ( choice ) =>
						void assistant.answer( turn.id, id, {
							action: 'accept',
							content: { [ fields[ 0 ][ 0 ] ]: choice },
						} )
					}
				/>
			) : (
				<>
					<p>{ message }</p>
					<ButtonLink
						size="compact"
						variant="outline"
						tone="neutral"
						href={ `admin.php?page=request&id=${ turn.id }` }
					>
						{ __( 'Answer' ) }
					</ButtonLink>
				</>
			) }
		</div>
	);
}

/**
 * Says when something was, only if that is not now.
 *
 * @param at A timestamp in seconds.
 */
function getTime( at: number ) {
	const date = new Date( at * 1000 );
	const age = Date.now() - date.getTime();
	if ( age < 5 * 60000 ) {
		return '';
	}
	const locale = document.documentElement.lang || undefined;
	return date.toDateString() === new Date().toDateString()
		? date.toLocaleTimeString( locale, { timeStyle: 'short' } )
		: date.toLocaleDateString( locale, { day: 'numeric', month: 'short' } );
}

/**
 * What the person said, as a heading, and the answer below it.
 *
 * @param props
 * @param props.turn      The turn.
 * @param props.isLast    Whether it is the newest one.
 * @param props.assistant The conversation.
 */
export const TurnView = memo( function View( {
	turn,
	isLast,
	assistant,
}: {
	turn: Turn;
	isLast: boolean;
	assistant: Assistant;
} ) {
	const { items, state, said, at, error, missing } = turn;
	const isWorking = ! isOver( state );
	const groups = useMemo( () => groupItems( items ), [ items ] );
	const forgotten = useMemo(
		() => ( isWorking ? [] : getForgottenChanges( items ) ),
		[ items, isWorking ]
	);
	const time = getTime( at );
	const isEmpty = isWorking && state !== 'waiting' && ! groups.length;
	return (
		<section className="assistant__turn">
			{ said && (
				<h2 dir="auto">
					<span>{ said }</span>
					{ time && (
						<time dateTime={ new Date( at * 1000 ).toISOString() }>
							{ time }
						</time>
					) }
				</h2>
			) }
			{ isEmpty && (
				<p className="assistant__steps is-now">
					{ state === 'queued'
						? __( 'Starting…' )
						: __( 'Thinking…' ) }
				</p>
			) }
			{ groups.map( ( group, index ) => {
				const isEnd = isWorking && index === groups.length - 1;
				switch ( group.type ) {
					case 'steps':
						return (
							<Steps
								key={ `steps-${ group.steps[ 0 ].id }` }
								steps={ group.steps }
								isNow={ isEnd && state === 'running' }
							/>
						);
					case 'text':
						return (
							<div
								key={ `text-${ group.id }` }
								className="assistant__text"
								dir="auto"
							>
								<Text text={ group.text } isOpen={ isEnd } />
							</div>
						);
					case 'said':
						return (
							<p
								key={ `said-${ group.id }` }
								className="assistant__said"
								dir="auto"
							>
								{ group.text }
							</p>
						);
					case 'question':
						return (
							<Question
								key={ `question-${ group.id }` }
								turn={ turn }
								item={ group }
								assistant={ assistant }
							/>
						);
				}
				return null;
			} ) }
			{ forgotten.length > 0 && (
				<Part
					reference={ {
						type: 'reference',
						kind: 'change',
						ids: forgotten,
					} }
				/>
			) }
			{ state === 'stopped' && (
				<p className="assistant__stopped">
					{ __( 'You stopped here.' ) }
					{ isLast && (
						<Button
							size="compact"
							variant="minimal"
							tone="neutral"
							onClick={ () => void assistant.send( '' ) }
						>
							{ __( 'Go on' ) }
						</Button>
					) }
				</p>
			) }
			{ state === 'failed' && (
				<div className="assistant__problem is-error">
					<p>{ error || __( 'Something went wrong. Try again.' ) }</p>
					{ isLast && (
						<Button
							size="compact"
							variant="outline"
							tone="neutral"
							onClick={ () => void assistant.send( '' ) }
						>
							{ __( 'Go on' ) }
						</Button>
					) }
				</div>
			) }
			{ missing && (
				<p className="assistant__note">
					{ sprintf(
						/* translators: %s: What the assistant says that is not done. */
						__(
							'What is missing, in the words of the assistant: %s'
						),
						missing
					) }
				</p>
			) }
		</section>
	);
} );
