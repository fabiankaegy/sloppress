import { useLayoutEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { arrowUp } from '@wordpress/icons';
import { Button, IconButton } from '@wordpress/ui';
import type { RefObject } from 'react';
import type { Assistant, AssistantState } from './conversation';
import { isOver } from './conversation';
import type { Context } from './types';

const MAX_HEIGHT = 160;

/**
 * Where the person writes. While it works, what they add counts from the next step.
 *
 * @param props
 * @param props.assistant  The conversation.
 * @param props.state      Its state.
 * @param props.getContext Returns what is open, or null when it does not count.
 * @param props.inputRef   The field.
 */
export function Field( {
	assistant,
	state,
	getContext,
	inputRef,
}: {
	assistant: Assistant;
	state: AssistantState;
	getContext: () => Context | null;
	inputRef: RefObject< HTMLTextAreaElement | null >;
} ) {
	const { draft, conversation, sendError } = state;
	const last = conversation?.turns.at( -1 );
	const isWorking = !! last && ! isOver( last.state );
	const boxRef = useRef< HTMLFormElement >( null );
	const canSend = !! draft.trim();
	let label: string = __( 'What do you want to know or change?' );
	if ( isWorking ) {
		label = __( 'Add something' );
	} else if ( conversation ) {
		label = __( 'Answer, or ask for something else' );
	}

	useLayoutEffect( () => {
		const input = inputRef.current!;
		input.style.height = 'auto';
		input.style.height = `${ Math.min( MAX_HEIGHT, input.scrollHeight ) }px`;
	}, [ draft, inputRef ] );

	const send = () => {
		if ( canSend ) {
			void assistant.send( draft.trim(), getContext() ?? undefined );
			inputRef.current?.focus();
		}
	};
	return (
		<div className="assistant__bottom">
			{ sendError && (
				<p className="assistant__note is-error" role="alert">
					{ sendError }
				</p>
			) }
			{ /* eslint-disable-next-line jsx-a11y/no-noninteractive-element-interactions -- Its padding belongs to the field. */ }
			<form
				ref={ boxRef }
				className="assistant__field"
				onSubmit={ ( event ) => {
					event.preventDefault();
					send();
				} }
				onMouseDown={ ( event ) => {
					if ( event.target === boxRef.current ) {
						event.preventDefault();
						inputRef.current?.focus();
					}
				} }
			>
				<textarea
					ref={ inputRef }
					rows={ 1 }
					dir="auto"
					value={ draft }
					placeholder={ label }
					aria-label={ label }
					onChange={ ( event ) =>
						assistant.setDraft( event.target.value )
					}
					onKeyDown={ ( event ) => {
						if (
							event.key === 'Enter' &&
							! event.shiftKey &&
							! event.nativeEvent.isComposing
						) {
							event.preventDefault();
							send();
						}
					} }
				/>
				{ isWorking && ! canSend ? (
					<Button
						size="compact"
						variant="outline"
						tone="neutral"
						onClick={ () => {
							void assistant.stop();
							inputRef.current?.focus();
						} }
					>
						{ __( 'Stop' ) }
					</Button>
				) : (
					<IconButton
						type="submit"
						size="compact"
						icon={ arrowUp }
						label={ __( 'Send' ) }
						disabled={ ! canSend }
					/>
				) }
			</form>
		</div>
	);
}
