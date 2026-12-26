<?php
/**
 * Runs: WP_Run_Pause class
 *
 * @package WordPress
 * @subpackage Runs
 * @since 7.3.0
 */

/**
 * Leaves the callback of a run, which is called again later.
 *
 * A callback must not catch this. When it does, the next call to the run throws it again.
 *
 * @since 7.3.0
 */
final class WP_Run_Pause extends Exception {}
