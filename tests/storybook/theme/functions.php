<?php
add_action( 'init', static fn () => register_block_type( __DIR__ . '/blocks/note' ) );
