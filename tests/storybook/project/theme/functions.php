<?php
add_action(
	'init',
	static fn () => register_block_style(
		'core/quote',
		array(
			'name'         => 'plaque',
			'label'        => 'Plaque',
			'inline_style' => '.wp-block-quote.is-style-plaque{border:2px solid}',
		)
	)
);
add_action( 'after_setup_theme', static fn () => load_theme_textdomain( 'bay', __DIR__ . '/languages' ) );
