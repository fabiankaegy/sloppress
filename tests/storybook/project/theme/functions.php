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
