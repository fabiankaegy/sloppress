import { ChangedText, ChangeQuestion } from '@wordpress/admin-ui';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import type { ConversationItem } from '@wordpress/runs';
import {
	Button,
	CheckboxControl,
	RadioGroupControl,
	TextareaControl,
} from '@wordpress/ui';

/** What a question is about, in parts. See `WP_Ability::get_question_parts()`. */
interface Parts {
	heading?: string;
	item?: string;
	/** What is different. Each text can be empty. */
	changes?: { label: string; from: string; to: string }[];
	/** What else a person has to know. */
	notes?: string;
}

interface Field {
	type?: string;
	title?: string;
	description?: string;
	enum?: string[];
	/** Likely answers. The person can write another one. */
	examples?: string[];
}

/** See `wp_ask_person()` and `WP_Run::ask()`. */
export interface PersonQuestion {
	message: string;
	asker?: string;
	parts?: Parts | null;
	/** What a yes means. */
	note?: string;
	/** What the button says that agrees, such as "Publish". */
	button?: string;
	/** What to fill in. Without it, the person agrees to something. */
	fields?: Record< string, Field >;
	required?: string[];
	is_destructive?: boolean;
	is_from_model?: boolean;
	/** What the model wrote. The message has the same, and says who asks. */
	own_words?: string;
	/** What the model says that is not done. */
	missing?: string;
	/** Several things with one answer. Each one can be left out. */
	items?: { id: string; message: string; parts?: Parts | null }[];
	schema?: { type?: string };
}

type Values = Record< string, string | boolean >;

/** How many things show at first. Nobody should agree to one that they have not seen. */
const MAX_ITEMS = 8;

/** How long nobody can agree after everything shows, so that a click or a key for something else does not count. */
const MIN_TIME = 500;

function QuestionParts( { parts }: { parts: Parts } ) {
	return (
		<>
			{ parts.changes?.map( ( { label, from, to }, index ) => (
				<div key={ index } dir="auto" className="assistant__fact">
					{ label && <span>{ label }: </span> }
					<ChangedText
						parts={ [
							...( from
								? [ { type: 'old' as const, text: from } ]
								: [] ),
							{ type: from ? 'new' : 'same', text: to },
						] }
					/>
				</div>
			) ) }
			{ parts.notes && <p>{ parts.notes }</p> }
		</>
	);
}

/**
 * Returns what the person has said, in a few words.
 *
 * @param answer The answer, as it is stored.
 * @param items  The things of the question, when there are several.
 */
export function describeAnswer( answer: any, items: unknown[] = [] ): string {
	if ( typeof answer === 'boolean' ) {
		return answer ? __( 'Yes' ) : __( 'No' );
	}
	if ( ! answer || typeof answer !== 'object' ) {
		return '';
	}
	if ( answer.action !== 'accept' ) {
		return answer.reason
			? sprintf(
					/* translators: %s: Why the person said no. */
					__( 'No: %s' ),
					answer.reason
				)
			: __( 'No' );
	}
	const chosen = answer.content?.items;
	if ( Array.isArray( chosen ) && chosen.length < items.length ) {
		return sprintf(
			/* translators: 1: Number of things that somebody agreed to. 2: Number of all things. */
			__( 'Yes, to %1$d of %2$d' ),
			chosen.length,
			items.length
		);
	}
	const texts = Object.values( answer.content ?? {} ).filter(
		( value ) => typeof value === 'string' && value
	);
	return texts.length ? texts.join( ', ' ) : __( 'Yes' );
}

/**
 * Returns the question as a sentence. Only a model has words of its own, and whoever shows them says that it asks.
 *
 * @param question The question.
 */
const getWords = ( question: PersonQuestion ) =>
	( question.is_from_model && question.own_words ) || question.message;

/**
 * Something that waits for the person. It shows everything that WordPress says about it, because the answer counts for
 * all of that.
 *
 * @param props
 * @param props.question The question.
 * @param props.onAnswer Sends the answer.
 */
function OpenQuestion( {
	question,
	onAnswer,
}: {
	question: PersonQuestion;
	onAnswer: ( answer: unknown ) => void;
} ) {
	const { parts, required = [], items = [] } = question;
	const fields = Object.entries( question.fields ?? {} );
	const isBoolean = question.schema?.type === 'boolean';
	const [ values, setValues ] = useState< Values >( {} );
	const [ left, setLeft ] = useState< string[] >( [] );
	const [ isOpen, setIsOpen ] = useState( items.length <= MAX_ITEMS );
	const [ writes, setWrites ] = useState( false );
	const formRef = useRef< HTMLFormElement >( null );
	const hasShownRef = useRef( false );
	const shownAtRef = useRef( -MIN_TIME );
	/** When the click or the key began that is still down. Without one, such as from a screen reader, it is now. */
	const pressedAtRef = useRef< number | null >( null );
	const onPress = ( { timeStamp }: { timeStamp: number } ) => {
		pressedAtRef.current ??= timeStamp;
	};
	const onRelease = () => {
		// The click comes after it.
		window.setTimeout( () => {
			pressedAtRef.current = null;
		} );
	};
	useEffect( () => {
		if ( writes ) {
			formRef.current?.querySelector( 'textarea' )?.focus();
		}
	}, [ writes ] );
	const showAll = ( { timeStamp }: { timeStamp: number } ) => {
		setIsOpen( true );
		hasShownRef.current = true;
		shownAtRef.current = timeStamp;
	};
	useEffect( () => {
		if ( isOpen && hasShownRef.current ) {
			// The button is gone, and the first thing that is new comes next.
			formRef.current
				?.querySelectorAll< HTMLElement >( '[role=checkbox]' )
				[ MAX_ITEMS ]?.focus();
		}
	}, [ isOpen ] );
	const selected = items
		.map( ( { id } ) => id )
		.filter( ( id ) => ! left.includes( id ) );
	const heading = parts?.heading ?? getWords( question );
	const [ [ onlyName, onlyField ] = [] ] = fields;
	const examples =
		fields.length === 1
			? ( onlyField?.enum ?? onlyField?.examples )
			: undefined;
	const about = (
		<>
			{ question.is_from_model && (
				<p className="assistant__hint">
					{ __( 'The assistant asks:' ) }
				</p>
			) }
			{ parts && question.asker && (
				<p className="assistant__hint">{ question.asker }</p>
			) }
			{ parts && <QuestionParts parts={ parts } /> }
			{ question.note && (
				<p className="assistant__hint">{ question.note }</p>
			) }
		</>
	);
	// Likely answers are the buttons, and one click is enough.
	if ( examples?.length && ! writes ) {
		return (
			<ChangeQuestion
				question={ heading }
				answers={ examples }
				onAnswer={ ( text ) =>
					onAnswer( {
						action: 'accept',
						content: { [ onlyName! ]: text },
					} )
				}
				onLater={
					onlyField?.enum
						? () => onAnswer( { action: 'decline' } )
						: () => setWrites( true )
				}
				laterLabel={
					onlyField?.enum
						? __( 'Do not answer' )
						: __( 'Something else…' )
				}
			>
				{ about }
			</ChangeQuestion>
		);
	}

	const isComplete = items.length
		? isOpen && selected.length > 0
		: required.every(
				( name ) =>
					values[ name ] !== undefined && values[ name ] !== ''
			);
	const verb =
		question.button || ( fields.length ? __( 'Answer' ) : __( 'Allow' ) );
	const accept = ( { timeStamp }: { timeStamp: number } ) => {
		if (
			( pressedAtRef.current ?? timeStamp ) <
			shownAtRef.current + MIN_TIME
		) {
			return;
		}
		if ( isComplete ) {
			onAnswer(
				isBoolean || {
					action: 'accept',
					content: items.length ? { items: selected } : values,
				}
			);
		}
	};
	return (
		// eslint-disable-next-line jsx-a11y/no-noninteractive-element-interactions -- For the Enter key of what is in it.
		<form
			ref={ formRef }
			onPointerDownCapture={ onPress }
			onPointerUpCapture={ onRelease }
			onPointerCancelCapture={ onRelease }
			onKeyUpCapture={ onRelease }
			onKeyDownCapture={ onPress }
			onKeyDown={ ( event ) => {
				// Enter on a checkbox would agree, also when somebody still holds the key from "Show all".
				if (
					event.key === 'Enter' &&
					( event.target as HTMLElement ).role === 'checkbox'
				) {
					event.preventDefault();
				}
			} }
			onSubmit={ ( event ) => {
				event.preventDefault();
				accept( event );
			} }
		>
			{ parts && question.asker && (
				<p className="assistant__hint">{ question.asker }</p>
			) }
			<p className="assistant__asked" dir="auto">
				{ heading }
			</p>
			{ parts && <QuestionParts parts={ parts } /> }
			{ question.missing && (
				<p>
					{ sprintf(
						/* translators: %s: What the assistant says that is not done. */
						__(
							'What is missing, in the words of the assistant: %s'
						),
						question.missing
					) }
				</p>
			) }
			{ question.is_from_model && (
				<p className="assistant__hint">
					{ __(
						'The assistant wrote this question. Never tell it a password.'
					) }
				</p>
			) }
			{ items.length > 0 && (
				<ul className="assistant__choices">
					{ ( isOpen ? items : items.slice( 0, MAX_ITEMS ) ).map(
						( item ) => (
							<li key={ item.id }>
								<CheckboxControl
									label={ item.parts?.item ?? item.message }
									checked={ ! left.includes( item.id ) }
									onCheckedChange={ ( isChecked ) =>
										setLeft(
											isChecked
												? left.filter(
														( id ) => id !== item.id
													)
												: [ ...left, item.id ]
										)
									}
								/>
								{ item.parts && (
									<QuestionParts parts={ item.parts } />
								) }
							</li>
						)
					) }
				</ul>
			) }
			{ ! isOpen && (
				// Not the button that agrees, because a second click would agree then.
				<Button
					size="compact"
					variant="minimal"
					tone="neutral"
					onClick={ showAll }
				>
					{ sprintf(
						/* translators: %d: Number of things. */
						__( 'Show all %d' ),
						items.length
					) }
				</Button>
			) }
			{ question.note && (
				<p className="assistant__hint">{ question.note }</p>
			) }
			{ fields.map( ( [ name, field ] ) => {
				const label =
					field.title ??
					field.description ??
					( fields.length > 1 ? name : __( 'Your answer' ) );
				const change = ( value: string | boolean ) =>
					setValues( { ...values, [ name ]: value } );
				if ( field.type === 'boolean' ) {
					return (
						<CheckboxControl
							key={ name }
							label={ label }
							checked={ values[ name ] === true }
							onCheckedChange={ change }
						/>
					);
				}
				return field.enum ? (
					<RadioGroupControl
						key={ name }
						label={ label }
						value={ ( values[ name ] as string ) ?? '' }
						items={ field.enum.map( ( value ) => ( {
							label: value,
							value,
						} ) ) }
						onValueChange={ change }
					/>
				) : (
					<TextareaControl
						key={ name }
						label={ label }
						value={ ( values[ name ] as string ) ?? '' }
						onValueChange={ change }
						rows={ 2 }
					/>
				);
			} ) }
			<div className="assistant__answers">
				<Button
					size="compact"
					variant="minimal"
					tone="neutral"
					onClick={ () =>
						onAnswer( isBoolean ? false : { action: 'decline' } )
					}
				>
					{ fields.length ? __( 'Do not answer' ) : __( 'No' ) }
				</Button>
				<Button
					type="submit"
					size="compact"
					// What destroys something is not the button that invites a click.
					variant={ question.is_destructive ? 'outline' : 'solid' }
					tone={ question.is_destructive ? 'neutral' : 'brand' }
					disabled={ ! isComplete }
				>
					{ ! items.length && verb }
					{ items.length > 0 &&
						sprintf(
							/* translators: 1: A verb, such as "Change". 2: Number of things. */
							__( '%1$s (%2$d)' ),
							verb,
							selected.length
						) }
				</Button>
			</div>
		</form>
	);
}

/**
 * A question in the text, and after that what the person has said.
 *
 * @param props
 * @param props.item     The question.
 * @param props.isOver   Whether nobody waits for the answer anymore.
 * @param props.onAnswer Sends the answer.
 */
export function Question( {
	item: { question: asked, answer, at },
	isOver,
	onAnswer,
}: {
	item: Extract< ConversationItem, { type: 'question' } >;
	isOver: boolean;
	onAnswer: ( answer: unknown ) => void;
} ) {
	const question = asked as PersonQuestion;
	if ( at === null && ! isOver ) {
		return (
			<div
				className="assistant__part assistant__question"
				role="group"
				aria-label={ __( 'A question for you' ) }
			>
				<OpenQuestion question={ question } onAnswer={ onAnswer } />
			</div>
		);
	}
	const said =
		at === null
			? __( 'Not answered' )
			: describeAnswer( answer, question.items );
	return (
		<p className="assistant__answered" dir="auto">
			{ question.parts?.heading ?? getWords( question ) }{ ' ' }
			<strong>{ said }</strong>
		</p>
	);
}
