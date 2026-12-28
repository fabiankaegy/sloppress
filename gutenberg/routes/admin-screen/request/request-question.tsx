import { Button as WCButton } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	CheckboxControl,
	RadioGroupControl,
	Text,
	TextareaControl,
	VisuallyHidden,
} from '@wordpress/ui';
import type {
	QuestionItem,
	QuestionParts as Parts,
	RequestQuestion as Question,
} from './types';

type Values = Record< string, string | boolean >;

/** How many lines show at first. Nobody should agree to one that they have not seen. */
const MAX_ITEMS = 20;

/**
 * What is different about one of several things: the old text and the new one.
 *
 * @param props
 * @param props.parts What PHP knows about it.
 */
function QuestionParts( { parts }: { parts: Partial< Parts > } ) {
	if ( ! parts.changes?.length && ! parts.notes ) {
		return null;
	}
	return (
		<div className="admin-app__request-parts">
			{ parts.changes?.map( ( { label, from, to }, index ) => (
				<p key={ index } dir="auto">
					{ label && <span>{ label }: </span> }
					{ from && (
						<>
							<VisuallyHidden render={ <span /> }>
								{ __( 'Before:' ) }{ ' ' }
							</VisuallyHidden>
							<del>{ from }</del>{ ' ' }
							<VisuallyHidden render={ <span /> }>
								{ __( 'After:' ) }{ ' ' }
							</VisuallyHidden>
						</>
					) }
					<ins>{ to }</ins>
				</p>
			) ) }
			{ parts.notes && <p>{ parts.notes }</p> }
		</div>
	);
}

/**
 * What the model says about the rest, when its time is over.
 *
 * @param props
 * @param props.text What it says.
 */
export function Missing( { text }: { text: string } ) {
	return (
		<div className="admin-app__request-missing">
			<p className="admin-app__request-hint">
				{ __( 'What is missing, in the words of the assistant:' ) }
			</p>
			<p className="admin-app__request-text" dir="auto">
				{ text }
			</p>
		</div>
	);
}

/**
 * The lines of a question about several things.
 *
 * @param props
 * @param props.label    What they are.
 * @param props.items    The things.
 * @param props.selected The IDs of those that the person agrees to.
 * @param props.onChange Gets the new IDs.
 * @param props.isOpen   Whether all of them show.
 * @param props.onOpen   Shows all of them.
 */
function QuestionItems( {
	label,
	items,
	selected,
	onChange,
	isOpen,
	onOpen,
}: {
	label: string;
	items: QuestionItem[];
	selected: string[];
	onChange: ( selected: string[] ) => void;
	isOpen: boolean;
	onOpen: () => void;
} ) {
	return (
		<>
			<ul className="admin-app__request-choices" aria-label={ label }>
				{ items
					.slice( 0, isOpen ? items.length : MAX_ITEMS )
					.map( ( { id, message, parts } ) => (
						<li key={ id } dir="auto">
							<CheckboxControl
								label={ parts ? parts.item : message }
								checked={ selected.includes( id ) }
								onCheckedChange={ ( isChecked ) =>
									onChange(
										isChecked
											? [ ...selected, id ]
											: selected.filter(
													( other ) => other !== id
												)
									)
								}
							/>
							{ parts && <QuestionParts parts={ parts } /> }
						</li>
					) ) }
			</ul>
			{ ! isOpen && (
				<div>
					<WCButton
						__next40pxDefaultSize
						variant="secondary"
						onClick={ onOpen }
					>
						{ sprintf(
							/* translators: %d: Number of things. */
							__( 'Show all %d' ),
							items.length
						) }
					</WCButton>
				</div>
			) }
		</>
	);
}

/**
 * Something that waits for the person.
 *
 * To tell a fact and to agree to something are two things: the first one has a field and "Answer", the other one a verb
 * such as "Publish".
 *
 * @param props
 * @param props.question The question.
 * @param props.onAnswer Sends the answer. Rejects when that does not work.
 */
export function RequestQuestion( {
	question,
	onAnswer,
}: {
	question: Question;
	onAnswer: ( answer: unknown ) => Promise< void >;
} ) {
	const {
		asker,
		message,
		parts,
		button,
		required = [],
		is_from_model: isFromModel,
	} = question;
	const fields = Object.entries( question.fields ?? {} );
	const items = question.items ?? [];
	const [ selected, setSelected ] = useState( () =>
		items.map( ( { id } ) => id )
	);
	const [ isOpen, setIsOpen ] = useState( items.length <= MAX_ITEMS );
	const isBoolean = question.schema?.type === 'boolean';
	const [ values, setValues ] = useState< Values >( {} );
	const [ reason, setReason ] = useState< string | null >( null );
	const [ isSending, setIsSending ] = useState( false );
	const [ error, setError ] = useState( '' );

	const send = async ( answer: unknown ) => {
		setIsSending( true );
		setError( '' );
		try {
			await onAnswer( answer );
		} catch ( problem ) {
			setError( ( problem as Error ).message );
		}
		setIsSending( false );
	};
	const accept = () =>
		send(
			isBoolean || {
				action: 'accept',
				content: items.length ? { items: selected } : values,
			}
		);
	const decline = () =>
		send(
			isBoolean
				? false
				: {
						action: 'decline',
						...( reason?.trim() && { reason: reason.trim() } ),
					}
		);
	const isComplete = items.length
		? isOpen && selected.length > 0
		: required.every(
				( name ) =>
					values[ name ] !== undefined && values[ name ] !== ''
			);
	const verb = button || ( fields.length ? __( 'Answer' ) : __( 'Allow' ) );

	return (
		<form
			className="admin-app__request-question"
			onSubmit={ ( event ) => {
				event.preventDefault();
				if ( isComplete && ! isSending ) {
					accept();
				}
			} }
		>
			{ parts && asker && (
				<p className="admin-app__request-hint" dir="auto">
					{ asker }
				</p>
			) }
			<p
				className="admin-app__request-message"
				dir="auto"
				tabIndex={ -1 }
			>
				{ parts?.heading ?? message }
			</p>
			{ parts && <QuestionParts parts={ parts } /> }
			{ question.missing && <Missing text={ question.missing } /> }
			{ isFromModel && (
				<Text className="admin-app__request-hint">
					{ __(
						'The assistant wrote this question. Never tell it a password.'
					) }
				</Text>
			) }
			{ items.length > 0 && (
				<QuestionItems
					label={ parts?.heading ?? message }
					items={ items }
					selected={ selected }
					onChange={ setSelected }
					isOpen={ isOpen }
					onOpen={ () => setIsOpen( true ) }
				/>
			) }
			{ question.note && (
				<p className="admin-app__request-hint">{ question.note }</p>
			) }
			{ fields.map( ( [ name, field ] ) => {
				const value = values[ name ];
				const label =
					field.title ??
					field.description ??
					( fields.length > 1 ? name : __( 'Your answer' ) );
				const change = ( next: string | boolean ) =>
					setValues( ( current ) => ( {
						...current,
						[ name ]: next,
					} ) );
				if ( field.type === 'boolean' ) {
					return (
						<CheckboxControl
							key={ name }
							label={ label }
							checked={ value === true }
							onCheckedChange={ change }
						/>
					);
				}
				if ( field.enum ) {
					return (
						<RadioGroupControl
							key={ name }
							label={ label }
							value={ ( value as string ) ?? '' }
							items={ field.enum.map( ( option ) => ( {
								label: option,
								value: option,
							} ) ) }
							onValueChange={ change }
						/>
					);
				}
				return (
					<div key={ name } className="admin-app__request-field">
						{ field.examples && (
							<div className="admin-app__request-buttons">
								{ field.examples.map( ( example ) => (
									<WCButton
										key={ example }
										variant="secondary"
										size="compact"
										isPressed={ value === example }
										onClick={ () => change( example ) }
									>
										{ example }
									</WCButton>
								) ) }
							</div>
						) }
						<TextareaControl
							label={ label }
							value={ ( value as string ) ?? '' }
							onValueChange={ change }
							rows={ 2 }
						/>
					</div>
				);
			} ) }
			{ reason !== null && (
				<TextareaControl
					label={ __( 'What should happen instead?' ) }
					value={ reason }
					onValueChange={ setReason }
					rows={ 2 }
					// eslint-disable-next-line jsx-a11y/no-autofocus -- It opens with a click on the button that asks for it.
					autoFocus
				/>
			) }
			<div className="admin-app__request-buttons">
				{ reason === null ? (
					<>
						<WCButton
							__next40pxDefaultSize
							accessibleWhenDisabled
							variant="primary"
							type="submit"
							isDestructive={ question.is_destructive }
							isBusy={ isSending }
							disabled={ isSending || ! isComplete }
						>
							{ items.length
								? sprintf(
										/* translators: 1: A verb, such as "Change". 2: Number of things. */
										__( '%1$s (%2$d)' ),
										verb,
										selected.length
									)
								: verb }
						</WCButton>
						<WCButton
							__next40pxDefaultSize
							accessibleWhenDisabled
							disabled={ isSending }
							variant="secondary"
							onClick={ decline }
						>
							{ fields.length
								? __( 'Do not answer' )
								: __( 'No' ) }
						</WCButton>
						{ ! isBoolean && ! fields.length && (
							<WCButton
								__next40pxDefaultSize
								accessibleWhenDisabled
								disabled={ isSending }
								variant="tertiary"
								onClick={ () => setReason( '' ) }
							>
								{ __( 'Something else' ) }
							</WCButton>
						) }
					</>
				) : (
					<>
						<WCButton
							__next40pxDefaultSize
							accessibleWhenDisabled
							variant="primary"
							onClick={ decline }
							disabled={ isSending || ! reason.trim() }
						>
							{ __( 'Send' ) }
						</WCButton>
						<WCButton
							__next40pxDefaultSize
							accessibleWhenDisabled
							disabled={ isSending }
							variant="tertiary"
							onClick={ () => setReason( null ) }
						>
							{ __( 'Cancel' ) }
						</WCButton>
					</>
				) }
			</div>
			{ error && (
				<p className="admin-app__request-error" role="alert">
					{ error }
				</p>
			) }
		</form>
	);
}
