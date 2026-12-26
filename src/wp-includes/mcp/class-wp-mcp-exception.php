<?php
/**
 * MCP: WP_MCP_Exception class
 *
 * @package WordPress
 * @subpackage MCP
 * @since 7.3.0
 */

/**
 * An error of the protocol, which ends a request.
 *
 * @since 7.3.0
 * @access private
 */
class WP_MCP_Exception extends Exception {

	/**
	 * More about the error, for the client.
	 *
	 * @var array|null
	 */
	public $data;

	/**
	 * The status of the HTTP response.
	 *
	 * @var int
	 */
	public $status;

	/**
	 * Constructor.
	 *
	 * @param string     $message The message.
	 * @param int        $code    The code of JSON-RPC.
	 * @param array|null $data    Optional. More about it.
	 * @param int        $status  Optional. The status of the HTTP response. Default 400.
	 */
	public function __construct( $message, $code, $data = null, $status = 400 ) {
		parent::__construct( $message, $code );
		$this->data   = $data;
		$this->status = $status;
	}
}
