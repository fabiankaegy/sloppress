<?php
/**
 * Abilities API: WP_Ability_Content_Check class
 *
 * @package WordPress
 * @subpackage Abilities API
 * @since 7.3.0
 */

/**
 * Looks at what an ability of WordPress is about to save: for unsafe HTML, for shortcodes, and for other servers.
 *
 * Whoever calls an ability works with the rights of a person, who can often use all HTML. But the text can come from a
 * stranger who has told an agent what to write. So this only looks at what is new, and leaves alone what a person has put
 * into the same post before.
 *
 * @since 7.3.0
 * @access private
 */
final class WP_Ability_Content_Check {

	/**
	 * Abilities that save texts or styles.
	 *
	 * @since 7.3.0
	 */
	const ABILITIES = array( 'core/content-create', 'core/content-update', 'core/content-blocks-update', 'core/pattern-create', 'core/styles-update', 'core/media-update', 'core/media-upload' );

	/**
	 * Blocks whose `url` is a link that a person has to click.
	 *
	 * @since 7.3.0
	 */
	const LINK_BLOCKS = array( 'core/button', 'core/navigation-link', 'core/navigation-submenu', 'core/social-link' );

	/**
	 * Names of what WordPress removes for people without the capability `unfiltered_html`, such as `<script>`.
	 *
	 * @since 7.3.0
	 * @var array<string, true>
	 */
	private array $unsafe = array();

	/**
	 * Other servers from which the page loads something without a click.
	 *
	 * @since 7.3.0
	 * @var array<string, true>
	 */
	private array $hosts = array();

	/**
	 * Names of shortcodes.
	 *
	 * @since 7.3.0
	 * @var array<string, true>
	 */
	private array $shortcodes = array();

	/**
	 * Whether unsafe HTML can be saved.
	 *
	 * @since 7.3.0
	 */
	private bool $is_allowed = false;

	/**
	 * The last check. The same input is asked about several times: if it needs a person, how the question reads, and then
	 * when it runs.
	 *
	 * @since 7.3.0
	 */
	private static ?self $last = null;

	/**
	 * What the last check was about.
	 *
	 * @since 7.3.0
	 */
	private static string $last_key = '';

	/**
	 * Checks the input of an ability.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name  Name of the ability.
	 * @param mixed  $input Its input.
	 */
	public static function get( string $name, $input ): self {
		$json  = (string) wp_json_encode( $input );
		$input = json_decode( $json, true );
		$post  = is_array( $input ) ? self::get_post( $input ) : null;
		$key   = md5( implode( '|', array( $name, get_current_user_id(), $json, $post->post_title ?? '', $post->post_excerpt ?? '', $post->post_content ?? '', (string) has_filter( 'wp_allow_unsafe_html_in_ability' ) ) ) );
		if ( ! self::$last || $key !== self::$last_key ) {
			self::$last     = new self( $name, is_array( $input ) ? $input : array(), $post );
			self::$last_key = $key;
		}
		return self::$last;
	}

	/**
	 * Constructor.
	 *
	 * @since 7.3.0
	 *
	 * @param string               $name  Name of the ability.
	 * @param array<string, mixed> $input Its input.
	 * @param WP_Post|null         $post  What it is about.
	 */
	private function __construct( string $name, array $input, ?WP_Post $post ) {
		WP_Block_Markup::load();
		$data = is_array( $input['data'] ?? null ) ? $input['data'] : array();

		switch ( $name ) {
			case 'core/content-create':
			case 'core/content-update':
				foreach ( array( 'title', 'content', 'excerpt' ) as $field ) {
					$this->add( is_string( $data[ $field ] ?? null ) ? $data[ $field ] : '', $post ? $post->{"post_$field"} : '' );
				}
				$content = is_array( $data['blocks'] ?? null ) ? WP_Block_Markup::create_content( $data['blocks'], (string) ( $data['type'] ?? '' ) ) : '';
				// An error is the answer of the ability, and nothing changes.
				$this->add( is_string( $content ) ? $content : '', '' );
				break;
			case 'core/content-blocks-update':
				$content = $post && is_array( $input['edits'] ?? null ) ? WP_Block_Markup::edit( $post->post_content, $input['edits'], $post->post_type ) : '';
				$this->add( is_string( $content ) ? $content : '', $post->post_content ?? '' );
				break;
			case 'core/styles-update':
				$this->add_styles( array_intersect_key( $input, array_flip( array( 'changes', 'tokens' ) ) ) );
				break;
			case 'core/media-upload':
				$input = array_diff_key( $input, array_flip( array( 'url', 'data', 'file_name' ) ) );
				// Fall through.
			default:
				$this->add_data( $input );
		}

		if ( current_user_can( 'unfiltered_html' ) ) {
			/**
			 * Filters whether an ability can save HTML that WordPress removes for people without the capability
			 * `unfiltered_html`, such as a script.
			 *
			 * Abilities refuse it, also for administrators, because a text from a stranger can tell an agent to add it. This is
			 * for code that calls an ability with a text that it has written itself:
			 *
			 *     add_filter( 'wp_allow_unsafe_html_in_ability', '__return_true' );
			 *     $result = wp_get_ability( 'core/content-update' )->execute( $input );
			 *     remove_filter( 'wp_allow_unsafe_html_in_ability', '__return_true' );
			 *
			 * Never let it return true for all calls: apps and agents use the same abilities. When an agent calls the ability
			 * meanwhile, a person has to agree.
			 *
			 * @since 7.3.0
			 *
			 * @param bool   $allow Whether it can. Default false.
			 * @param string $name  Name of the ability.
			 * @param array  $input Its input.
			 */
			$this->is_allowed = (bool) apply_filters( 'wp_allow_unsafe_html_in_ability', false, $name, $input );
		} else {
			// WordPress removes it when it saves the post. Styles go into a style element, where that does not find everything.
			if ( 'core/styles-update' !== $name ) {
				$this->unsafe = array();
			}
		}
	}

	/**
	 * Returns why the ability can not save it.
	 *
	 * @since 7.3.0
	 *
	 * @return WP_Error|null The error, or null if nothing is wrong.
	 */
	public function get_error(): ?WP_Error {
		if ( ! $this->unsafe || $this->is_allowed ) {
			return null;
		}
		return new WP_Error(
			'unsafe_html',
			/* translators: %s: Names, such as "<script>, onclick (<b>)". */
			sprintf( __( 'Nothing was saved, because this can run code for everybody who opens the page, or change more than its own place: %s. Leave it out. For a video or a map of another site, use the block `core/embed`. A person can add the code in the editor.' ), implode( ', ', array_slice( array_keys( $this->unsafe ), 0, 10 ) ) ),
			array( 'status' => 400 )
		);
	}

	/**
	 * Whether it saves code that runs for everybody who opens the page. Then a person decides, whatever the site has chosen.
	 *
	 * @since 7.3.0
	 */
	public function saves_code(): bool {
		return $this->unsafe && $this->is_allowed;
	}

	/**
	 * Whether a person has to agree to what is in it.
	 *
	 * @since 7.3.0
	 */
	public function needs_person(): bool {
		return ! $this->get_error() && ( $this->hosts || $this->shortcodes || $this->unsafe );
	}

	/**
	 * Says what a person has to know about it.
	 *
	 * @since 7.3.0
	 *
	 * @return string One or more sentences with a space before them, or an empty string.
	 */
	public function describe(): string {
		$list = static fn( array $names ): string => implode( ', ', array_map( '_wp_quote_for_question', array_keys( $names ) ) );
		$text = '';
		if ( $this->unsafe && $this->is_allowed ) {
			/* translators: %s: Names, such as "<script>". */
			$text .= ' ' . sprintf( __( 'There is code in it that runs for everybody who opens it: %s.' ), $list( $this->unsafe ) );
		}
		if ( $this->hosts ) {
			/* translators: %s: Names of servers, such as "example.org". */
			$text .= ' ' . sprintf( __( 'Everybody who opens it loads something from another site: %s.' ), $list( $this->hosts ) );
		}
		if ( $this->shortcodes ) {
			/* translators: %s: Names of shortcodes. */
			$text .= ' ' . sprintf( __( 'It runs these shortcodes: %s.' ), $list( $this->shortcodes ) );
		}
		return $text;
	}

	/**
	 * Returns the item that an input is about.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $input The input.
	 */
	private static function get_post( array $input ): ?WP_Post {
		return is_array( $input['where'] ?? null ) ? WP_Abilities_Content_Blocks::get_post( $input ) : null;
	}

	/**
	 * Adds what is new in a content.
	 *
	 * @since 7.3.0
	 *
	 * @param string $after  The new content.
	 * @param string $before The one that is stored.
	 */
	private function add( string $after, string $before ): void {
		if ( $after === $before || '' === $after ) {
			return;
		}
		$known = array_flip( self::split( $before ) );
		$hosts = array();
		foreach ( self::split( $after ) as $part ) {
			if ( isset( $known[ $part ] ) ) {
				continue;
			}
			// What is different after the filter is what it would remove.
			$filtered = wp_kses( $part, 'post' );
			if ( $filtered !== $part ) {
				$names = WP_Removed_Html::find( $part, $filtered );
				foreach ( $names ?? array( __( 'broken HTML' ) ) as $name ) {
					$this->unsafe[ $name ] = true;
				}
			}
			foreach ( parse_blocks( $part ) as $block ) {
				$this->add_attributes( (string) $block['blockName'], $block['attrs'] );
				$hosts += self::find_hosts( $block['innerHTML'] ) + self::find_hosts_in_data( $block['attrs'], (string) $block['blockName'] );
			}
			if ( str_contains( $part, '[' ) && $GLOBALS['shortcode_tags'] && preg_match_all( '/' . get_shortcode_regex() . '/', $part, $matches, PREG_SET_ORDER ) ) {
				foreach ( $matches as $match ) {
					// Two brackets show the text.
					if ( ! ( '[' === $match[1] && ']' === $match[6] ) && ! str_contains( $before, $match[0] ) ) {
						$this->shortcodes[ $match[2] ] = true;
					}
				}
			}
			if ( str_starts_with( $part, '<!-- wp:shortcode' ) ) {
				$this->shortcodes['shortcode'] = true;
			}
		}
		$this->add_hosts( $hosts, $before );
	}

	/**
	 * Adds the hosts that are not known.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, true> $hosts  The hosts.
	 * @param string              $before What is stored. What it loads already is known.
	 */
	private function add_hosts( array $hosts, string $before ): void {
		if ( ! $hosts ) {
			return;
		}
		$hosts = array_diff_key( $hosts, self::get_known_hosts() );
		if ( ! $hosts || '' === $before ) {
			$this->hosts += $hosts;
			return;
		}
		$known = array();
		foreach ( self::split( $before ) as $part ) {
			foreach ( parse_blocks( $part ) as $block ) {
				$known += self::find_hosts( $block['innerHTML'] ) + self::find_hosts_in_data( $block['attrs'], (string) $block['blockName'] );
			}
		}
		$this->hosts += array_diff_key( $hosts, $known );
	}

	/**
	 * Adds the texts of data that is no content, such as the captions of files and the options of a pattern.
	 *
	 * @since 7.3.0
	 *
	 * @param array<mixed> $data The data.
	 */
	private function add_data( array $data ): void {
		array_walk_recursive(
			$data,
			function ( $value ): void {
				$this->add( is_string( $value ) ? $value : '', '' );
			}
		);
		$this->add_attributes( '', $data );
		$this->add_hosts( self::find_hosts_in_data( $data, '' ), '' );
	}

	/**
	 * Adds what is unsafe in the attributes of a block, and is not HTML.
	 *
	 * @since 7.3.0
	 *
	 * @param string       $name Name of the block.
	 * @param array<mixed> $data The attributes.
	 */
	private function add_attributes( string $name, array $data ): void {
		array_walk_recursive(
			$data,
			function ( $value, $key ) use ( $name ): void {
				if ( ! is_string( $value ) || '' === $value ) {
					return;
				}
				if ( 'css' === $key || ( preg_match( '/(?:href|link|src|url)$/i', (string) $key ) && WP_Block_Markup_Site_Checker::is_script( $value ) ) ) {
					$this->unsafe[ trim( "$key $name" ) ] = true;
				}
			}
		);
	}

	/**
	 * Adds the values of styles.
	 *
	 * @since 7.3.0
	 *
	 * @param array<mixed> $data The styles.
	 */
	private function add_styles( array $data ): void {
		array_walk_recursive(
			$data,
			function ( $value, $key ): void {
				// These end the value, or write one of the others in another way. The ability refuses `css` itself.
				if ( 'css' !== $key && is_string( $value ) && preg_match( '/[{};<\\\\]|@import|\/\*/i', $value ) ) {
					$this->unsafe[ (string) $key ] = true;
				}
			}
		);
		$this->add_hosts( self::find_hosts_in_data( $data, '' ), '' );
	}

	/**
	 * Splits content into its blocks, each without its inner blocks.
	 *
	 * @since 7.3.0
	 *
	 * @param string $content The content.
	 * @return string[] Markup.
	 */
	private static function split( string $content ): array {
		if ( ! has_blocks( $content ) ) {
			return '' === trim( $content ) ? array() : array( $content );
		}
		$parts  = array();
		$blocks = parse_blocks( $content );
		while ( $blocks ) {
			$block = array_shift( $blocks );
			array_push( $blocks, ...$block['innerBlocks'] );
			if ( null !== $block['blockName'] || '' !== trim( $block['innerHTML'] ) ) {
				$parts[] = get_comment_delimited_block_content( $block['blockName'], $block['attrs'], $block['innerHTML'] );
			}
		}
		return $parts;
	}

	/**
	 * Finds the servers from which HTML loads something without a click, or to which it sends something.
	 *
	 * @since 7.3.0
	 *
	 * @param string $html The HTML.
	 * @return array<string, true> The hosts.
	 */
	private static function find_hosts( string $html ): array {
		$hosts     = self::find_hosts_in_css( $html );
		$processor = new WP_HTML_Tag_Processor( $html );
		while ( $processor->next_tag() ) {
			$tag = $processor->get_tag();
			foreach ( $processor->get_attribute_names_with_prefix( '' ) ?? array() as $attribute ) {
				$value = $processor->get_attribute( $attribute );
				if ( ! is_string( $value ) || in_array( $attribute, array( 'cite', 'longdesc', 'xmlns' ), true ) || ( 'href' === $attribute && in_array( $tag, array( 'A', 'AREA' ), true ) ) ) {
					continue;
				}
				if ( 'style' === $attribute ) {
					$hosts += self::find_hosts_in_css( $value );
				} elseif ( 'srcset' === $attribute || 'imagesrcset' === $attribute || 'ping' === $attribute ) {
					foreach ( preg_split( '/[\s,]+/', $value ) as $address ) {
						$hosts += self::get_host( $address );
					}
				} elseif ( in_array( $attribute, wp_kses_uri_attributes(), true ) || in_array( $attribute, array( 'src', 'poster', 'data', 'background', 'action', 'formaction', 'href' ), true ) ) {
					$hosts += self::get_host( $value );
				}
			}
		}
		// WordPress asks the server behind an address on a line of its own how to show it. See WP_Embed::autoembed().
		if ( preg_match_all( '~^\s*(?:<p[^>]*>)?\s*(https?://[^\s<>"]+)\s*(?:</p>)?\s*$~im', $html, $matches ) ) {
			foreach ( $matches[1] as $address ) {
				$hosts += self::get_host( $address );
			}
		}
		return $hosts;
	}

	/**
	 * Finds the servers in data, such as the attributes of a block.
	 *
	 * @since 7.3.0
	 *
	 * @param array<mixed> $data The data.
	 * @param string       $name Name of the block that has it, or an empty string.
	 * @return array<string, true> The hosts.
	 */
	private static function find_hosts_in_data( array $data, string $name ): array {
		$hosts = array();
		array_walk_recursive(
			$data,
			static function ( $value, $key ) use ( $name, &$hosts ): void {
				if ( ! is_string( $value ) || '' === $value ) {
					return;
				}
				$hosts  += str_contains( $value, '<' ) ? self::find_hosts( $value ) : self::find_hosts_in_css( $value );
				$is_link = preg_match( '/(?:href|link)$/i', (string) $key ) || ( 'url' === $key && in_array( $name, self::LINK_BLOCKS, true ) );
				if ( ! $is_link ) {
					$hosts += self::get_host( $value );
				}
			}
		);
		return $hosts;
	}

	/**
	 * Finds the servers in CSS.
	 *
	 * @since 7.3.0
	 *
	 * @param string $css The CSS.
	 * @return array<string, true> The hosts.
	 */
	private static function find_hosts_in_css( string $css ): array {
		$hosts = array();
		if ( preg_match_all( '/(?:url|src|image|image-set)\s*\(\s*["\']?\s*([^"\')\s]+)/i', $css, $matches ) ) {
			foreach ( $matches[1] as $address ) {
				$hosts += self::get_host( $address );
			}
		}
		return $hosts;
	}

	/**
	 * Returns the host of an address, as a browser reads it.
	 *
	 * @since 7.3.0
	 *
	 * @param string $address The address.
	 * @return array<string, true> The host, or nothing for an address on the same site.
	 */
	private static function get_host( string $address ): array {
		// Browsers ignore these, and a backslash is a slash for them.
		$address = str_replace( '\\', '/', (string) preg_replace( '/^[\x00-\x20]+|[\t\r\n]+/', '', $address ) );
		if ( ! preg_match( '~^(?:(?:https?|wss?|ftp):/*|//+)([^/?#]+)~i', $address, $matches ) ) {
			return array();
		}
		$host = strtolower( (string) preg_replace( '/^.*@|:\d*$/', '', $matches[1] ) );
		return '' === $host ? array() : array( $host => true );
	}

	/**
	 * Returns the servers that belong to the site, or that its theme and its styles use already.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, true> The hosts.
	 */
	private static function get_known_hosts(): array {
		$hosts = self::get_host( home_url() ) + self::get_host( site_url() ) + self::get_host( content_url() ) + self::get_host( (string) wp_get_upload_dir()['baseurl'] );

		// The files can be on a server of their own.
		$files = get_posts(
			array(
				'post_type'   => 'attachment',
				'numberposts' => 1,
				'fields'      => 'ids',
			)
		);
		if ( $files ) {
			$hosts += self::get_host( (string) wp_get_attachment_url( $files[0] ) );
		}
		$hosts += self::find_hosts_in_data( WP_Theme_JSON_Resolver::get_merged_data()->get_raw_data(), '' );

		/**
		 * Filters the servers from which abilities can use images and other files without asking a person.
		 *
		 * @since 7.3.0
		 *
		 * @param string[] $hosts Names, such as `images.example.org`.
		 */
		return array_fill_keys( array_map( 'strval', (array) apply_filters( 'wp_ability_known_hosts', array_map( 'strval', array_keys( $hosts ) ) ) ), true );
	}
}
