<?php
/**
 * Admin app: how to connect an app, step by step, for the apps that most people have.
 *
 * Settings → Connections shows it. The component is in
 * `gutenberg/routes/admin-screen/connect-app/`, and only draws what is here.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Registers what the steps need while they are open.
 */
function wp_admin_app_register_connect_app_functions() {
	wp_register_admin_app_function(
		'connect-app/find',
		array(
			'callback'            => 'wp_admin_app_find_new_connection',
			// Everyone only hears about their own.
			'permission_callback' => static fn() => current_user_can( 'read' ),
			'is_readonly'         => true,
		)
	);
}
add_action( 'admin_init', 'wp_admin_app_register_connect_app_functions' );

/**
 * Returns the app that the user has connected last, when it is a new one.
 *
 * @param mixed $last_id The newest connection that the browser knows.
 * @return array|null {
 *     The app, or null when there is no new one.
 *
 *     @type int      $id      The ID of the connection.
 *     @type string   $name    The name of the app.
 *     @type string[] $allowed What it may do.
 * }
 */
function wp_admin_app_find_new_connection( $last_id ) {
	$connection = WP_Connected_Apps::get_connections(
		array(
			'user_id' => get_current_user_id(),
			'number'  => 1,
		)
	)[0] ?? null;
	if ( ! $connection || $connection['id'] <= (int) $last_id ) {
		return null;
	}
	$scopes = wp_get_access_token_scopes();
	return array(
		'id'      => $connection['id'],
		'name'    => $connection['name'],
		'allowed' => array_map( static fn( $scope ) => $scopes[ $scope ]['label'], $connection['scopes'] ),
	);
}

/**
 * Returns how the user connects an app with this site.
 *
 * @return array {
 *     The data. See `ConnectAppData` in `gutenberg/routes/admin-screen/connect-app/types.ts`.
 *
 *     @type array[] $apps    The apps. Empty when nothing on this site is for apps.
 *     @type string  $current The app that the user has chosen last, or the first one that can reach the site.
 *     @type int     $lastId  The newest connection of the user.
 *     @type string  $idea    What to ask the app first. Empty when the site has no tools for that.
 * }
 */
function wp_admin_app_get_connect_app_guide() {
	$url  = wp_is_mcp_enabled() ? wp_get_mcp_url() : '';
	$apps = wp_admin_app_get_apps_to_connect( $url );
	$ids  = wp_list_pluck( $apps, 'id' );
	// These settings can not have a dash.
	$own  = str_replace( '_', '-', get_user_setting( 'connect_app' ) );
	$open = array_values( wp_list_pluck( wp_list_filter( $apps, array( 'problem' => '' ) ), 'id' ) );
	$last = WP_Connected_Apps::get_connections(
		array(
			'user_id' => get_current_user_id(),
			'number'  => 1,
		)
	);
	return array(
		'apps'    => $apps,
		'current' => in_array( $own, $ids, true ) ? $own : ( $open[0] ?? $ids[0] ?? '' ),
		'lastId'  => $last[0]['id'] ?? 0,
		'idea'    => $url ? __( 'Which drafts are waiting for review?' ) : '',
	);
}

/**
 * Returns why an app that runs on the internet can not get to an address.
 *
 * @access private
 *
 * @param string $url The address.
 * @return string 'local', 'insecure', 'port', or an empty string when it can.
 */
function _wp_admin_app_get_reach_problem( $url ) {
	$parts = wp_parse_url( $url );
	$host  = strtolower( trim( $parts['host'] ?? '', '[]' ) );
	$is_ip = (bool) filter_var( $host, FILTER_VALIDATE_IP );
	if ( $is_ip
		? ! filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE )
		: ! str_contains( $host, '.' ) || preg_match( '/\.(localhost|local|test|internal|lan|home\.arpa|invalid|example)$/', $host )
	) {
		return 'local';
	}
	if ( 'https' !== ( $parts['scheme'] ?? '' ) ) {
		return 'insecure';
	}
	return isset( $parts['port'] ) && 443 !== $parts['port'] ? 'port' : '';
}

/**
 * Whether an address can be in a command that people copy into a terminal.
 *
 * WordPress allows `$( )`, `;` and quotes in the address of the site, and a shell runs `$( )` between double quotes, too. So
 * somebody who can change this address could run something on the computers of all people who connect an app.
 *
 * @access private
 *
 * @param string $url The address.
 * @return bool Whether it has only characters that no shell knows.
 */
function _wp_admin_app_is_safe_in_a_shell( $url ) {
	return 1 === preg_match( '~^https?://[A-Za-z0-9.:\[\]-]+(/[A-Za-z0-9._\~%/-]*)?(\?rest_route=/[A-Za-z0-9/_-]+)?$~D', $url );
}

/**
 * Returns the apps, each with its steps for this site.
 *
 * The steps are from the documentation of each app, read on 2026-12-26. Look there before you change one:
 *
 * - Claude: https://support.claude.com/en/articles/11175166 and, for the link,
 *   https://claude.com/docs/connectors/building/directory-vs-custom
 * - Claude Code: https://code.claude.com/docs/en/mcp
 * - ChatGPT: https://help.openai.com/en/articles/12584461 and
 *   https://developers.openai.com/apps-sdk/deploy/connect-chatgpt
 * - Codex: https://learn.chatgpt.com/docs/extend/mcp
 * - Grok Build, which was Cursor until 2026-11-30: https://docs.grok.com/build/agents-window/mcp and
 *   https://docs.grok.com/build/agents-window/mcp/install-links
 * - VS Code: https://code.visualstudio.com/docs/agent-customization/mcp-servers and, for the link,
 *   https://code.visualstudio.com/api/extension-guides/ai/mcp
 *
 * @param string $url The address of the MCP server. Empty when it is off.
 * @return array[] The apps. See the filter {@see 'wp_connect_app_presets'}.
 */
function wp_admin_app_get_apps_to_connect( $url ) {
	$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	// Apps want a short name without spaces. One in another script has nothing left.
	$name = trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( remove_accents( $site ) ) ), '-' );
	// A long one ends after a whole word.
	$name  = strlen( $name ) > 32 ? preg_replace( '/-[^-]*$/', '', substr( $name, 0, 33 ) ) : $name;
	$name  = '' !== $name ? substr( $name, 0, 32 ) : 'my-site';
	$login = __( 'Your browser opens this site. Log in, and choose what the app may do.' );
	$apps  = array();

	// An app that leads people here needs a server for the login, of WordPress or of a company.
	if ( $url && wp_get_protected_resource_authorization_servers( array( 'route' => '/wp/v2/mcp' ) ) ) {
		$apps = array(
			array(
				'id'       => 'claude',
				'name'     => 'Claude',
				'host'     => 'claude.ai',
				'logo'     => 'anthropic',
				'about'    => __( 'Web and desktop app' ),
				'is_cloud' => true,
				'note'     => __( 'In a team, an owner adds it for everyone first. The free plan can have one site.' ),
				'steps'    => array(
					array(
						'text' => __( 'Claude opens with the address of this site filled in. Check it, and add it.' ),
						'link' => array(
							'label' => __( 'Add to Claude' ),
							'url'   => 'https://claude.ai/customize/connectors?modal=add-custom-connector&connectorName=' . rawurlencode( $site ) . '&connectorUrl=' . rawurlencode( $url ),
						),
					),
					array( 'text' => __( 'Choose “Connect” there. It leads you here to log in, and to choose what the app may do.' ) ),
					array(
						'text' => __( 'Without the button: in Claude, open Customize → Connectors, add a custom connector, and enter this address.' ),
						'code' => $url,
					),
				),
			),
			array(
				'id'    => 'claude-code',
				'name'  => 'Claude Code',
				'about' => __( 'Terminal' ),
				'steps' => array(
					array(
						'text' => __( 'Paste this into a terminal, and press Enter.' ),
						// One line, because the first command can take away the second one. A semicolon also works in PowerShell.
						'code' => "claude mcp add --transport http --scope user $name \"$url\"; claude mcp login $name",
					),
					array( 'text' => $login ),
					array(
						'text' => __( 'Start Claude Code, and ask it something about your site.' ),
					),
				),
			),
			array(
				'id'       => 'chatgpt',
				'name'     => 'ChatGPT',
				'host'     => 'chatgpt.com',
				'logo'     => 'openai',
				'about'    => __( 'Web' ),
				'is_cloud' => true,
				'note'     => __( 'You need ChatGPT Business, Enterprise or Edu. In Business, only admins and owners can add a site.' ),
				'steps'    => array(
					array(
						'text' => __( 'Choose the plus button there, and then “Add custom MCP server”.' ),
						'link' => array(
							'label' => __( 'Open plugins in ChatGPT' ),
							'url'   => 'https://chatgpt.com/plugins',
						),
					),
					array(
						'text' => __( 'Enter this address, and choose “Create as a plugin”.' ),
						'code' => $url,
					),
					array( 'text' => __( 'Install the plugin. It leads you here to log in. In a new chat, type @ to choose it.' ) ),
				),
			),
			array(
				'id'    => 'codex',
				'name'  => 'Codex',
				'about' => __( 'Terminal and desktop app' ),
				'steps' => array(
					array(
						'text' => __( 'Paste this into a terminal, and press Enter.' ),
						'code' => "codex mcp add $name --url \"$url\"",
					),
					array( 'text' => $login ),
					array( 'text' => __( 'Start Codex, and ask it something about your site. The ChatGPT desktop app has it too, after a restart.' ) ),
				),
			),
			array(
				'id'    => 'grok-build',
				'name'  => 'Grok Build',
				'about' => __( 'Editor, formerly Cursor' ),
				'words' => 'Cursor',
				'steps' => array(
					array(
						'text' => __( 'The app opens with this site filled in. Check it, and install it.' ),
						'link' => array(
							'label' => __( 'Add to Grok Build' ),
							'url'   => 'cursor://anysphere.cursor-deeplink/mcp/install?name=' . rawurlencode( $name ) . '&config=' . rawurlencode( base64_encode( wp_json_encode( array( 'url' => $url ), JSON_UNESCAPED_SLASHES ) ) ),
						),
					),
					array( 'text' => __( 'Log in when it asks. It leads you here, where you choose what the app may do.' ) ),
					array(
						'text' => __( 'Without the button: put this into the file ~/.cursor/mcp.json.' ),
						'code' => wp_json_encode( array( 'mcpServers' => array( $name => array( 'url' => $url ) ) ), JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT ),
					),
				),
			),
			array(
				'id'    => 'vscode',
				'name'  => 'VS Code',
				'about' => __( 'Editor, with Copilot' ),
				'steps' => array(
					array(
						'text' => __( 'VS Code opens with this site filled in. Check it, and install it.' ),
						'link' => array(
							'label' => __( 'Add to VS Code' ),
							'url'   => 'vscode:mcp/install?' . rawurlencode(
								wp_json_encode(
									array(
										'name' => $name,
										'type' => 'http',
										'url'  => $url,
									),
									JSON_UNESCAPED_SLASHES
								)
							),
						),
					),
					array( 'text' => __( 'Allow the login when it asks. It leads you here, where you choose what the app may do.' ) ),
					array(
						'text' => __( 'Without the button: run “MCP: Add Server” in VS Code, choose HTTP, and enter this address.' ),
						'code' => $url,
					),
				),
			),
		);
	}

	$other = wp_admin_app_get_other_app( $url, (bool) $apps );
	if ( ! _wp_admin_app_is_safe_in_a_shell( $url ) ) {
		$apps = array_filter( $apps, static fn( $app ) => ! in_array( $app['id'], array( 'claude-code', 'codex' ), true ) );
	}
	if ( $other ) {
		$apps[] = $other;
	}

	/**
	 * Filters the apps that people can choose when they connect one with this site.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $apps {
	 *     The apps, in their order.
	 *
	 *     @type string  $id       The ID, with small letters, digits and dashes.
	 *     @type string  $name     The name.
	 *     @type string  $about    Optional. A few words about where it runs.
	 *     @type bool    $is_cloud Optional. Whether it runs on the internet, so that it needs a public address with
	 *                             HTTPS. Default false.
	 *     @type string  $words    Optional. Other names that people look for, for the command palette.
	 *     @type string  $host     Optional. The host that the app belongs to. Only one that has proven that it is from there gets
	 *                             the logo.
	 *     @type string  $logo     Optional. The connector whose logo the app has.
	 *     @type string  $note     Optional. What someone needs for it, such as a plan.
	 *     @type array[] $steps {
	 *         Up to three steps. A button comes before the text, and what someone copies after it.
	 *
	 *         @type string $text The text.
	 *         @type array  $link Optional. The `label` and the `url` of a button or a link.
	 *         @type string $code Optional. What someone copies.
	 *     }
	 * }
	 * @param string  $url     The address for apps. Empty when the site has no server for MCP. Before you put it into a command,
	 *                         check its characters, because a shell can run a part of it.
	 * @param string  $name    A short name for the site, without spaces.
	 */
	$apps = apply_filters( 'wp_connect_app_presets', $apps, $url, $name );

	$problem = $url ? _wp_admin_app_get_reach_problem( $url ) : '';
	return array_map(
		static fn( $app ) => array(
			'id'      => $app['id'],
			'name'    => $app['name'],
			'about'   => $app['about'] ?? '',
			'note'    => $app['note'] ?? '',
			'words'   => $app['words'] ?? '',
			'host'    => $app['host'] ?? '',
			'logo'    => $app['logo'] ?? '',
			'steps'   => array_values( $app['steps'] ),
			'problem' => empty( $app['is_cloud'] ) ? '' : $problem,
		),
		array_values( $apps )
	);
}

/**
 * Returns the names of the apps, so that the command palette finds the screen by them.
 *
 * @return string The names, such as "Claude, Codex". Empty while apps may not connect.
 */
function wp_admin_app_get_words_of_apps() {
	if ( ! wp_can_apps_connect() ) {
		return '';
	}
	$words = array();
	foreach ( wp_admin_app_get_apps_to_connect( wp_is_mcp_enabled() ? wp_get_mcp_url() : '' ) as $app ) {
		array_push( $words, $app['name'], $app['words'] );
	}
	return implode( ', ', array_filter( $words ) );
}

/**
 * Returns the steps for an app that is not in the list: the address, or the addresses.
 *
 * @access private
 *
 * @param string $url       The address of the MCP server. Empty when it is off.
 * @param bool   $has_login Whether the app can lead people here to log in.
 * @return array|null The app, or null when nothing on this site is for apps.
 */
function wp_admin_app_get_other_app( $url, $has_login ) {
	$steps = array();
	if ( $url ) {
		$steps[] = array(
			'text' => __( 'Add this address in the app, where it is called a connector or an MCP server.' ),
			'code' => $url,
		);
	} else {
		// Plugins can have something for apps that is not MCP. The REST API is always there, but no app that people have uses it.
		$resources = wp_list_filter( wp_get_protected_resources(), array( 'route' => '/' ), 'NOT' );
		foreach ( array_slice( $resources, 0, 2 ) as $resource ) {
			$has_login = true;
			$steps[]   = array(
				/* translators: %s: What the address is for. */
				'text' => sprintf( __( 'Add this address in an app that supports it: %s.' ), $resource['title'] ),
				'code' => wp_get_protected_resource_url( $resource['route'] ),
			);
		}
	}
	if ( ! $steps ) {
		return null;
	}
	if ( $has_login ) {
		$steps[] = array( 'text' => __( 'It leads you here to log in, and to choose what it may do.' ) );
	}
	if ( wp_is_application_passwords_available_for_user( get_current_user_id() ) ) {
		$password = array(
			'text' => $has_login
				? __( 'An app that can not do that needs your username and an application password.' )
				: __( 'The app also needs your username and an application password.' ),
			'link' => array(
				'label' => __( 'Create an application password' ),
				'url'   => admin_url( 'profile.php#application-passwords-section' ),
			),
		);
		$steps[]  = $password;
	}
	return array(
		'id'    => 'other',
		'name'  => __( 'Another app' ),
		'steps' => $steps,
	);
}
