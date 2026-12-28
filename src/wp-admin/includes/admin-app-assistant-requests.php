<?php
/**
 * Admin app: the page with everything that somebody has asked the assistant.
 *
 * It is the large size of the panel, see `assistant.php`. It also works when no AI is connected anymore, because people
 * can still read, download and delete their own words then. It is in no menu: the panel and the command palette lead to it.
 *
 * The component is in `gutenberg/routes/admin-screen/assistant-requests/`.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Adds the page, and the command that opens it.
 */
function wp_admin_app_add_assistant_requests_page() {
	wp_register_admin_app_page(
		'assistant',
		array(
			'parent'     => 'admin.php',
			'title'      => __( 'Assistant' ),
			'capability' => 'read',
			'script'     => 'wp-admin-app-assistant-requests',
			'data'       => 'wp_admin_app_get_assistant_requests_screen',
		)
	);
	wp_register_command(
		'core/assistant-requests',
		array(
			'label'      => __( 'Assistant' ),
			'url'        => admin_url( 'admin.php?page=assistant' ),
			'capability' => 'read',
			'keywords'   => array( __( 'AI' ), __( 'requests' ), __( 'conversations' ), __( 'chat' ), __( 'history' ) ),
		)
	);
}
add_action( 'admin_menu', 'wp_admin_app_add_assistant_requests_page' );

/**
 * Registers what the page can ask for.
 */
function wp_admin_app_register_assistant_requests_functions() {
	wp_register_admin_app_function(
		'assistant/get-requests',
		array(
			'callback'            => 'wp_admin_app_get_assistant_requests',
			'permission_callback' => static fn() => current_user_can( 'read' ),
			'is_readonly'         => true,
		)
	);
}
add_action( 'admin_init', 'wp_admin_app_register_assistant_requests_functions' );

/**
 * Returns the data of the page. Only the person who is logged in gets their own requests.
 *
 * @return array {
 *     The data.
 *
 *     @type array[] $requests See wp_admin_app_get_assistant_requests().
 *     @type bool    $canAsk   Whether an AI is connected, and the user can use it.
 * }
 */
function wp_admin_app_get_assistant_requests_screen() {
	return array(
		'requests' => wp_admin_app_get_assistant_requests(),
		'canAsk'   => wp_can_ask_assistant(),
	);
}

/**
 * Returns the newest requests of the current user, with the number of suggestions that wait in each one.
 *
 * @return array[] The requests, with `decide` for that number. See WP_Conversation::get_list().
 */
function wp_admin_app_get_assistant_requests() {
	// More than anybody reads, and still one query.
	$requests = WP_Conversation::get_list( 1000 );
	$waiting  = array();
	if ( $requests ) {
		foreach ( wp_get_proposals( array( 'author' => get_current_user_id() ) ) as $proposal ) {
			$source             = _wp_get_proposal_meta( $proposal )['source'];
			$waiting[ $source ] = ( $waiting[ $source ] ?? 0 ) + 1;
		}
	}
	foreach ( $requests as $index => $request ) {
		// The same as in WP_AI_Client_Run_Agent::run_as_ai(). A test compares them.
		$source                       = _wp_get_proposal_source(
			array(
				array(
					'type' => 'ai',
					'id'   => "run-{$request['id']}",
				),
			)
		);
		$requests[ $index ]['decide'] = $waiting[ $source ] ?? 0;
	}
	return $requests;
}

/**
 * Prints the row of the profile that leads to the page. Only for the person themself, because nobody else can read it.
 *
 * It is also there without an AI: the words of the person stay until they delete them.
 *
 * @param WP_User $user The user.
 */
function wp_admin_app_print_assistant_requests_row( $user ) {
	$count = get_current_user_id() === $user->ID ? WP_Run_Store::count_conversations( $user->ID )['count'] : 0;
	if ( ! $count ) {
		return;
	}
	?>
	<tr class="user-assistant-requests-wrap" id="assistant-requests">
		<th><?php esc_html_e( 'Assistant' ); ?></th>
		<td>
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=assistant' ) ); ?>">
				<?php
				/* translators: %s: Number of requests. */
				echo esc_html( sprintf( __( 'Requests to the assistant: %s' ), number_format_i18n( $count ) ) );
				?>
			</a></p>
		</td>
	</tr>
	<?php
}
