import { Button as WCButton } from '@wordpress/components';
import { useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { envelope } from '@wordpress/icons';
import { AdminScreen, useAdminScreen } from '@wordpress/routes-admin-app';
import { CheckboxControl, EmptyState } from '@wordpress/ui';
import { HiddenFields } from '../meta-boxes/hidden-fields';
import { Section } from '../tools/section';
import type { ToolProps } from '../tools/types';
import { useForms } from '../use-forms';
import type { DeleteSite } from './types';

/** The button is in the footer, outside of the form. */
const FORM_ID = 'admin-app-delete-site';

/**
 * Asks WordPress to delete the current site. The site stays until someone clicks the link in the
 * email that WordPress sends.
 *
 * @param props
 * @param props.screen The data of the screen.
 * @param props.tool   The site and the form.
 */
export function DeleteSiteScreen( { screen, tool }: ToolProps< DeleteSite > ) {
	const { site, address, texts, isSent, fields, confirmation, button } = tool;
	const admin = useAdminScreen( screen );
	const ref = useRef< HTMLDivElement >( null );
	useForms( ref, screen, admin );
	const [ isConfirmed, setIsConfirmed ] = useState( false );

	const submitButton = (
		<WCButton
			variant="primary"
			isDestructive
			type="submit"
			form={ FORM_ID }
			size="compact"
			disabled={ ! isConfirmed }
			accessibleWhenDisabled
			isBusy={ admin.isNavigating }
		>
			{ button }
		</WCButton>
	);

	return (
		<AdminScreen admin={ admin } footer={ ! isSent && submitButton }>
			<div ref={ ref } className="admin-app__tool">
				{ isSent ? (
					<EmptyState.Root className="admin-app__email-sent">
						<EmptyState.Icon icon={ envelope } />
						<EmptyState.Title>
							{ __( 'Check your email' ) }
						</EmptyState.Title>
						{ texts.map( ( text ) => (
							<EmptyState.Description key={ text }>
								{ text }
							</EmptyState.Description>
						) ) }
					</EmptyState.Root>
				) : (
					<div className="admin-app__sections">
						<Section title={ site } description={ address }>
							<form
								id={ FORM_ID }
								className="admin-app__delete-site"
								method="post"
								name="deletedirect"
							>
								<HiddenFields fields={ fields } />
								{ texts.map( ( text ) => (
									<p key={ text }>{ text }</p>
								) ) }
								<CheckboxControl
									label={ confirmation }
									checked={ isConfirmed }
									onCheckedChange={ setIsConfirmed }
								/>
								{ isConfirmed && (
									<input
										type="hidden"
										name="confirmdelete"
										value="1"
									/>
								) }
							</form>
						</Section>
					</div>
				) }
			</div>
		</AdminScreen>
	);
}
