<?php
/**
 * Content preview: WP_Content_Preview class
 *
 * @package WordPress
 * @subpackage Abilities_API
 * @since 7.3.0
 */

/**
 * Shows a post as visitors would see it, with a mark on each block that is different from an earlier version.
 *
 * A version is a short text that is only the same for the same title, content and excerpt. It is that of the post itself or of
 * one of its revisions, so nothing has to be stored.
 *
 * @since 7.3.0
 * @access private
 */
class WP_Content_Preview {

	/**
	 * The attribute that finds a block again in the page. It is only in the copy that is rendered.
	 */
	const MARK = 'wpPreviewMark';

	/**
	 * How large the fonts in the page can be together, in bytes.
	 */
	const MAX_FONT_SIZE = MB_IN_BYTES;

	/**
	 * The post or revision to show.
	 *
	 * @var WP_Post
	 */
	private $post;

	/**
	 * Its content, in which each block has its position.
	 *
	 * @var string
	 */
	private $content;

	/**
	 * How the blocks are different, by their position: 'new' or 'changed'.
	 *
	 * @var string[]
	 */
	private $marks = array();

	/**
	 * What is different, in the order of the content.
	 *
	 * @var array[]
	 */
	private $changes = array();

	/**
	 * Returns the version of a post or a revision.
	 *
	 * @param WP_Post $post The post or revision.
	 * @return string The version.
	 */
	public static function get_version( $post ) {
		return substr( hash( 'sha256', $post->post_title . "\0" . $post->post_content . "\0" . $post->post_excerpt ), 0, 12 );
	}

	/**
	 * Finds a version of a post.
	 *
	 * @param WP_Post $post    The post.
	 * @param string  $version The version.
	 * @return WP_Post|null The post or the newest revision with this version.
	 */
	public static function get_post_with_version( $post, $version ) {
		foreach ( array_merge( array( $post ), wp_get_post_revisions( $post->ID, array( 'numberposts' => 100 ) ) ) as $candidate ) {
			if ( self::get_version( $candidate ) === $version ) {
				return $candidate;
			}
		}
		return null;
	}

	/**
	 * Constructor. Compares two versions.
	 *
	 * @param WP_Post      $post   The post or revision to show.
	 * @param WP_Post|null $before Optional. The earlier version. Without it, nothing is marked.
	 */
	public function __construct( $post, $before = null ) {
		$blocks     = self::get_blocks( $post->post_content );
		$this->post = $post;
		if ( $before ) {
			if ( $before->post_title !== $post->post_title ) {
				$this->changes[] = array(
					'type'   => 'changed',
					'name'   => __( 'Title' ),
					'text'   => $post->post_title,
					'before' => $before->post_title,
				);
			}
			$this->compare( self::get_blocks( $before->post_content ), $blocks );
		}
		$this->content = serialize_blocks( $this->add_marks( $blocks ) );
	}

	/**
	 * Returns what is different.
	 *
	 * @return array[] {
	 *     The changes.
	 *
	 *     @type string $type   'new', 'changed' or 'removed'.
	 *     @type string $name   What it is, such as 'Heading'.
	 *     @type string $text   The start of its text.
	 *     @type string $before The text that it had, only when that is different.
	 *     @type string $at     The position of the block in the page. A block that is gone has none.
	 * }
	 */
	public function get_changes() {
		return $this->changes;
	}

	/**
	 * Returns the blocks of a content, without the empty lines between them.
	 *
	 * @param string $content The content.
	 * @return array[] The blocks.
	 */
	private static function get_blocks( $content ) {
		return array_values(
			array_filter(
				parse_blocks( $content ),
				static function ( $block ) {
					return null !== $block['blockName'] || '' !== trim( $block['innerHTML'] );
				}
			)
		);
	}

	/**
	 * Finds the differences between two lists of blocks.
	 *
	 * @param array[] $old  The blocks of the earlier version.
	 * @param array[] $now  The blocks of this one.
	 * @param string  $path Optional. The position of the block that they are in, with a dot at its end.
	 */
	private function compare( $old, $now, $path = '' ) {
		if ( ! class_exists( 'Text_Diff', false ) ) {
			require ABSPATH . WPINC . '/wp-diff.php';
		}
		$get_keys = static function ( $block ) {
			return md5( serialize_block( $block ) );
		};
		$diff     = new Text_Diff( 'auto', array( array_map( $get_keys, $old ), array_map( $get_keys, $now ) ) );
		$at_old   = 0;
		$at_new   = 0;
		foreach ( $diff->getDiff() as $part ) {
			$gone    = $part->orig ? array_slice( $old, $at_old, count( $part->orig ) ) : array();
			$added   = $part->final ? array_slice( $now, $at_new, count( $part->final ) ) : array();
			$start   = $at_new;
			$at_old += count( $gone );
			$at_new += count( $added );
			if ( ! $part instanceof Text_Diff_Op_copy ) {
				$this->compare_part( $gone, $added, $path, $start );
			}
		}
	}

	/**
	 * Pairs the blocks of a part that is different: the next one of the same type is the same block with a change.
	 *
	 * @param array[] $gone   The blocks that were there.
	 * @param array[] $added  The blocks that are there now.
	 * @param string  $path The position of the block that they are in.
	 * @param int     $start  The position of the first one that is there now.
	 */
	private function compare_part( $gone, $added, $path, $start ) {
		foreach ( $added as $index => $block ) {
			$position = $path . ( $start + $index );
			$match    = null;
			foreach ( $gone as $key => $other ) {
				if ( $other['blockName'] === $block['blockName'] ) {
					$match = $key;
					break;
				}
			}
			if ( null === $match ) {
				$this->add_change( 'new', $block, null, $position );
				continue;
			}
			// What comes before it has no block that it could be.
			foreach ( $gone as $key => $other ) {
				unset( $gone[ $key ] );
				if ( $key === $match ) {
					break;
				}
				$this->add_change( 'removed', $other );
			}
			if ( $block['attrs'] !== $other['attrs'] || self::get_own_html( $block ) !== self::get_own_html( $other ) ) {
				$this->add_change( 'changed', $block, $other, $position );
			}
			$this->compare( $other['innerBlocks'], $block['innerBlocks'], "$position." );
		}
		foreach ( $gone as $other ) {
			$this->add_change( 'removed', $other );
		}
	}

	/**
	 * Adds a difference.
	 *
	 * @param string      $type     'new', 'changed' or 'removed'.
	 * @param array       $block    The block.
	 * @param array|null  $before   Optional. The block that it was.
	 * @param string|null $position Optional. The position in the page.
	 */
	private function add_change( $type, $block, $before = null, $position = null ) {
		$change = array(
			'type' => $type,
			'name' => self::get_name( $block ),
			'text' => self::get_text( 'changed' === $type ? self::get_own_html( $block ) : serialize_block( $block ) ),
		);
		if ( $before && self::get_text( self::get_own_html( $before ) ) !== $change['text'] ) {
			$change['before'] = self::get_text( self::get_own_html( $before ) );
		}
		if ( null !== $position ) {
			$change['at']             = $position;
			$this->marks[ $position ] = $type;
		}
		$this->changes[] = $change;
	}

	/**
	 * Returns the HTML of a block without that of the blocks in it.
	 *
	 * @param array $block The block.
	 * @return string The HTML.
	 */
	private static function get_own_html( $block ) {
		return trim( implode( ' ', array_filter( $block['innerContent'], 'is_string' ) ) );
	}

	/**
	 * Returns the text in some HTML.
	 *
	 * @param string $html The HTML.
	 * @return string The text, up to 300 characters.
	 */
	private static function get_text( $html ) {
		$text = html_entity_decode( wp_strip_all_tags( preg_replace( '/<(?!\/?(a|b|strong|em|i|code|mark|span|sub|sup|s|kbd|data)\b)/', ' <', $html ), true ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( wp_html_excerpt( trim( preg_replace( '/\s+/u', ' ', $text ) ), 300, '…' ) );
	}

	/**
	 * Returns the name of a block for people.
	 *
	 * @param array $block The block.
	 * @return string The name, up to 60 characters. The view sends it to the agent.
	 */
	private static function get_name( $block ) {
		$type = $block['blockName'] ? WP_Block_Type_Registry::get_instance()->get_registered( $block['blockName'] ) : null;
		$name = $block['attrs']['metadata']['name'] ?? '';
		$name = is_string( $name ) ? trim( wp_html_excerpt( preg_replace( '/[\s\p{C}]+/u', ' ', $name ), 60, '…' ) ) : '';
		return '' !== $name ? $name : ( $type && $type->title ? $type->title : (string) $block['blockName'] );
	}

	/**
	 * Adds its position to each block.
	 *
	 * @param array[] $blocks The blocks.
	 * @param string  $path Optional. The position of the block that they are in, with a dot at its end.
	 * @return array[] The blocks.
	 */
	private function add_marks( $blocks, $path = '' ) {
		foreach ( $blocks as $index => &$block ) {
			if ( null !== $block['blockName'] ) {
				$block['attrs'][ self::MARK ] = $path . $index;
				$block['innerBlocks']         = $this->add_marks( $block['innerBlocks'], "$path$index." );
			}
		}
		return $blocks;
	}

	/**
	 * Returns the page as visitors would see it, without scripts.
	 *
	 * @return string|WP_Error The HTML of the page, or an error.
	 */
	public function render() {
		global $wp_query, $wp_the_query, $post;

		$id    = wp_is_post_revision( $this->post ) ? wp_is_post_revision( $this->post ) : $this->post->ID;
		$names = array( 'wp_query', 'wp_the_query', 'post', 'id', 'authordata', 'page', 'pages', 'multipage', 'more', 'numpages', 'currentday', 'currentmonth', '_wp_current_template_content', '_wp_current_template_id' );
		$saved = array();
		foreach ( $names as $name ) {
			if ( array_key_exists( $name, $GLOBALS ) ) {
				// One by one, because a copy of the array still has references to these variables.
				$saved[ $name ] = $GLOBALS[ $name ];
			}
		}

		$wp_query = new WP_Query(
			'page' === get_post_type( $id ) ? array( 'page_id' => $id ) : array(
				'p'         => $id,
				'post_type' => get_post_type( $id ),
			)
		);
		if ( ! $wp_query->posts ) {
			$this->restore( $names, $saved );
			return new WP_Error( 'content_not_found', __( 'This item can not be shown.' ), array( 'status' => 404 ) );
		}
		$wp_the_query             = $wp_query;
		$wp_query->is_preview     = true;
		$shown                    = clone $wp_query->posts[0];
		$shown->post_title        = $this->post->post_title;
		$shown->post_excerpt      = $this->post->post_excerpt;
		$shown->post_content      = $this->content;
		$shown->post_password     = '';
		$wp_query->posts[0]       = $shown;
		$wp_query->post           = $shown;
		$post                     = $shown;
		$wp_query->queried_object = $shown;

		add_filter( 'show_admin_bar', '__return_false', PHP_INT_MAX );
		add_filter( 'render_block', array( $this, 'mark_block' ), 10, 2 );
		$level = ob_get_level();
		ob_start();
		try {
			$template = $this->get_template();
			if ( $template ) {
				include $template;
			}
			$html = ob_get_clean();
		} finally {
			// Also when a block throws. What runs next must not see the preview as the current page.
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
			remove_filter( 'render_block', array( $this, 'mark_block' ), 10 );
			remove_filter( 'show_admin_bar', '__return_false', PHP_INT_MAX );
			$this->restore( $names, $saved );
		}

		$html = preg_replace( '#<script\b.*?</script\s*>|<link\s[^>]*\b(?:modulepreload|preload|prefetch)\b[^>]*>|<iframe\b.*?</iframe\s*>#is', '', $html );
		return null === $html || '' === trim( $html ) ? new WP_Error( 'content_not_shown', __( 'The theme printed nothing for this item.' ), array( 'status' => 500 ) ) : $this->add_fonts( $html );
	}

	/**
	 * Restores the global variables.
	 *
	 * @param string[] $names The names of all that can be different.
	 * @param array    $saved The values that they had.
	 */
	private function restore( $names, $saved ) {
		foreach ( $names as $name ) {
			if ( array_key_exists( $name, $saved ) ) {
				$GLOBALS[ $name ] = $saved[ $name ];
			} else {
				unset( $GLOBALS[ $name ] );
			}
		}
	}

	/**
	 * Finds the template, as `template-loader.php` does for a single post.
	 *
	 * @return string The path, or an empty string.
	 */
	private function get_template() {
		$template = '';
		foreach ( array(
			'is_front_page'     => 'front_page',
			'is_home'           => 'home',
			'is_privacy_policy' => 'privacy_policy',
			'is_single'         => 'single',
			'is_page'           => 'page',
			'is_singular'       => 'singular',
		) as $condition => $type ) {
			$template = $condition() ? call_user_func( "get_{$type}_template" ) : '';
			if ( $template ) {
				break;
			}
		}
		/** This filter is documented in wp-includes/template-loader.php */
		return (string) apply_filters( 'template_include', $template ? $template : get_index_template() );
	}

	/**
	 * Marks the first element of a block of the content.
	 *
	 * @param string $html  The HTML of the block.
	 * @param array  $block The block.
	 * @return string The HTML.
	 */
	public function mark_block( $html, $block ) {
		$position = $block['attrs'][ self::MARK ] ?? null;
		if ( ! is_string( $position ) ) {
			return $html;
		}
		$processor = new WP_HTML_Tag_Processor( $html );
		while ( $processor->next_tag() ) {
			if ( ! in_array( $processor->get_tag(), array( 'STYLE', 'SCRIPT', 'LINK' ), true ) ) {
				$processor->set_attribute( 'data-wp-block-at', $position );
				if ( isset( $this->marks[ $position ] ) ) {
					$processor->set_attribute( 'data-wp-change', $this->marks[ $position ] );
				}
				break;
			}
		}
		return $processor->get_updated_html();
	}

	/**
	 * Returns what the page can say about each block: its name, its text, and the reference for changes.
	 *
	 * @return array[] The blocks by position.
	 */
	public function get_block_details() {
		$details = array();
		$add     = static function ( $blocks, $outline, $path, $add ) use ( &$details ) {
			foreach ( $blocks as $index => $block ) {
				$item = $outline[ $index ] ?? array();
				if ( null === $block['blockName'] ) {
					continue;
				}
				$details[ $path . $index ] = array(
					'name' => self::get_name( $block ),
					'text' => self::get_text( serialize_block( $block ) ),
					'ref'  => ( $item['name'] ?? '' ) === $block['blockName'] ? $item['ref'] : null,
				);
				$add( $block['innerBlocks'], $item['innerBlocks'] ?? array(), "$path$index.", $add );
			}
		};
		$outline = WP_Block_Markup::read( $this->post->post_content );
		$add( self::get_blocks( $this->post->post_content ), is_wp_error( $outline ) ? array() : $outline, '', $add );
		return $details;
	}

	/**
	 * Puts the fonts that the page uses into it, because browsers do not load them for a page from another address.
	 *
	 * @param string $html The HTML.
	 * @return string The HTML.
	 */
	private function add_fonts( $html ) {
		$slugs = array();
		foreach ( wp_get_global_settings( array( 'typography', 'fontFamilies' ) ) as $families ) {
			foreach ( (array) $families as $family ) {
				if ( isset( $family['slug'], $family['fontFamily'] ) ) {
					$slugs[ $family['slug'] ] = $family['fontFamily'];
				}
			}
		}
		$size = 0;
		return preg_replace_callback(
			'/@font-face\s*\{[^}]*\}/',
			static function ( $matches ) use ( $slugs, $html, &$size ) {
				$rule = $matches[0];
				if ( ! preg_match( '/font-family\s*:\s*["\']?([^;"\']+)/', $rule, $family ) || ! preg_match( '/url\(\s*["\']?([^"\')]+)/', $rule, $url ) || 0 === strpos( $url[1], 'data:' ) ) {
					return $rule;
				}
				$is_used = ! $slugs;
				foreach ( $slugs as $slug => $stack ) {
					// Each font has a class, so its variable is always there once.
					if ( false !== strpos( $stack, trim( $family[1] ) ) && ( substr_count( $html, "var(--wp--preset--font-family--$slug)" ) > 1 || preg_match( '/class="[^"]*\bhas-' . preg_quote( $slug, '/' ) . '-font-family\b/', $html ) ) ) {
						$is_used = true;
					}
				}
				$path = $is_used ? self::get_path( $url[1] ) : null;
				if ( ! $path || $size + filesize( $path ) > self::MAX_FONT_SIZE ) {
					return '';
				}
				$size += filesize( $path );
				return str_replace( $url[1], 'data:font/' . strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) . ';base64,' . base64_encode( file_get_contents( $path ) ), $rule );
			},
			$html
		) ?? $html;
	}

	/**
	 * Finds the file of a font.
	 *
	 * @param string $url The address.
	 * @return string|null The path, when it is a font in `wp-content`.
	 */
	private static function get_path( $url ) {
		$url = strtok( set_url_scheme( $url ), '?' );
		foreach ( array(
			wp_get_font_dir()['baseurl'] => wp_get_font_dir()['basedir'],
			content_url()                => WP_CONTENT_DIR,
		) as $base => $folder ) {
			$base = trailingslashit( set_url_scheme( $base ) );
			if ( 0 === strpos( $url, $base ) ) {
				$path = realpath( trailingslashit( $folder ) . rawurldecode( substr( $url, strlen( $base ) ) ) );
				if ( $path && 0 === strpos( $path, trailingslashit( realpath( $folder ) ) ) && preg_match( '/\.(woff2?|ttf|otf)$/i', $path ) ) {
					return $path;
				}
			}
		}
		return null;
	}
}
