import { Button as WCButton } from '@wordpress/components';
import { useRef } from '@wordpress/element';
import { __, isRTL, sprintf } from '@wordpress/i18n';
import { external } from '@wordpress/icons';
import {
	// eslint-disable-next-line @wordpress/use-recommended-components -- The admin has no other drawer.
	Drawer,
	Stack,
} from '@wordpress/ui';
import { ItemButton, type Run } from './item-button';
import { Rating } from './plugin-card';
import { getByline, Screenshot } from './theme-card';
import type { Theme } from './types';

/**
 * Says which version something needs.
 *
 * @param version The number, or an empty string.
 */
const getRequirement = ( version: string ) =>
	/* translators: %s: The number of a version. */
	version && sprintf( __( '%s or higher' ), version );

/**
 * Everything that the directory knows about a theme.
 *
 * @param props
 * @param props.theme       The theme, or undefined when the drawer is closed.
 * @param props.isBusy      Whether its action runs.
 * @param props.onRun       Runs its action.
 * @param props.onSearchTag Shows the themes with a tag.
 * @param props.onClose     Closes the drawer.
 */
export function ThemeDetails( {
	theme,
	isBusy,
	onRun,
	onSearchTag,
	onClose,
}: {
	theme?: Theme;
	isBusy: boolean;
	onRun: Run;
	onSearchTag: ( tag: string ) => void;
	onClose: () => void;
} ) {
	// The first control is below the screenshot, so the focus is on the drawer.
	const ref = useRef< HTMLDivElement >( null );
	return (
		<Drawer.Root
			open={ !! theme }
			onOpenChange={ ( isOpen ) => ! isOpen && onClose() }
			swipeDirection={ isRTL() ? 'left' : 'right' }
		>
			<Drawer.Popup size="large" ref={ ref } initialFocus={ ref }>
				{ theme && (
					<>
						<Drawer.Header>
							<Drawer.Title>{ theme.name }</Drawer.Title>
							<Drawer.CloseIconButton />
						</Drawer.Header>
						<Drawer.Content>
							<Stack
								direction="column"
								gap="xl"
								className="admin-app__plugin-details"
							>
								<Screenshot src={ theme.screenshot } />
								{ theme.author && (
									<span className="admin-app__plugin-author">
										{ getByline( theme.author ) }
									</span>
								) }
								{ theme.problem && (
									<p className="admin-app__plugin-note is-error">
										{ theme.problem }
									</p>
								) }
								<dl className="admin-app__plugin-facts">
									{ [
										[ __( 'Version' ), theme.version ],
										[ __( 'Last updated' ), theme.updated ],
										[
											__( 'Active installations' ),
											theme.installs,
										],
										[
											__( 'Rating' ),
											<Rating
												key="rating"
												rating={ theme.rating }
												ratingCount={
													theme.ratingCount
												}
											/>,
										],
										[
											__( 'Requires WordPress' ),
											getRequirement( theme.requires ),
										],
										[
											__( 'Requires PHP' ),
											getRequirement( theme.requiresPhp ),
										],
										[ __( 'Parent theme' ), theme.parent ],
									].map(
										( [ label, value ] ) =>
											value && (
												<div key={ label as string }>
													<dt>{ label }</dt>
													<dd>{ value }</dd>
												</div>
											)
									) }
								</dl>
								<p className="admin-app__theme-description">
									{ theme.description }
								</p>
								{ Object.keys( theme.tags ).length > 0 && (
									<div className="admin-app__theme-tags">
										<h3>{ __( 'Features' ) }</h3>
										<ul>
											{ Object.entries( theme.tags ).map(
												( [ tag, label ] ) => (
													<li key={ tag }>
														<WCButton
															variant="secondary"
															size="small"
															onClick={ () =>
																onSearchTag(
																	tag
																)
															}
														>
															{ label }
														</WCButton>
													</li>
												)
											) }
										</ul>
									</div>
								) }
							</Stack>
						</Drawer.Content>
						<Drawer.Footer className="admin-app__theme-footer">
							{ theme.url && (
								<WCButton
									variant="tertiary"
									size="compact"
									href={ theme.url }
									target="_blank"
									rel="noreferrer"
									icon={ external }
									iconPosition="right"
								>
									{ __( 'View on WordPress.org' ) }
								</WCButton>
							) }
							{ theme.livePreview && (
								<WCButton
									variant="secondary"
									size="compact"
									href={ theme.livePreview }
								>
									{ __( 'Live preview' ) }
								</WCButton>
							) }
							{ theme.previewUrl && ! theme.isInstalled && (
								<WCButton
									variant="secondary"
									size="compact"
									href={ theme.previewUrl }
									target="_blank"
									rel="noreferrer"
								>
									{ __( 'Preview' ) }
								</WCButton>
							) }
							<ItemButton
								action={ theme.action }
								isBusy={ isBusy }
								onRun={ ( action ) =>
									onRun( theme.slug, theme.name, action )
								}
							/>
						</Drawer.Footer>
					</>
				) }
			</Drawer.Popup>
		</Drawer.Root>
	);
}
