import { __, _x, sprintf } from '@wordpress/i18n';
import { Icon, brush } from '@wordpress/icons';
import { Badge } from '@wordpress/ui';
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
 * What the user can do with a theme, or that it is there already.
 *
 * @param props
 * @param props.theme  The theme.
 * @param props.isBusy Whether its action runs.
 * @param props.isMain Whether it is the main button.
 * @param props.onRun  Runs its action.
 */
export function ThemeAction( {
	theme: { slug, name, action, isInstalled },
	isBusy,
	isMain,
	onRun,
}: {
	theme: Theme;
	isBusy: boolean;
	isMain?: boolean;
	onRun: Run;
} ) {
	if ( action?.isActive ) {
		return <Badge>{ action.label }</Badge>;
	}
	if ( ! action && isInstalled ) {
		return <Badge>{ _x( 'Installed', 'theme' ) }</Badge>;
	}
	return (
		<ItemButton
			action={ action }
			isBusy={ isBusy }
			isMain={ isMain }
			onRun={ ( current ) => onRun( slug, name, current ) }
		/>
	);
}

/**
 * The line below the name of a theme: what it is, or why it does not work here.
 *
 * @param props
 * @param props.theme             The theme.
 * @param props.theme.problem     Why it does not work here, if it does not.
 * @param props.theme.description What it is.
 */
export const ThemeLine = ( {
	theme: { problem, description },
}: {
	theme: { problem: string | null; description: string };
} ) => (
	<span className={ `admin-app__theme-line ${ problem ? 'is-error' : '' }` }>
		{ problem || description }
	</span>
);

/**
 * A theme in the directory. It looks like the card of an installed theme, which DataViews makes.
 * A click anywhere on the card opens the details, like the button with the name does.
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
	const { slug, name } = theme;
	return (
		<li
			className="admin-app__card admin-app__theme-card"
			data-slug={ slug }
		>
			<Screenshot src={ theme.screenshot } />
			<div className="admin-app__theme-card-body">
				<div className="admin-app__card-heading">
					<h2>
						<button type="button" onClick={ () => onOpen( slug ) }>
							{ name }
						</button>
					</h2>
					<ThemeLine theme={ theme } />
				</div>
				<ThemeAction
					theme={ theme }
					isBusy={ isBusy }
					onRun={ onRun }
				/>
			</div>
		</li>
	);
}
