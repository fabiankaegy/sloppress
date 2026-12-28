<?php
/**
 * Skills: guides that tell an agent how to do something on this site.
 *
 * A skill is a folder with a `SKILL.md`, in the open format of agentskills.io, and other files that it mentions. A theme or a
 * plugin only has to put it at `skills/<name>/SKILL.md`. Nothing reads these folders until somebody asks for skills.
 *
 * @package WordPress
 * @subpackage Skills
 * @since 7.3.0
 */

/**
 * Registers a skill that is not in the `skills` folder of a theme or a plugin, or that PHP writes.
 *
 * Call it on the `wp_skills_init` action, which only runs when somebody asks for skills.
 *
 * @since 7.3.0
 *
 * @param string $name The name, with the one of the plugin or theme before it, such as `my-shop/refunds`. The last part is the
 *                     `name` in `SKILL.md`: lowercase letters, numbers and dashes.
 * @param array  $args {
 *     The skill. It needs `path` or `files`.
 *
 *     @type string   $path       The folder with the `SKILL.md`.
 *     @type callable $files      Returns the files as text, by their path in the folder. One is `SKILL.md`.
 *     @type string   $capability Optional. What someone needs to read it. Default 'edit_posts'.
 * }
 * @return bool Whether it is registered.
 */
function wp_register_skill( $name, $args ) {
	return _wp_get_skills_registry()->register( $name, $args );
}

/**
 * Returns the skills that the current user can read.
 *
 * @since 7.3.0
 *
 * @return array[] {
 *     The skills by name.
 *
 *     @type string $name        The name, such as `my-shop/refunds`.
 *     @type array  $frontmatter What is at the start of `SKILL.md`, with `name` and `description`.
 *     @type array  $files       The size and the SHA-256 hash of each file, by its path.
 * }
 */
function wp_get_skills() {
	return _wp_get_skills_registry()->get_all();
}

/**
 * Returns a file of a skill that the current user can read.
 *
 * @since 7.3.0
 *
 * @param string $name The name of the skill.
 * @param string $file Optional. The path of the file in the folder. Default 'SKILL.md'.
 * @return string|null The content, or null when there is no such file.
 */
function wp_get_skill_file( $name, $file = 'SKILL.md' ) {
	return _wp_get_skills_registry()->get_file( $name, $file );
}

/**
 * Returns the registry, and fills it at the first use.
 *
 * @since 7.3.0
 * @access private
 *
 * @return WP_Skills_Registry The registry.
 */
function _wp_get_skills_registry() {
	static $registry = null;
	if ( ! $registry ) {
		require_once ABSPATH . WPINC . '/class-wp-skills-registry.php';
		require_once ABSPATH . WPINC . '/class-wp-site-content-skill.php';
		$registry = new WP_Skills_Registry();
		$registry->register_folders();
		$registry->register( 'site/site-content', array( 'files' => array( 'WP_Site_Content_Skill', 'get_files' ) ) );

		/**
		 * Fires when somebody asks for skills. Register yours here.
		 *
		 * @since 7.3.0
		 */
		do_action( 'wp_skills_init' );
	}
	return $registry;
}
