'use client';

import { Button as WCButton } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	AdminScreen,
	canShowAgain,
	useAdminScreen,
} from '@wordpress/routes-admin-app';
import { Progress } from '@wordpress/ui';
import { PluginSections, Section } from '../tools/section';
import type { ToolProps } from '../tools/types';
import type { NetworkUpgrade } from './types';
/* eslint-disable @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import '../style.css';
import '../content.css';
import '../tools/style.css';
import './style.css';
/* eslint-enable @wordpress/no-non-module-stylesheet-imports */

const FIRST_STEP = 'upgrade.php?action=upgrade';

/**
 * Updates the databases of all sites, a few with each request. When one does not work, the
 * others wait until someone tries again.
 *
 * @param props
 * @param props.screen The data of the screen.
 * @param props.tool   How far the update is.
 */
export function UpgradeScreen( { screen, tool }: ToolProps< NetworkUpgrade > ) {
	const admin = useAdminScreen( screen );
	const { submit } = admin;
	const { isNeeded, isRunning, total, done, sites, next, sections } = tool;
	const [ isStarted, setIsStarted ] = useState( isRunning );
	const [ failedStep, setFailedStep ] = useState< string >();
	const isBusy = isStarted && ! failedStep && ( ! isRunning || !! next );

	// The answer to a step has the URL of the next one.
	useEffect( () => {
		if ( isRunning && next && isStarted ) {
			let isCurrent = true;
			void submit( ( send ) => send( next ) ).then( ( isDone ) => {
				if ( ! isDone && isCurrent ) {
					setFailedStep( next );
				}
			} );
			return () => {
				isCurrent = false;
			};
		}
		return undefined;
	}, [ isRunning, isStarted, next, submit ] );

	const start = async ( step: string ) => {
		if ( ! canShowAgain() ) {
			window.location.assign( step );
			return;
		}
		setFailedStep( undefined );
		setIsStarted( true );
		if ( ! ( await submit( ( send ) => send( step ) ) ) ) {
			setFailedStep( step );
		}
	};

	let label: string = isNeeded
		? sprintf(
				/* translators: %d: Number of sites. */
				_n( 'Update %d site', 'Update %d sites', total ),
				total
			)
		: __( 'Update again' );
	if ( failedStep ) {
		label = __( 'Try again' );
	}
	let status: string = isNeeded
		? __( 'WordPress is newer than the databases of the sites.' )
		: __( 'The databases of all sites are up to date.' );
	if ( isBusy ) {
		status = sprintf(
			/* translators: 1: Number of sites that are done, 2: Number of sites. */
			__( 'Updated %1$d of %2$d sites. Keep this screen open.' ),
			Math.min( done, total ),
			total
		);
	}

	return (
		<AdminScreen admin={ admin }>
			<div className="admin-app__tool">
				<div className="admin-app__sections">
					<Section
						title={ __( 'Databases' ) }
						description={ __(
							'This can take a while for a large network. The sites work as usual in the meantime.'
						) }
					>
						<div className="admin-app__network-upgrade">
							<p role="status">{ status }</p>
							{ isBusy && (
								<Progress.Root
									value={ Math.min( done, total ) }
									max={ total }
									aria-label={ __( 'Update' ) }
								>
									<Progress.Track>
										<Progress.Indicator />
									</Progress.Track>
								</Progress.Root>
							) }
							{ sites.length > 0 && isStarted && (
								<ul>
									{ sites.map( ( site ) => (
										<li key={ site }>{ site }</li>
									) ) }
								</ul>
							) }
							<WCButton
								variant={
									isNeeded || failedStep
										? 'primary'
										: 'secondary'
								}
								size="compact"
								isBusy={ isBusy }
								disabled={ isBusy }
								accessibleWhenDisabled
								onClick={ () =>
									void start( failedStep ?? FIRST_STEP )
								}
							>
								{ label }
							</WCButton>
						</div>
					</Section>
					<PluginSections screen={ screen } sections={ sections } />
				</div>
			</div>
		</AdminScreen>
	);
}
