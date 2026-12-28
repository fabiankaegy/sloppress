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
 */
export function describeAnswer( answer: any ): string {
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
	const texts = Object.values( answer.content ?? {} ).filter(
		( value ) => typeof value === 'string' && value
	);
	return texts.length ? texts.join( ', ' ) : __( 'Yes' );
}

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
	const { message, parts, required = [], items = [] } = question;
	const fields = Object.entries( question.fields ?? {} );
	const isBoolean = question.schema?.type === 'boolean';
	const [ values, setValues ] = useState< Values >( {} );
	const [ left, setLeft ] = useState< string[] >( [] );
	const [ isOpen, setIsOpen ] = useState( items.length <= MAX_ITEMS );
	const [ writes, setWrites ] = useState( false );
	const formRef = useRef< HTMLFormElement >( null );
	useEffect( () => {
		if ( writes ) {
			formRef.current?.querySelector( 'textarea' )?.focus();
		}
	}, [ writes ] );
	const selected = items
		.map( ( { id } ) => id )
		.filter( ( id ) => ! left.includes( id ) );
	const heading = parts?.heading ?? ( question.own_words || message );
	const [ [ onlyName, onlyField ] = [] ] = fields;
	const examples =
		fields.length === 1
			? ( onlyField?.enum ?? onlyField?.examples )
			: undefined;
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
					onlyField?.enum ? undefined : () => setWrites( true )
				}
				laterLabel={ __( 'Something else…' ) }
			/>
		);
	}

	const isComplete = items.length
		? selected.length > 0
		: required.every(
				( name ) =>
					values[ name ] !== undefined && values[ name ] !== ''
			);
	const verb =
		question.button || ( fields.length ? __( 'Answer' ) : __( 'Allow' ) );
	const accept = () => {
		if ( ! isOpen ) {
			// The first click only shows the rest.
			setIsOpen( true );
		} else if ( isComplete ) {
			onAnswer(
				isBoolean || {
					action: 'accept',
					content: items.length ? { items: selected } : values,
				}
			);
		}
	};
	return (
		<form
			ref={ formRef }
			onSubmit={ ( event ) => {
				event.preventDefault();
				accept();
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
					{ ! isOpen &&
						sprintf(
							/* translators: %d: Number of things. */
							__( 'Show all %d' ),
							items.length
						) }
					{ isOpen && ! items.length && verb }
					{ isOpen &&
						items.length > 0 &&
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
	const said = at === null ? __( 'Not answered' ) : describeAnswer( answer );
	return (
		<p className="assistant__answered" dir="auto">
			{ question.parts?.heading ??
				( question.own_words || question.message ) }{ ' ' }
			<strong>{ said }</strong>
		</p>
	);
}
