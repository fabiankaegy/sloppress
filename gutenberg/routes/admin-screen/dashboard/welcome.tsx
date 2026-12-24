import { Button as WCButton } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { brush, close, Icon, layout, pencil } from '@wordpress/icons';
import { ServerHtml } from '../server-html';
import type { WelcomeData } from './types';

interface Step {
	icon: typeof brush;
	title: string;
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
		title: __( 'Author rich content with blocks and patterns' ),
		text: __(
			'Block patterns are pre-configured block layouts. Use them to get inspired or create new pages in a flash.'
		),
		label: __( 'Add a new page' ),
		href: `${ adminUrl }post-new.php?post_type=page`,
	},
	...( isBlockTheme
		? [
				{
					icon: layout,
					title: __( 'Customize your entire site with block themes' ),
					text: __(
						'Design everything on your site — from the header down to the footer, all using blocks and patterns.'
					),
					label: __( 'Edit templates' ),
					href: `${ adminUrl }themes.php?page=templates`,
				},
				{
					icon: brush,
					title: __(
						'Switch up your site’s look & feel with Styles'
					),
					text: __(
						'Tweak your site, or give it a whole new look! Get creative — how about a new color palette or font?'
					),
					label: __( 'Edit styles' ),
					href: `${ adminUrl }themes.php?page=styles`,
				},
			]
		: [
				{
					icon: layout,
					title: __( 'Start Customizing' ),
					text: __(
						'Configure your site’s logo, header, menus, and more in the Customizer.'
					),
					label: __( 'Open the Customizer' ),
					href: customizeUrl,
				},
				{
					icon: brush,
					title: __( 'Discover a new way to build your site.' ),
					text: __(
						'There is a new kind of WordPress theme, called a block theme, that lets you build the site you’ve always wanted — with blocks and styles.'
					),
					label: __( 'Learn about block themes' ),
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
					<div className="admin-app__welcome-banner">
						<div
							aria-hidden="true"
							dangerouslySetInnerHTML={ {
								__html: panel.background,
							} }
						/>
						<h2>{ __( 'Welcome to WordPress!' ) }</h2>
						<a href="about.php">
							{ sprintf(
								/* translators: %s: Current WordPress version. */
								__( 'Learn more about the %s version.' ),
								panel.version
							) }
						</a>
					</div>
					<ul>
						{ getSteps( panel, adminUrl ).map(
							( { icon, title, text, label, href } ) => (
								<li key={ title }>
									<Icon icon={ icon } />
									<div>
										<h3>{ title }</h3>
										<p>{ text }</p>
										{ href && (
											<a href={ href }>{ label }</a>
										) }
									</div>
								</li>
							)
						) }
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
