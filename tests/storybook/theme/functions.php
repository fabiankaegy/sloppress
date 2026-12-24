<?php
add_action( 'init', static fn () => wp_register_react_app( __DIR__ . '/build' ) );
