<?php
/**
 * Abilities API: WP_Abilities_Content_Preview class.
 *
 * @package WordPress
 * @subpackage Abilities_API
 * @since 7.3.0
 */

declare( strict_types = 1 );

/**
 * Registers the abilities that show a content item to the person, in the app where they work with an agent.
 *
 * `core/content-preview` is for the agent. The other two are for its view: they get the page, and do what the person
 * decided there. Agents do not see them.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Abilities_Content_Preview {

	/**
	 * How long someone can approve what they see, in seconds.
	 *
	 * @since 7.3.0
	 * @var int
	 */
	private const APPROVAL_LIFETIME = HOUR_IN_SECONDS;

	/**
	 * Registers the abilities.
	 *
	 * Must run on the `wp_abilities_api_init` hook.
	 *
	 * @since 7.3.0
	 */
	public function register(): void {
		$post_types = array_values( get_post_types( array( 'show_in_abilities' => true ) ) );
		if ( ! $post_types ) {
			return;
		}
		$where = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'type', 'id' ),
			'properties'           => array(
				'type' => array(
					'type' => 'string',
					'enum' => $post_types,
				),
				'id'   => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
			),
		);

		wp_register_ability(
			'core/content-preview',
			array(
				'label'               => __( 'Show a Content Item' ),
				'description'         => __( 'Shows a post or page to the person as visitors would see it, with what changed marked. Call it once when a draft or a change is ready, so that they can check it. In apps that can show it, they approve it or ask for changes right there. In others, give them the links in the result.' ),
				'category'            => 'content',
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'where' ),
					'properties'           => array( 'where' => $where ),
				),
				'execute_callback'    => array( self::class, 'preview' ),
				'permission_callback' => array( self::class, 'check_permission' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'public'      => true,
					'view'        => array(
						'script'    => ABSPATH . WPINC . '/mcp/views/content-preview.js',
						'style'     => ABSPATH . WPINC . '/mcp/views/content-preview.css',
						'data'      => array( self::class, 'get_view_data' ),
						'csp'       => array( 'resources' => self::get_origins() ),
						'abilities' => array( 'core/content-preview-page', 'core/content-approve' ),
					),
				),
			)
		);

		$version = array(
			'type'    => 'string',
			'pattern' => '^[0-9a-f]{12}$',
		);
		wp_register_ability(
			'core/content-preview-page',
			array(
				'label'               => __( 'Get the Preview of a Content Item' ),
				'description'         => __( 'Returns the page of a preview for the view of `core/content-preview`.' ),
				'category'            => 'content',
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'where', 'version' ),
					'properties'           => array(
						'where'   => $where,
						'version' => $version,
						'before'  => $version,
					),
				),
				'execute_callback'    => array( self::class, 'get_page' ),
				'permission_callback' => array( self::class, 'check_permission' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);

		wp_register_ability(
			'core/content-approve',
			array(
				'label'               => __( 'Approve a Content Item' ),
				'description'         => __( 'Publishes what the person saw in the view of `core/content-preview`, or submits it for review.' ),
				'category'            => 'content',
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'where', 'approval' ),
					'properties'           => array(
						'where'    => $where,
						'approval' => array( 'type' => 'string' ),
					),
				),
				'execute_callback'    => array( self::class, 'approve' ),
				'permission_callback' => array( self::class, 'check_permission' ),
				// The person has agreed already: `approval` is only in the view, and counts for what they saw there.
				'needs_person'        => false,
				'meta'                => array(
					'annotations' => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);
	}

	/**
	 * Returns the addresses that the images and styles of a page come from.
	 *
	 * @since 7.3.0
	 *
	 * @return string[] The origins.
	 */
	private static function get_origins(): array {
		$origins = array();
		foreach ( array( home_url(), site_url(), content_url(), wp_get_upload_dir()['baseurl'], (string) get_avatar_url( 0 ) ) as $url ) {
			$parts = wp_parse_url( $url );
			if ( isset( $parts['scheme'], $parts['host'] ) ) {
				$origins[] = $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
			}
		}
		return array_values( array_unique( $origins ) );
	}

	/**
	 * Checks if the user can edit the item.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $input Input of the ability.
	 * @return bool Whether they can.
	 */
	public static function check_permission( $input ): bool {
		return is_array( $input ) && null !== self::get_post( $input );
	}

	/**
	 * Returns the item, if the user can edit it.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $input Input of the ability.
	 * @return WP_Post|null Post.
	 */
	private static function get_post( array $input ): ?WP_Post {
		$post = get_post( (int) ( $input['where']['id'] ?? 0 ) );
		return $post && ( $input['where']['type'] ?? '' ) === $post->post_type && 'trash' !== $post->post_status && current_user_can( 'edit_post', $post->ID ) ? $post : null;
	}

	/**
	 * Says what there is to see.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $input Input of the ability.
	 * @return array<string, mixed> Output of the ability.
	 */
	public static function preview( array $input ): array {
		require_once ABSPATH . WPINC . '/class-wp-content-preview.php';
		$post    = self::get_post( $input );
		$version = WP_Content_Preview::get_version( $post );
		$before  = self::get_version_before( $post, $version );
		$changes = array();
		if ( $before ) {
			$previous = WP_Content_Preview::get_post_with_version( $post, $before );
			$changes  = $previous ? ( new WP_Content_Preview( $post, $previous ) )->get_changes() : array();
		}
		$output = array(
			'title'      => $post->post_title,
			'status'     => $post->post_status,
			'version'    => $version,
			'previewUrl' => get_preview_post_link( $post ),
			'editUrl'    => get_edit_post_link( $post->ID, 'raw' ),
			'note'       => __( 'Only people who are logged in to the site can open these links.' ),
			'changes'    => array_map(
				static fn( array $change ): string => $change['type'] . ' ' . $change['name'] . ': ' . wp_html_excerpt( $change['text'], 80, '…' ),
				array_slice( $changes, 0, 20 )
			),
		);
		return $before && $changes ? $output + array( 'before' => $before ) : $output;
	}

	/**
	 * Returns the version to compare with: the one that the user saw last, or the one before the last change of an agent.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $post    Post.
	 * @param string  $version Its version.
	 * @return string The version, or an empty string.
	 */
	private static function get_version_before( WP_Post $post, string $version ): string {
		// When this is lost, only the marks are different.
		$key  = "content_shown_{$post->ID}_" . get_current_user_id();
		$seen = get_transient( $key );
		if ( is_array( $seen ) && $seen['version'] === $version ) {
			return $seen['before'];
		}
		$before = is_array( $seen ) ? $seen['version'] : '';
		if ( ! $before ) {
			foreach ( wp_get_post_revisions( $post->ID, array( 'numberposts' => 100 ) ) as $revision ) {
				if ( ! get_metadata( 'post', $revision->ID, '_change_summary', true ) && ! wp_is_post_autosave( $revision ) ) {
					$before = WP_Content_Preview::get_version( $revision );
					break;
				}
			}
			$before = $before === $version ? '' : $before;
		}
		set_transient( $key, compact( 'version', 'before' ), WEEK_IN_SECONDS );
		return $before;
	}

	/**
	 * Returns the page, and what the person can do with it.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $input Input of the ability.
	 * @return array<string, mixed>|WP_Error Output of the ability, or an error.
	 */
	public static function get_page( array $input ) {
		require_once ABSPATH . WPINC . '/class-wp-content-preview.php';
		$post  = self::get_post( $input );
		$shown = WP_Content_Preview::get_post_with_version( $post, $input['version'] );
		if ( ! $shown ) {
			return new WP_Error( 'content_not_found', __( 'This version is gone. Ask for a new preview.' ), array( 'status' => 404 ) );
		}
		// From before it is rendered. What changes in the meantime is not in the page.
		$approval = self::sign( $post, time() + self::APPROVAL_LIFETIME );
		$preview  = new WP_Content_Preview( $shown, isset( $input['before'] ) ? WP_Content_Preview::get_post_with_version( $post, $input['before'] ) : null );
		$html     = $preview->render();
		if ( is_wp_error( $html ) ) {
			return $html;
		}
		$is_current = $shown->ID === $post->ID;
		$is_public  = is_post_status_viewable( $post->post_status );
		$status     = get_post_status_object( $post->post_status );
		$type       = get_post_type_object( $post->post_type );
		$action     = $is_public || in_array( $post->post_status, array( 'future', 'private' ), true ) ? '' : ( current_user_can( 'publish_post', $post->ID ) ? 'publish' : ( 'pending' === $post->post_status ? '' : 'pending' ) );

		return array(
			'html'      => $html,
			'title'     => '' === $shown->post_title ? __( '(no title)' ) : $shown->post_title,
			'type'      => $type->labels->singular_name,
			'status'    => $status ? $status->label : $post->post_status,
			'isCurrent' => $is_current,
			'changes'   => $preview->get_changes(),
			'blocks'    => $preview->get_block_details(),
			'editUrl'   => get_edit_post_link( $post->ID, 'raw' ),
			'viewUrl'   => $is_public ? get_permalink( $post ) : '',
			'action'    => $is_current ? $action : '',
			'approval'  => $is_current && $action ? $approval : '',
		);
	}

	/**
	 * Returns what proves that a user saw a version.
	 *
	 * Only the view gets it, so an agent can not approve its own work in an app that follows the protocol. It only counts for
	 * this user and the post as it is now, for one hour, and only once, because publishing changes the post.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $post  Post.
	 * @param int     $until When it ends.
	 * @return string The text.
	 */
	private static function sign( WP_Post $post, int $until ): string {
		return "$until." . wp_hash( implode( '|', array( 'approve', get_current_user_id(), $post->ID, self::get_state( $post ), $until ) ), 'nonce', 'sha256' );
	}

	/**
	 * Returns a short text that is different as soon as anything about a post is.
	 *
	 * The version is only for its content. Other tools can change the image, the address or the author, and nobody has to agree
	 * to that for a draft. A pattern that the post uses is not in here.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $post Post.
	 * @return string The text.
	 */
	private static function get_state( WP_Post $post ): string {
		$keys  = array_merge( array( '_thumbnail_id', '_wp_page_template' ), array_keys( get_registered_meta_keys( 'post' ) ), array_keys( get_registered_meta_keys( 'post', $post->post_type ) ) );
		$terms = array();
		foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
			$ids = wp_get_object_terms( $post->ID, $taxonomy, array( 'fields' => 'ids' ) );
			if ( is_array( $ids ) ) {
				sort( $ids );
				$terms[ $taxonomy ] = $ids;
			}
		}
		$fields = $post->to_array();
		// They change without a change of the post, or are lists of their own here.
		unset( $fields['comment_count'], $fields['filter'], $fields['ancestors'], $fields['page_template'], $fields['post_category'], $fields['tags_input'] );
		return hash( 'sha256', (string) wp_json_encode( array( $fields, array_intersect_key( get_post_meta( $post->ID ), array_flip( $keys ) ), $terms ) ) );
	}

	/**
	 * Publishes what the person saw, or submits it for review.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $input Input of the ability.
	 * @return array<string, mixed>|WP_Error Output of the ability, or an error.
	 */
	public static function approve( array $input ) {
		return WP_Abilities_Content_Blocks::run_alone(
			$input,
			static function () use ( $input ) {
				require_once ABSPATH . WPINC . '/class-wp-content-preview.php';
				$post = self::get_post( $input );
				// Not a cast of all of it: PHP reads `1700000000.5e3` as a number with an exponent.
				$until = (int) strtok( $input['approval'], '.' );
				if ( ! hash_equals( self::sign( $post, $until ), $input['approval'] ) ) {
					return new WP_Error( 'content_changed', __( 'It changed after this preview. Nothing was published. Ask for a new preview.' ), array( 'status' => 409 ) );
				}
				if ( $until < time() ) {
					return new WP_Error( 'approval_expired', __( 'This preview is too old. Nothing was published. Ask for a new one.' ), array( 'status' => 410 ) );
				}
				$result = wp_update_post(
					array(
						'ID'          => $post->ID,
						'post_status' => current_user_can( 'publish_post', $post->ID ) ? 'publish' : 'pending',
					),
					true
				);
				if ( is_wp_error( $result ) ) {
					return $result;
				}
				$post = get_post( $post->ID );
				return array(
					'status'  => get_post_status_object( $post->post_status )->label,
					'viewUrl' => is_post_status_viewable( $post->post_status ) ? get_permalink( $post ) : '',
				);
			}
		);
	}

	/**
	 * Returns the texts of the view.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, string> Texts.
	 */
	public static function get_view_data(): array {
		return array(
			'preview'   => __( 'Preview' ),
			'loading'   => __( 'Loading preview…' ),
			'publish'   => __( 'Publish' ),
			'pending'   => __( 'Submit for review' ),
			'published' => __( 'Published' ),
			'submitted' => __( 'Submitted for review' ),
			'edit'      => __( 'Open in editor' ),
			'view'      => __( 'View' ),
			'desktop'   => __( 'Desktop' ),
			'phone'     => __( 'Phone' ),
			'new'       => __( 'New' ),
			'changed'   => __( 'Changed' ),
			'removed'   => __( 'Removed' ),
			/* translators: 1: Number of the current change. 2: Number of all changes. */
			'position'  => __( '%1$s of %2$s changes' ),
			/* translators: %s: The text before a change. */
			'before'    => __( 'Before: %s' ),
			'previous'  => __( 'Previous change' ),
			'next'      => __( 'Next change' ),
			'ask'       => __( 'Ask for a change…' ),
			/* translators: %s: Name of a block, such as Heading. */
			'askAbout'  => __( 'What should be different about this %s?' ),
			'send'      => __( 'Send' ),
			'sent'      => __( 'Sent' ),
			'clear'     => __( 'Clear selection' ),
			'old'       => __( 'There is a newer version of this. You see it as it was.' ),
			'notSent'   => __( 'This app does not take messages from here. Write in the chat what should be different.' ),
			'retry'     => __( 'Try again' ),
			'failed'    => __( 'The preview could not load.' ),
		);
	}
}
