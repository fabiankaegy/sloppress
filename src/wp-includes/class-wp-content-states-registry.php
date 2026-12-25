<?php
/**
 * WP_Content_States_Registry class.
 *
 * @package WordPress
 * @since 7.3.0
 */

/**
 * The registered states.
 *
 * @since 7.3.0
 * @access private
 */
final class WP_Content_States_Registry {
	/**
	 * States by their key, such as `-events-sold-out`.
	 *
	 * @since 7.3.0
	 * @var array[]
	 */
	public static array $states = array();
}
