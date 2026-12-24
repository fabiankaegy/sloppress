<?php
/**
 * Registers the pattern categories that the slots of the patterns accept.
 *
 * @package WordPress
 */

add_action(
	'init',
	static function () {
		register_block_pattern_category( 'components-demo-cards', array( 'label' => __( 'Cards', 'components-demo' ) ) );
		register_block_pattern_category( 'components-demo-people', array( 'label' => __( 'People', 'components-demo' ) ) );
		register_block_pattern_category( 'components-demo-plans', array( 'label' => __( 'Plans', 'components-demo' ) ) );
	}
);
