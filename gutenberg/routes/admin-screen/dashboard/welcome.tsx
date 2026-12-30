import { Button as WCButton } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { brush, close, Icon, layout, pencil } from '@wordpress/icons';
import { ServerHtml } from '../server-html';
import type { WelcomeData } from './types';

interface Step {
	icon: typeof brush;
	text: string;
	label: string;
	href: string | null;
}

const getSteps = (
	{ isBlockTheme, customizeUrl }: WelcomeData,
	adminUrl: string
): Step[] => [
	{
		icon: pencil,
		label: __( 'Add a new page' ),
		text: __(
			'Block patterns are pre-configured block layouts. Use them to get inspired or create new pages in a flash.'
		),
		href: `${ adminUrl }post-new.php?post_type=page`,
	},
	...( isBlockTheme
		? [
				{
					icon: layout,
					label: __( 'Edit templates' ),
					text: __(
						'Design everything on your site — from the header down to the footer, all using blocks and patterns.'
					),
					href: `${ adminUrl }themes.php?page=templates`,
				},
				{
					icon: brush,
					label: __( 'Edit styles' ),
					text: __(
						'Tweak your site, or give it a whole new look! Get creative — how about a new color palette or font?'
					),
					href: `${ adminUrl }themes.php?page=styles`,
				},
			]
		: [
				{
					icon: layout,
					label: __( 'Open the Customizer' ),
					text: __(
						'Configure your site’s logo, header, menus, and more in the Customizer.'
					),
					href: customizeUrl,
				},
				{
					icon: brush,
					label: __( 'Learn about block themes' ),
					text: __(
						'There is a new kind of WordPress theme, called a block theme, that lets you build the site you’ve always wanted — with blocks and styles.'
					),
					href: __(
						'https://wordpress.org/documentation/article/block-themes/'
					),
				},
			] ),
];

/**
 * The first steps with a new site.
 *
 * @param props
 * @param props.panel     What it leads to. Null when a plugin has its own panel.
 * @param props.html      The markup of that.
 * @param props.adminUrl  The URL of the admin of the site.
 * @param props.onDismiss Hides it.
 */
export function Welcome( {
	panel,
	html,
	adminUrl,
	onDismiss,
}: {
	panel: WelcomeData | null;
	html?: string;
	adminUrl: string;
	onDismiss: () => void;
} ) {
	return (
		<section
			className={ `admin-app__welcome ${ panel ? 'is-core' : '' }`.trim() }
			aria-label={ __( 'Welcome' ) }
		>
			<WCButton
				className="admin-app__welcome-dismiss"
				size="compact"
				icon={ close }
				label={ __( 'Dismiss the welcome panel' ) }
				onClick={ onDismiss }
			/>
			{ panel ? (
				<>
					<header>
						<h2>{ __( 'Welcome to WordPress!' ) }</h2>
						<a href="about.php">
							{ sprintf(
								/* translators: %s: Current WordPress version. */
								__( 'Learn more about the %s version.' ),
								panel.version
							) }
						</a>
					</header>
					<ul>
						{ getSteps( panel, adminUrl )
							.filter( ( { href } ) => href )
							.map( ( { icon, label, text, href } ) => (
								<li key={ label }>
									<Icon icon={ icon } />
									<div>
										<a href={ href! }>{ label }</a>
										<p>{ text }</p>
									</div>
								</li>
							) ) }
					</ul>
				</>
			) : (
				<ServerHtml
					name="welcome-panel"
					className="welcome-panel"
					html={ html ?? '' }
				/>
			) }
		</section>
	);
}
