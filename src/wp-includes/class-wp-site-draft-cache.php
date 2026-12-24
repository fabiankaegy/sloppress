<?php
/**
 * Object cache: WP_Site_Draft_Cache class
 *
 * @package WordPress
 * @since 7.3.0
 */

/**
 * Takes the place of the object cache while a part of a request works with a site draft.
 *
 * Nothing of it stays, and nothing from the live site is in it. The functions of an object cache drop-in call the
 * methods of `$wp_object_cache`, so this works with every drop-in that does it like WordPress. `is_used()` finds out.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Site_Draft_Cache {
	/**
	 * The values, by group and key.
	 *
	 * @since 7.3.0
	 * @var array<string, array<int|string, mixed>>
	 */
	private array $values = array();

	/**
	 * Returns whether `wp_cache_*()` functions use this object.
	 *
	 * @since 7.3.0
	 *
	 * @return bool Whether they do.
	 */
	public function is_used(): bool {
		$group = 'site-draft-' . spl_object_id( $this );
		wp_cache_set( 'probe', 1, $group );
		$is_used = array( 'probe' => 1 ) === ( $this->values[ $group ] ?? null );
		unset( $this->values[ $group ] );
		return $is_used;
	}

	// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- These are the methods of WP_Object_Cache.

	public function get( $key, $group = 'default', $force = false, &$found = null ) {
		$group = $group ? $group : 'default';
		$found = array_key_exists( $key, $this->values[ $group ] ?? array() );
		$value = $found ? $this->values[ $group ][ $key ] : false;
		return is_object( $value ) ? clone $value : $value;
	}

	public function set( $key, $data, $group = 'default', $expire = 0 ) {
		$this->values[ $group ? $group : 'default' ][ $key ] = is_object( $data ) ? clone $data : $data;
		return true;
	}

	public function add( $key, $data, $group = 'default', $expire = 0 ) {
		$this->get( $key, $group, false, $found );
		return ! $found && $this->set( $key, $data, $group );
	}

	public function replace( $key, $data, $group = 'default', $expire = 0 ) {
		$this->get( $key, $group, false, $found );
		return $found && $this->set( $key, $data, $group );
	}

	public function delete( $key, $group = 'default', $deprecated = false ) {
		$this->get( $key, $group, false, $found );
		unset( $this->values[ $group ? $group : 'default' ][ $key ] );
		return $found;
	}

	public function incr( $key, $offset = 1, $group = 'default' ) {
		$value = $this->get( $key, $group, false, $found );
		if ( ! $found ) {
			return false;
		}
		$value = max( 0, (int) $value + (int) $offset );
		$this->set( $key, $value, $group );
		return $value;
	}

	public function decr( $key, $offset = 1, $group = 'default' ) {
		return $this->incr( $key, -$offset, $group );
	}

	public function get_multiple( $keys, $group = 'default', $force = false ) {
		$values = array();
		foreach ( $keys as $key ) {
			$values[ $key ] = $this->get( $key, $group );
		}
		return $values;
	}

	public function set_multiple( array $data, $group = '', $expire = 0 ) {
		$result = array();
		foreach ( $data as $key => $value ) {
			$result[ $key ] = $this->set( $key, $value, $group );
		}
		return $result;
	}

	public function add_multiple( array $data, $group = '', $expire = 0 ) {
		$result = array();
		foreach ( $data as $key => $value ) {
			$result[ $key ] = $this->add( $key, $value, $group );
		}
		return $result;
	}

	public function delete_multiple( array $keys, $group = '' ) {
		$result = array();
		foreach ( $keys as $key ) {
			$result[ $key ] = $this->delete( $key, $group );
		}
		return $result;
	}

	public function flush() {
		$this->values = array();
		return true;
	}

	public function flush_group( $group ) {
		unset( $this->values[ $group ] );
		return true;
	}

	// phpcs:enable

	/**
	 * Does nothing for all other methods, such as the ones for global groups.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name      Method.
	 * @param array  $arguments Arguments.
	 * @return bool False.
	 */
	public function __call( $name, $arguments ) {
		return false;
	}
}
