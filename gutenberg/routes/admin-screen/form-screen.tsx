import { Page } from '@wordpress/admin-ui';
import { Button as WCButton } from '@wordpress/components';
import { useCallback, useEffect, useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { privateApis as routePrivateApis } from '@wordpress/route';
import { unlock } from '@wordpress/routes-lock-unlock';
import { useEvent } from '@wordpress/compose';
import { useRun } from './actions';
import { FormModal, getForms } from './form-modal';
import { canSubmit, getRequest, ServerForm } from './form';
import {
	AdminNotices,
	getNavigation,
	getTitle,
	getTitleActions,
	HeaderActions,
} from './header';
import { isListScreen } from './list-config';
import { getFormId, type ParsedForm } from './parse-form';
import { Description } from './section';
import styles from './style.module.css';
import type { AdminScreen } from './types';

const { useBlocker } = unlock( routePrivateApis );

function getButtonLabel( button: HTMLElement ) {
	return button instanceof HTMLInputElement
		? button.value
		: button.textContent?.trim();
}

/**
 * Shows the form of a screen.
 *
 * @param props
 * @param props.screen The screen.
 * @param props.parsed The form.
 */
export function FormScreen( {
	screen,
	parsed,
}: {
	screen: AdminScreen;
	parsed: ParsedForm;
} ) {
	const [ isDirty, setIsDirty ] = useState( false );
	const { run, isBusy } = useRun();
	const onChange = useCallback( () => setIsDirty( true ), [] );
	useEffect( () => setIsDirty( false ), [ parsed ] );
	useBlocker( {
		shouldBlockFn: () =>
			isDirty &&
			! isBusy &&
			// eslint-disable-next-line no-alert -- The same question as when the page closes.
			! window.confirm(
				__(
					'You have unsaved changes. If you leave, they will be lost.'
				)
			),
		enableBeforeUnload: () => isDirty && ! isBusy,
	} );

	const buttons = useMemo(
		() =>
			parsed.buttons.map( ( button ) => ( {
				button,
				label: getButtonLabel( button ),
			} ) ),
		[ parsed ]
	);
	const otherForms = useMemo(
		() => getForms( screen ).filter( ( form ) => form !== parsed.form ),
		[ screen, parsed ]
	);
	const { form: layout } = screen.data;
	const hasLayout = ! Array.isArray( layout );

	const send = ( form: HTMLFormElement, button?: HTMLElement ) =>
		run( () => screen.submit( ...getRequest( form, button ) ) );
	const submit = ( button?: HTMLElement ) => {
		if ( ! isBusy && canSubmit( parsed.form, button ) ) {
			void send( parsed.form, button );
		}
	};

	// The buttons of the original form, and the ones of plugins.
	const onSubmit = useEvent( ( event: SubmitEvent ) => {
		if ( event.isTrusted && ! event.defaultPrevented ) {
			event.preventDefault();
			submit( event.submitter ?? undefined );
		}
	} );
	useEffect( () => {
		parsed.form.addEventListener( 'submit', onSubmit );
		return () => parsed.form.removeEventListener( 'submit', onSubmit );
	}, [ parsed, onSubmit ] );

	return (
		<Page
			className={ styles[ 'long-page' ] }
			title={ getTitle( screen ) }
			navigation={ getNavigation( screen ) }
			subTitle={
				hasLayout && layout.description ? (
					<Description
						text={ layout.description }
						link={ layout.link }
					/>
				) : undefined
			}
			actions={
				<HeaderActions
					screen={ screen }
					actions={ getTitleActions( screen.content ) }
				>
					{ otherForms.map( ( form ) => (
						<FormModal
							key={ getFormId( form ) }
							form={ form }
							screen={ screen }
						/>
					) ) }
				</HeaderActions>
			}
		>
			<AdminNotices notices={ screen.notices } />
			<form
				className={ styles.form }
				onSubmit={ ( event ) => {
					event.preventDefault();
					if ( event.target === event.currentTarget ) {
						submit( parsed.buttons[ 0 ] );
					} else {
						// Another form of the screen, in the markup of a field.
						void send(
							event.target as HTMLFormElement,
							( event.nativeEvent as SubmitEvent ).submitter ??
								undefined
						);
					}
				} }
			>
				<div className={ styles.sections }>
					<ServerForm parsed={ parsed } onChange={ onChange } />
				</div>
				<footer className={ styles.footer }>
					{ buttons
						.map( ( { button, label }, index ) => (
							<WCButton
								key={ label }
								__next40pxDefaultSize
								variant={ index === 0 ? 'primary' : 'tertiary' }
								type={ index === 0 ? 'submit' : 'button' }
								isBusy={ isBusy && index === 0 }
								disabled={
									isBusy ||
									( index === 0 &&
										! isDirty &&
										! isListScreen( screen ) )
								}
								accessibleWhenDisabled
								onClick={
									index === 0
										? undefined
										: () => submit( button )
								}
							>
								{ label }
							</WCButton>
						) )
						.reverse() }
				</footer>
			</form>
		</Page>
	);
}
