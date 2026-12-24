<?php
/**
 * Core blocks are built from Gutenberg's source, which can already call a
 * function that has not been added to core. Such a call is a fatal error as
 * soon as the block renders.
 *
 * @group blocks
 *
 * @coversNothing
 */
class Blocks_CoreBlockFunctionsExist_Test extends WP_UnitTestCase {
	/**
	 * Tests that core has every `wp_*` function that the core blocks call.
	 */
	public function test_core_blocks_only_call_functions_that_exist() {
		$files   = glob( ABSPATH . WPINC . '/blocks/*.php' );
		$missing = array();

		foreach ( $files as $file ) {
			$tokens = array_values(
				array_filter(
					token_get_all( file_get_contents( $file ) ),
					static function ( $token ) {
						return ! is_array( $token ) || ! in_array( $token[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true );
					}
				)
			);

			foreach ( $tokens as $index => $token ) {
				if (
					! is_array( $token ) ||
					T_STRING !== $token[0] ||
					! str_starts_with( $token[1], 'wp_' ) ||
					'(' !== ( $tokens[ $index + 1 ] ?? null )
				) {
					continue;
				}

				$previous = $tokens[ $index - 1 ];
				if ( is_array( $previous ) && in_array( $previous[0], array( T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW ), true ) ) {
					continue;
				}

				if ( ! function_exists( $token[1] ) ) {
					$missing[] = $token[1] . '() in ' . basename( $file ) . ':' . $token[2];
				}
			}
		}

		$this->assertNotEmpty( $files, 'The core blocks should be built.' );
		$this->assertSame( array(), $missing, 'Core blocks call functions that core does not have.' );
	}
}
