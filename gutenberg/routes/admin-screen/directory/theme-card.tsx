import { __, _x, sprintf } from '@wordpress/i18n';
import { Icon, brush } from '@wordpress/icons';
import { ItemButton, type Run } from './item-button';
import type { Theme } from './types';

/**
 * The screenshot of a theme, or an icon for a theme without one.
 *
 * @param props
 * @param props.src The URL.
 */
export function Screenshot( { src }: { src: string } ) {
	return (
		<div className="admin-app__theme-screenshot">
			{ src ? (
				<img src={ src } alt="" loading="lazy" />
			) : (
				<Icon icon={ brush } size={ 48 } />
			) }
		</div>
	);
}

/**
 * Says who made a theme.
 *
 * @param author The name.
 */
export const getByline = ( author: string ) =>
	/* translators: %s: The author of a theme. */
	sprintf( __( 'By %s' ), author );

/**
 * A theme in the directory. The screenshot is first, because people choose a theme by it. A
 * click anywhere on the card opens the details, like the button with the name does.
 *
 * @param props
 * @param props.theme  The theme.
 * @param props.isBusy Whether its action runs.
 * @param props.onRun  Runs its action.
 * @param props.onOpen Opens its details.
 */
export function ThemeCard( {
	theme,
	isBusy,
	onRun,
	onOpen,
}: {
	theme: Theme;
	isBusy: boolean;
	onRun: Run;
	onOpen: ( slug: string ) => void;
} ) {
	const { slug, name, author, action } = theme;
	return (
		<li
			className="admin-app__card admin-app__theme-card"
			data-slug={ slug }
		>
			<Screenshot src={ theme.screenshot } />
			{ theme.isInstalled && ! action?.isActive && (
				<span className="admin-app__theme-badge">
					{ _x( 'Installed', 'theme' ) }
				</span>
			) }
			<div className="admin-app__theme-card-body">
				<div className="admin-app__card-heading">
					<h2>
						<button type="button" onClick={ () => onOpen( slug ) }>
							{ name }
						</button>
					</h2>
					{ author && <p>{ getByline( author ) }</p> }
				</div>
				<ItemButton
					action={ action }
					isBusy={ isBusy }
					onRun={ () => onRun( slug, name, action! ) }
				/>
			</div>
			{ theme.problem && (
				<p className="admin-app__plugin-note is-error">
					{ theme.problem }
				</p>
			) }
		</li>
	);
}
