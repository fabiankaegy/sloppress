import { Button as WCButton } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	CheckboxControl,
	RadioGroupControl,
	Text,
	TextareaControl,
} from '@wordpress/ui';
import type { RequestQuestion as Question } from './types';

type Values = Record< string, string | boolean >;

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
		message,
		button,
		required = [],
		is_from_model: isFromModel,
	} = question;
	const fields = Object.entries( question.fields ?? {} );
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
		send( isBoolean ? true : { action: 'accept', content: values } );
	const decline = () =>
		send(
			isBoolean
				? false
				: {
						action: 'decline',
						...( reason?.trim() && { reason: reason.trim() } ),
					}
		);
	const isComplete = required.every(
		( name ) => values[ name ] !== undefined && values[ name ] !== ''
	);

	return (
		<form
			className="admin-app__request-question"
			onSubmit={ ( event ) => {
				event.preventDefault();
				accept();
			} }
		>
			<p className="admin-app__request-message" dir="auto">
				{ message }
			</p>
			{ isFromModel && (
				<Text className="admin-app__request-hint">
					{ __(
						'The assistant wrote this question. Never tell it a password.'
					) }
				</Text>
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
							{ button ||
								( fields.length
									? __( 'Answer' )
									: __( 'Allow' ) ) }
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
