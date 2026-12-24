<?php
/**
 * Plugin Name: React Demo
 * Description: A page and blocks that React renders in PHP. See `tools/slopfork/react/README.md`.
 *
 * @package WordPress
 */

add_action(
	'init',
	static function () {
		if ( ! function_exists( 'wp_supports_react_server' ) || ! wp_supports_react_server() ) {
			return;
		}
		wp_register_react_app( __DIR__ . '/build/journal' );
		wp_register_react_app( __DIR__ . '/build/poll' );

		// The components also replace the details block of WordPress.
		wp_register_react_app( __DIR__ . '/build/blocks' );

		// Blocks of WordPress as single components, to compare them with the originals.
		wp_register_react_app( __DIR__ . '/build/core' );
		wp_register_icon_collection( 'social', array( 'label' => 'Social' ) );
		foreach ( array( 'bluesky', 'github', 'instagram', 'mastodon', 'wordpress', 'youtube' ) as $name ) {
			$service = block_core_social_link_services( $name );
			wp_register_icon(
				"social/$name",
				array(
					'label'   => $service['name'],
					'content' => $service['icon'],
				)
			);
		}

		register_post_meta(
			'post',
			'react_demo_likes',
			array(
				'type'         => 'integer',
				'single'       => true,
				'show_in_rest' => true,
			)
		);

		// A block can also render an app itself.
		register_block_type(
			'react-demo/poll',
			array(
				'title'           => 'Poll',
				'category'        => 'widgets',
				'supports'        => array(
					'autoRegister'  => true,
					'interactivity' => array( 'clientNavigation' => true ),
				),
				'style_handles'   => array( 'react-react-demo-poll' ),
				'attributes'      => array(
					'question' => array( 'type' => 'string' ),
					'answers'  => array(
						'type'    => 'array',
						'default' => array(),
					),
				),
				'render_callback' => static fn ( $attributes ) => wp_render_react_app( 'react-demo/poll', $attributes + array( 'post' => get_the_ID() ) ),
			)
		);
	}
);

// Plugins can change the HTML of a block, no matter whether PHP or React renders it.
add_filter(
	'render_block_react-demo/archive',
	static fn ( $html ) => preg_replace_callback(
		'~(<time datetime="([^"]+)">[^<]*)(</time>)~i',
		static fn ( $time ) => strtotime( $time[2] . ' UTC' ) > time() - WEEK_IN_SECONDS ? "$time[1] <mark>" . esc_html__( 'New' ) . "</mark>$time[3]" : $time[0],
		$html
	)
);

// What the block with posts reads from the address.
add_filter( 'query_vars', static fn ( $names ) => array( ...$names, 'posts-search', 'posts-page' ) );

// The page is at `/?journal`, and `/?journal=<id>` has one entry.
add_action(
	'template_redirect',
	static function () {
		if ( isset( $_GET['journal'] ) ) {
			wp_stream_react_app( 'react-demo/journal', array( 'entry' => absint( $_GET['journal'] ) ) );
			exit;
		}
	}
);
