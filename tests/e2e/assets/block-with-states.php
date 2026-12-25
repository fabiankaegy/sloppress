<?php
/**
 * Plugin Name: Example: a block with a state
 * Description: Links to topics. The block says which one is current, so a theme can design it.
 */

add_action(
	'init',
	static function () {
		register_block_type(
			'example/topics',
			array(
				'title'           => 'Topics',
				'category'        => 'widgets',
				'selectors'       => array(
					'states' => array( '-current' => '> a[aria-current]' ),
				),
				'supports'        => array(
					'autoRegister' => true,
					'color'        => true,
					'states'       => array(
						'-current' => array( 'label' => 'Current topic' ),
					),
				),
				'render_callback' => static function () {
					$links = '';
					foreach ( array( 'Plants', 'Tools' ) as $topic ) {
						$is_current = ( $_GET['topic'] ?? 'Plants' ) === $topic;
						$links     .= sprintf( '<a href="?topic=%1$s"%2$s>%1$s</a> ', $topic, $is_current ? ' aria-current="page"' : '' );
					}
					return sprintf( '<nav aria-label="Topics" %s>%s</nav>', get_block_wrapper_attributes(), $links );
				},
			)
		);
	}
);
