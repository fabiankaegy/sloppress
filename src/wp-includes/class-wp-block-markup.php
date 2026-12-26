<?php
/**
 * Blocks API: WP_Block_Markup class
 *
 * @package WordPress
 * @subpackage Blocks
 * @since 7.3.0
 */

/**
 * Creates, reads, searches, edits, checks, and updates the markup of blocks.
 *
 * The markup is what the block editor saves for the same blocks, so it loads there without
 * validation errors. None of these methods saves anything.
 *
 * @since 7.3.0
 */
final class WP_Block_Markup {

	/**
	 * Creates the markup of a list of blocks.
	 *
	 * Problems with the blocks are never ignored or repaired, except for unclosed tags and
	 * unescaped characters in rich text. `validate()` finds more problems, such as colors that
	 * the theme does not have.
	 *
	 * @since 7.3.0
	 *
	 * @param array $blocks {
	 *     List of blocks.
	 *
	 *     @type string $name        Block name, including the namespace.
	 *     @type array  $attributes  Optional. Block attributes, including the ones that are stored in the
	 *                               HTML, such as the `content` of a paragraph. Default empty array.
	 *     @type array  $innerBlocks Optional. List of blocks inside of this block. Default empty array.
	 * }
	 * @return string|WP_Error Block markup, or an error with a message for each problem.
	 */
	public static function create( array $blocks ) {
		self::load();

		return ( new WP_Block_Markup_Creator() )->create( $blocks );
	}

	/**
	 * Creates the content of a new post from a list of blocks.
	 *
	 * Finds the problems of `create()` and `validate()`. Only patterns may bring their own problems.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $blocks    List of blocks, in the format of `create()`. A copy of the pattern replaces
	 *                           each core/pattern block, or a reference if the pattern is synced.
	 * @param string  $post_type Optional. Post type of the content, which can limit the blocks. Default empty string.
	 * @return string|WP_Error Block markup, or an error with a message for each problem.
	 */
	public static function create_content( array $blocks, string $post_type = '' ) {
		self::load();

		return ( new WP_Block_Markup_Editor( '', $post_type ) )->create( $blocks );
	}

	/**
	 * Reads the blocks in block markup.
	 *
	 * Without `$refs`, this is an outline with a short text for each block. With them, it is all
	 * details of these blocks, in the format of `create()`.
	 *
	 * @since 7.3.0
	 *
	 * @param string        $content   Block markup.
	 * @param string[]|null $refs      Optional. References of the blocks to read. Default null, for the outline of all blocks.
	 * @param string        $post_type Optional. Post type of the content, which can limit the blocks. Default empty string.
	 * @return array[]|WP_Error {
	 *     List of blocks, or an error if a reference does not exist.
	 *
	 *     @type string   $ref         Reference to the block for `edit()`. Stays the same until the block changes.
	 *     @type string   $name        Block name. Left out for HTML outside of blocks.
	 *     @type string   $label       Only if the block has one. Name that people gave the block, or the name of its pattern.
	 *     @type string   $text        Only in the outline. Start of the text of the block, without its inner blocks.
	 *     @type array    $attributes  Only with `$refs`. Attributes that do not have their default value.
	 *     @type string[] $problems    Only if there are any. Problems that `validate()` finds in the block.
	 *     @type array[]  $innerBlocks Only if there are any. Blocks inside of the block.
	 * }
	 */
	public static function read( string $content, ?array $refs = null, string $post_type = '' ) {
		self::load();

		return ( new WP_Block_Markup_Editor( $content, $post_type ) )->read( $refs );
	}

	/**
	 * Finds the blocks with a text.
	 *
	 * A block matches if its own text has all of the words, also as a part of longer words. The text
	 * of its inner blocks does not count, and neither do its other attributes.
	 *
	 * @since 7.3.0
	 *
	 * @param string $content Block markup.
	 * @param string $search  Words to look for, in any order.
	 * @return array[] {
	 *     List of blocks, in the order of the content.
	 *
	 *     @type string $ref  Reference to the block for `read()` and `edit()`.
	 *     @type string $path Where the block is, in the format of `validate()`.
	 *     @type string $text The part of the text with the first word.
	 * }
	 */
	public static function search( string $content, string $search ): array {
		self::load();

		return ( new WP_Block_Markup_Editor( $content, '' ) )->search( $search );
	}

	/**
	 * Changes some blocks in block markup, and keeps the exact source of all others.
	 *
	 * Either makes all changes, or none. Refuses changes to blocks that are not the same anymore as
	 * when they were read, changes that people locked, and changes that add a problem that
	 * `validate()` finds. Only patterns may bring their own problems.
	 *
	 * @since 7.3.0
	 *
	 * @param string  $content   Block markup.
	 * @param array[] $edits {
	 *     List of changes. All references are the ones from before the first change.
	 *
	 *     @type string $action     What to do: `update`, `insert`, `move`, or `remove`.
	 *     @type string $ref        Reference of the block to update, move, or remove.
	 *     @type array  $attributes Only for `update`. The attributes to change. Null resets an attribute.
	 *     @type bool   $can_lose_content Only for `update` without attributes, which repairs a block. Whether texts can go
	 *                              that do not fit into it. Otherwise they are an error.
	 *     @type array  $blocks     Only for `insert`. List of blocks, in the format of `create()`. A copy of the
	 *                              pattern replaces each core/pattern block, or a reference if it is synced.
	 *     @type string $to         Optional. Only for `insert` and `move`. Reference of the block that `position`
	 *                              is about. Default is the whole content.
	 *     @type string $position   Optional. Only for `insert` and `move`: `before` or `after` that block, or at the
	 *                              `start` or `end` inside of it. Default 'end'.
	 * }
	 * @param string  $post_type Optional. Post type of the content, which can limit the blocks. Default empty string.
	 * @return string|WP_Error Block markup, or an error with a message for each problem.
	 */
	public static function edit( string $content, array $edits, string $post_type = '' ) {
		self::load();

		return ( new WP_Block_Markup_Editor( $content, $post_type ) )->edit( $edits );
	}

	/**
	 * Changes attributes of one block, and creates its HTML again like the editor.
	 *
	 * Unlike `edit()`, this does not check if the values fit the site.
	 *
	 * @since 7.3.0
	 *
	 * @param string $markup  Markup of one block. Its inner blocks stay as they are.
	 * @param array  $changes Attributes to change. Null resets one.
	 * @return string|WP_Error Block markup, or an error if PHP can not save this block.
	 */
	public static function change_attributes( string $markup, array $changes ) {
		self::load();

		return ( new WP_Block_Markup_Editor( $markup, '' ) )->change_first_block( $changes );
	}

	/**
	 * Checks block markup.
	 *
	 * These problems are the ones that the block editor finds when it loads a post:
	 *
	 * - `invalid_markup`: The editor shows an error instead of the block.
	 * - `outdated_markup`: The editor reads the block as an older version, and changes its markup.
	 * - `ignored_attribute`: The editor removes the attribute from the block comment.
	 * - `unknown_block`: The block is not registered.
	 * - `html_outside_blocks`: The editor shows the HTML in a Classic block.
	 * - `not_checked`: PHP cannot tell if the block is valid.
	 *
	 * The editor loads the other ones without an error, but people could not make them there:
	 *
	 * - `wrong_nesting`: The block is not allowed where it is.
	 * - `unknown_value`: The site does not have the design token, block style, layout type, or pattern.
	 * - `unsupported_style`: The block does nothing with this part of the `style` attribute.
	 * - `unsafe_html`: A link or an event handler runs a script.
	 * - `raw_html`: There is a block for this HTML, or it has controls that nobody can change in the editor.
	 * - `hidden_with_css`: The CSS of a block hides something that everybody can still find on the page.
	 *
	 * Rules and block styles that only exist in JavaScript are not known here.
	 *
	 * @since 7.3.0
	 *
	 * @param string $content   Block markup.
	 * @param string $post_type Optional. Post type of the content, which can limit the blocks. Default empty string.
	 * @return array[] {
	 *     List of problems, or an empty array if there are none.
	 *
	 *     @type string $path     Where the block or attribute is, in the format of the errors of `create()`.
	 *     @type string $code     Problem code.
	 *     @type string $message  Description.
	 *     @type string $expected Only for `invalid_markup`. The HTML that the block should have, without its inner blocks.
	 * }
	 */
	public static function validate( string $content, string $post_type = '' ): array {
		self::load();

		return array_merge(
			( new WP_Block_Markup_Validator() )->validate( $content ),
			( new WP_Block_Markup_Site_Checker() )->check( $content, $post_type )
		);
	}

	/**
	 * Updates blocks with older markup, like the block editor does when someone opens and saves a post.
	 *
	 * Repeats this until nothing changes, because some blocks need several steps.
	 *
	 * Everything else stays as it is, including blocks that are not valid, and blocks that only the
	 * editor can check. `validate()` finds these.
	 *
	 * The result differs from the editor in three ways, so that nothing is lost and escaped HTML is
	 * safe: Attributes that no older version of the block knows stay in the block comment, blocks stay
	 * as they are if the new markup would not be valid or would have incorrectly nested HTML, and
	 * escaped HTML in old lists stays escaped.
	 *
	 * @since 7.3.0
	 *
	 * @param string $content Block markup.
	 * @return string Block markup. The same string if there is nothing to update.
	 */
	public static function update( string $content ): string {
		self::load();

		return ( new WP_Block_Markup_Updater() )->update( $content );
	}

	/**
	 * Loads the code for all of this, which most requests do not need.
	 *
	 * @since 7.3.0
	 *
	 * @access private
	 */
	public static function load(): void {
		require_once ABSPATH . WPINC . '/class-wp-block-html-node.php';
		require_once ABSPATH . WPINC . '/class-wp-block-save-runtime.php';
		// Written by the build.
		require_once ABSPATH . WPINC . '/blocks/save.php';
		require_once ABSPATH . WPINC . '/class-wp-block-type-details.php';
		require_once ABSPATH . WPINC . '/class-wp-block-design-tokens.php';
		require_once ABSPATH . WPINC . '/class-wp-block-pattern-content.php';
		require_once ABSPATH . WPINC . '/class-wp-block-pattern-parts.php';
		require_once ABSPATH . WPINC . '/class-wp-block-pattern-maker.php';
		require_once ABSPATH . WPINC . '/class-wp-block-markup-creator.php';
		require_once ABSPATH . WPINC . '/class-wp-block-markup-tree.php';
		require_once ABSPATH . WPINC . '/class-wp-block-markup-validator.php';
		require_once ABSPATH . WPINC . '/class-wp-block-markup-site-checker.php';
		require_once ABSPATH . WPINC . '/class-wp-block-markup-updater.php';
		require_once ABSPATH . WPINC . '/class-wp-block-unfinished-finder.php';
		require_once ABSPATH . WPINC . '/class-wp-block-markup-editor.php';
		require_once ABSPATH . WPINC . '/class-wp-block-markup-undo.php';
		require_once ABSPATH . WPINC . '/class-wp-written-value.php';
		require_once ABSPATH . WPINC . '/class-wp-value-places.php';
	}
}
