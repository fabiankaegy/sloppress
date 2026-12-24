'use client';

import { Button as WCButton } from '@wordpress/components';
import { RawHTML } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	AdminScreen,
	showMessage,
	useAdminScreen,
} from '@wordpress/routes-admin-app';
import { copy } from '../tools/copy';
import { Section } from '../tools/section';
import type { ToolProps } from '../tools/types';
import type { NetworkSetup } from './types';
/* eslint-disable @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import '../style.css';
import '../content.css';
import '../tools/style.css';
import './style.css';
/* eslint-enable @wordpress/no-non-module-stylesheet-imports */

function Code( { label, code }: { label: string; code: string } ) {
	return (
		<figure className="admin-app__setup-code">
			<figcaption>
				{ label }
				<WCButton
					variant="tertiary"
					size="compact"
					onClick={ async () => {
						try {
							await copy( code );
							showMessage( __( 'Copied.' ) );
						} catch {
							showMessage(
								__(
									'The browser did not copy it. Select the text and copy it.'
								)
							);
						}
					} }
				>
					{ __( 'Copy' ) }
				</WCButton>
			</figcaption>
			{ /* Keyboards can scroll it. */ }
			{  }
			<pre tabIndex={ 0 }>{ code }</pre>
		</figure>
	);
}

/**
 * The changes to the files of WordPress that turn it into a network.
 *
 * @param props
 * @param props.screen The data of the screen.
 * @param props.tool   The steps.
 */
export function SetupScreen( { screen, tool }: ToolProps< NetworkSetup > ) {
	const { intro, steps, outro } = tool;
	const admin = useAdminScreen( screen );
	return (
		<AdminScreen admin={ admin }>
			<div className="admin-app__tool">
				<div className="admin-app__setup-text">
					{ intro.map( ( html ) => (
						<RawHTML key={ html }>{ `<p>${ html }</p>` }</RawHTML>
					) ) }
				</div>
				<div className="admin-app__sections">
					{ steps.map( ( { parts }, index ) => (
						<Section
							key={ index }
							title={ sprintf(
								/* translators: %d: Number of the step. */
								__( 'Step %d' ),
								index + 1
							) }
						>
							{ parts.map( ( part, partIndex ) =>
								'code' in part ? (
									<Code key={ partIndex } { ...part } />
								) : (
									<RawHTML
										key={ partIndex }
									>{ `<p>${ part.html }</p>` }</RawHTML>
								)
							) }
						</Section>
					) ) }
				</div>
				<div className="admin-app__setup-text">
					{ outro.map( ( html ) => (
						<RawHTML key={ html }>{ `<p>${ html }</p>` }</RawHTML>
					) ) }
				</div>
			</div>
		</AdminScreen>
	);
}
