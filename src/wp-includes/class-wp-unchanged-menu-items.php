<?php
/**
 * WP_Unchanged_Menu_Items class
 *
 * @package WordPress
 * @subpackage Navigation_Menus
 * @since 7.3.0
 */

/**
 * Keeps the items of a menu that nobody has changed, when someone saves it who may not save all HTML.
 *
 * The screen "Navigation" saves the whole menu. For someone without `unfiltered_html`, such as the administrator of one
 * site in a network, moving one link would remove the HTML that somebody else has put into another item.
 *
 * All filters of WordPress and plugins run, for everything that is new. Only an item that is in the published menu
 * already, exactly as it is, is not in the content while they run. Something with a random name is at its place, so
 * nobody can put it into a menu.
 *
 * After that, the menu in the database has to have all of these items. Otherwise, it gets its old content back.
 *
 * @since 7.3.0
 * @access private
 */
final class WP_Unchanged_Menu_Items {

	/**
	 * The blocks whose items can have others below them. Only their attributes are compared.
	 *
	 * @since 7.3.0
	 * @var string[]
	 */
	private const LINKS = array( 'core/navigation-link', 'core/navigation-submenu' );

	/**
	 * The menu before.
	 *
	 * @since 7.3.0
	 * @var WP_Post
	 */
	private $post;

	/**
	 * What is in the menu now. The keys are the markup of a block, or the attributes of a link.
	 *
	 * @since 7.3.0
	 * @var array<string, true>
	 */
	private $old = array();

	/**
	 * What belongs in the place of each placeholder.
	 *
	 * @since 7.3.0
	 * @var array<string, string>
	 */
	private $places = array();

	/**
	 * The new content, slashed, before the filters.
	 *
	 * @since 7.3.0
	 * @var string
	 */
	private $content;

	/**
	 * The new content, slashed, with the placeholders.
	 *
	 * @since 7.3.0
	 * @var string
	 */
	private $reduced;

	/**
	 * The new content, slashed, after the filters. A revision has it too, and is filtered once more.
	 *
	 * @since 7.3.0
	 * @var string|null
	 */
	private $result = null;

	/**
	 * Which of the two contents the filters have now, if any. A plugin can save another post in the middle, so
	 * there is one for each level.
	 *
	 * @since 7.3.0
	 * @var string[]
	 */
	private $filtered = array();

	/**
	 * Compares the new content with the one of the menu.
	 *
	 * @since 7.3.0
	 *
	 * @param int    $id      The ID of the menu. 0 for a new one.
	 * @param string $content The new content.
	 */
	public function __construct( $id, $content ) {
		// Nobody has seen the HTML of a menu that is not published, so it is filtered like a new one.
		if ( ! $id || 'publish' !== get_post_status( $id ) || ! has_filter( 'content_save_pre', 'wp_filter_post_kses' ) ) {
			return;
		}
		$this->post = get_post( $id );
		$this->read( parse_blocks( $this->post->post_content ) );
		$blocks = $this->reduce( parse_blocks( $content ), wp_generate_uuid4() );
		if ( $this->places ) {
			$this->content = wp_slash( $content );
			$this->reduced = wp_slash( serialize_blocks( $blocks ) );
		}
	}

	/**
	 * Adds the filters.
	 *
	 * @since 7.3.0
	 */
	public function start() {
		if ( $this->places ) {
			add_filter( 'content_save_pre', array( $this, 'before_filters' ), PHP_INT_MIN );
			add_filter( 'content_save_pre', array( $this, 'after_filters' ), PHP_INT_MAX );
		}
	}

	/**
	 * Removes the filters.
	 *
	 * @since 7.3.0
	 */
	public function stop() {
		remove_filter( 'content_save_pre', array( $this, 'before_filters' ), PHP_INT_MIN );
		remove_filter( 'content_save_pre', array( $this, 'after_filters' ), PHP_INT_MAX );
	}

	/**
	 * Looks at what is in the database after saving, and brings the old menu back when an unchanged item is not there.
	 *
	 * A plugin can cause that, for example when it hides an error of a post that it saves in the middle.
	 *
	 * @since 7.3.0
	 *
	 * @return bool Whether all unchanged items are there.
	 */
	public function check() {
		global $wpdb;

		if ( ! $this->places ) {
			return true;
		}
		$stored  = (string) $wpdb->get_var( $wpdb->prepare( "SELECT post_content FROM $wpdb->posts WHERE ID = %d", $this->post->ID ) );
		$is_same = true;
		foreach ( array_count_values( $this->places ) as $item => $count ) {
			$is_same = $is_same && substr_count( $stored, $item ) >= $count;
		}
		if ( $is_same ) {
			return true;
		}

		// Without any filter, because one of them can be the reason.
		$old = array( 'post_title', 'post_content', 'post_name', 'post_modified', 'post_modified_gmt' );
		$wpdb->update( $wpdb->posts, array_intersect_key( $this->post->to_array(), array_flip( $old ) ), array( 'ID' => $this->post->ID ) );
		clean_post_cache( $this->post->ID );
		WP_Uses_Index::update_post( $this->post->ID );
		$revision = array_first( wp_get_post_revisions( $this->post->ID ) );
		if ( $revision && $revision->post_content === $stored && $stored !== $this->post->post_content ) {
			wp_delete_post_revision( $revision );
		}
		return false;
	}

	/**
	 * Takes the unchanged items out of the new content.
	 *
	 * @since 7.3.0
	 *
	 * @param string $content The slashed content of any post.
	 * @return string The slashed content for the other filters.
	 */
	public function before_filters( $content ) {
		if ( null !== $this->result && $content === $this->result ) {
			$this->filtered[] = 'result';
		} elseif ( null === $this->result && $content === $this->content ) {
			$this->filtered[] = 'content';
			return $this->reduced;
		} else {
			$this->filtered[] = '';
		}
		return $content;
	}

	/**
	 * Brings the unchanged items back.
	 *
	 * @since 7.3.0
	 *
	 * @param string $content The slashed content after the other filters.
	 * @return string The slashed content to save.
	 */
	public function after_filters( $content ) {
		$filtered = array_pop( $this->filtered );
		if ( 'result' === $filtered ) {
			return $this->result;
		}
		if ( 'content' !== $filtered ) {
			return $content;
		}

		$content = wp_unslash( $content );
		foreach ( array_keys( $this->places ) as $placeholder ) {
			if ( 1 !== substr_count( $content, $placeholder ) ) {
				// A plugin has changed something that it does not know. So all items are filtered, as in every other post.
				$this->stop();
				$this->places = array();
				return apply_filters( 'content_save_pre', $this->content );
			}
		}
		$this->result = wp_slash( strtr( $content, $this->places ) );
		return $this->result;
	}

	/**
	 * Remembers the items of the menu.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $blocks The parsed blocks.
	 */
	private function read( $blocks ) {
		foreach ( $blocks as $block ) {
			if ( null !== $block['blockName'] ) {
				$this->old[ self::get_key( $block ) ] = true;
			}
			if ( in_array( $block['blockName'], self::LINKS, true ) ) {
				$this->read( $block['innerBlocks'] );
			}
		}
	}

	/**
	 * Replaces the items that are in the menu already.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $blocks The new parsed blocks.
	 * @param string  $token  A random text.
	 * @return array[] The blocks with the placeholders.
	 */
	private function reduce( $blocks, $token ) {
		foreach ( $blocks as &$block ) {
			$is_link = in_array( $block['blockName'], self::LINKS, true );
			$is_old  = null !== $block['blockName'] && isset( $this->old[ self::get_key( $block ) ] );
			$place   = array( 'unchanged' => $token . '-' . count( $this->places ) );
			if ( $is_link ) {
				if ( $is_old && $block['attrs'] ) {
					$this->places[ serialize_block_attributes( $place ) ] = serialize_block_attributes( $block['attrs'] );
					$block['attrs']                                       = $place;
				}
				$block['innerBlocks'] = $this->reduce( $block['innerBlocks'], $token );
			} elseif ( $is_old ) {
				$markup                                    = serialize_block( $block );
				$block                                     = array(
					'blockName'    => 'core/navigation-link',
					'attrs'        => $place,
					'innerBlocks'  => array(),
					'innerHTML'    => '',
					'innerContent' => array(),
				);
				$this->places[ serialize_block( $block ) ] = $markup;
			}
		}
		return $blocks;
	}

	/**
	 * Returns what has to be the same for an item to be unchanged.
	 *
	 * @since 7.3.0
	 *
	 * @param array $block The parsed block.
	 * @return string The attributes of a link, and the markup of any other block.
	 */
	private static function get_key( $block ) {
		return in_array( $block['blockName'], self::LINKS, true )
			? 'link ' . serialize_block_attributes( $block['attrs'] )
			: serialize_block( $block );
	}
}
