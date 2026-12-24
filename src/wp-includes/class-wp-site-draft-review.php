<?php
/**
 * Site drafts: WP_Site_Draft_Review class
 *
 * @package WordPress
 * @since 7.3.0
 */

/**
 * Marks what a site draft changes, on the page as visitors would see it.
 *
 * The admin shows such a page in a frame. `site-draft-review` is `after:<ID>` for the page with the changes, and
 * `before:<ID>` for the live one, each with the ID of the post whose changes it marks, or `ours:<ID>` and `live:<ID>` for one version of a block in a conflict.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Site_Draft_Review {
	/**
	 * The changes to mark, by the markup of the block. Several can have the same, in the order of the page.
	 *
	 * @since 7.3.0
	 * @var array<string, array[]>
	 */
	private static array $blocks = array();

	/**
	 * Posts whose title is different, as keys.
	 *
	 * @since 7.3.0
	 * @var array<int, true>
	 */
	private static array $titles = array();

	/**
	 * Prepares the request.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Site_Draft $draft Site draft.
	 * @param string        $view  What to show.
	 */
	public static function start( WP_Site_Draft $draft, string $view ): void {
		if ( preg_match( '/^(ours|live):(\w{32})$/', $view, $matches ) ) {
			add_action( 'template_redirect', static fn() => self::print_version( $draft, $matches[2], $matches[1] ), 0 );
			return;
		}
		add_action( 'init', static fn() => self::find_changes( $draft, (int) explode( ':', $view . ':' )[1], str_starts_with( $view, 'before' ) ), 20 );
		add_filter( 'render_block', array( self::class, 'mark' ), PHP_INT_MAX, 3 );
		add_action( 'wp_footer', array( self::class, 'print_styles' ) );
	}

	/**
	 * Collects what to mark.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Site_Draft $draft     Site draft.
	 * @param int           $only      ID of the post.
	 * @param bool          $is_before Whether the page shows the live site.
	 */
	private static function find_changes( WP_Site_Draft $draft, int $only, bool $is_before ): void {
		foreach ( array_intersect_key( $draft->get_changes(), array( $only => true ) ) as $post_id => $change ) {
			$content = $change['fields']['post_content'] ?? null;
			if ( ! $content && 'site-draft' === ( $change['fields']['post_status']['from'] ?? '' ) ) {
				// The first change of a template that was a file until now.
				$post    = get_post( $post_id );
				$theme   = get_the_terms( $post_id, 'wp_theme' );
				$file    = $theme && ! is_wp_error( $theme ) ? get_block_file_template( $theme[0]->name . '//' . $post->post_name, $post->post_type ) : null;
				$content = array(
					// The editor saves the blocks of a pattern, and the file only has its name.
					'from' => $file ? serialize_blocks( resolve_pattern_blocks( parse_blocks( $file->content ) ) ) : '',
					'to'   => WP_Site_Draft_Lens::live( static fn() => $post->post_content ),
				);
			}
			if ( $content ) {
				foreach ( WP_Block_Merge::get_changes( $content['from'], $content['to'] ) as $found ) {
					$markup = $found[ $is_before ? 'from' : 'to' ];
					if ( '' !== $markup ) {
						self::$blocks[ serialize_blocks( parse_blocks( $markup ) ) ][] = $found;
					}
				}
			}
			if ( isset( $change['fields']['post_title'] ) ) {
				self::$titles[ $post_id ] = true;
			}
		}
	}

	/**
	 * Marks a block.
	 *
	 * @since 7.3.0
	 *
	 * @param string   $html         HTML of the block.
	 * @param array    $parsed_block Parsed block.
	 * @param WP_Block $block        Block.
	 * @return string HTML.
	 */
	public static function mark( $html, $parsed_block, $block ) {
		$markup = self::$blocks ? serialize_block( $parsed_block ) : '';
		$change = self::$blocks[ $markup ][0] ?? null;
		$kind   = $change['kind'] ?? null;
		if ( count( self::$blocks[ $markup ] ?? array() ) > 1 ) {
			array_shift( self::$blocks[ $markup ] );
		}
		if ( ! $kind && 'core/post-title' === $block->name && isset( self::$titles[ $block->context['postId'] ?? 0 ] ) ) {
			$kind = 'changed';
		}
		if ( ! $kind ) {
			return $html;
		}
		$tags = new WP_HTML_Tag_Processor( $html );
		if ( $tags->next_tag() ) {
			$tags->set_attribute( 'data-wp-site-draft', $kind );
			$tags->set_attribute( 'data-wp-site-draft-change', $change['id'] ?? 'post_title' );
		}
		return $tags->get_updated_html();
	}

	/**
	 * Prints how the marks look, and moves the first one into view.
	 *
	 * The colors are the ones of the revisions in the editor.
	 *
	 * @since 7.3.0
	 */
	public static function print_styles(): void {
		?>
		<style>
			[data-wp-site-draft]{outline:1px solid var(--mark);outline-offset:6px;border-radius:1px}
			[data-wp-site-draft=added]{--mark:#008a20}
			[data-wp-site-draft=changed]{--mark:#9a7000}
			[data-wp-site-draft=removed]{--mark:#d63638}
			[data-wp-site-draft].alignfull{outline-offset:-1px}
			[data-wp-site-draft-active]{outline-width:2px;background-color:color-mix(in srgb,var(--mark) 10%,transparent)}
			[data-wp-hide-marks] [data-wp-site-draft]{outline:0;background-color:revert-layer}
		</style>
		<?php
		wp_print_inline_script_tag( "document.querySelector( '[data-wp-site-draft]' )?.scrollIntoView( { block: 'center' } );" );
	}

	/**
	 * Prints one version of a block in a conflict, with the styles of the site and nothing else.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Site_Draft $draft       Site draft.
	 * @param string        $conflict_id ID of the conflict.
	 * @param string        $version     `ours` or `live`.
	 */
	private static function print_version( WP_Site_Draft $draft, string $conflict_id, string $version ): void {
		$conflict = current( wp_list_filter( $draft->get_conflicts(), array( 'id' => $conflict_id ) ) );
		if ( ! $conflict || 'post_content' !== $conflict['name'] ) {
			wp_die( esc_html__( 'This is decided already.' ), '', array( 'response' => 404 ) );
		}
		$post_id   = $conflict['post'];
		$content   = 'ours' === $version
			? $draft->get_changes()[ $post_id ]['fields']['post_content']['to'] ?? ''
			: WP_Site_Draft_Lens::live( static fn() => $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( "SELECT post_content FROM {$GLOBALS['wpdb']->posts} WHERE ID = %d", $post_id ) ) );
		$neighbors = array_map( 'do_blocks', WP_Block_Merge::get_neighbors( (string) $content, $conflict[ $version ] ) ?? array( '', '' ) );
		$html      = do_blocks( $conflict[ $version ] );
		?>
		<!DOCTYPE html>
		<html <?php language_attributes(); ?>>
			<head>
				<meta charset="<?php bloginfo( 'charset' ); ?>">
				<meta name="viewport" content="width=device-width, initial-scale=1">
				<?php wp_head(); ?>
				<style>body{padding:24px}.wp-site-draft-around{opacity:.35}</style>
			</head>
			<body>
				<div class="entry-content is-layout-flow">
					<?php
					// The blocks around it say where it is on the page.
					// phpcs:disable WordPress.Security.EscapeOutput -- The blocks were checked when they were saved.
					echo $neighbors[0] ? "<div class='wp-site-draft-around' inert>$neighbors[0]</div>" : '';
					echo '' === trim( $html ) ? '<p><em>' . esc_html__( 'Removed' ) . '</em></p>' : "<div>$html</div>";
					echo $neighbors[1] ? "<div class='wp-site-draft-around' inert>$neighbors[1]</div>" : '';
					// phpcs:enable
					?>
				</div>
				<?php wp_footer(); ?>
			</body>
		</html>
		<?php
		exit;
	}
}
