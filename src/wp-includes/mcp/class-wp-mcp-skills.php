<?php
/**
 * MCP: WP_MCP_Skills class
 *
 * @package WordPress
 * @subpackage MCP
 * @since 7.3.0
 */

/**
 * Gives the skills of the site to AI apps: with the extension for skills, as resources, and as a tool.
 *
 * Apps that know skills use the extension. All others get the tool `read-skill`, which has the same files.
 *
 * @since 7.3.0
 * @access private
 */
class WP_MCP_Skills {

	const EXTENSION = 'io.modelcontextprotocol/skills';
	const TOOL      = 'read-skill';

	/**
	 * Returns the skills in the format of the extension.
	 *
	 * @return array[] The skills.
	 */
	public function get_all() {
		return array_values( array_map( array( $this, 'get_skill' ), wp_get_skills() ) );
	}

	/**
	 * Returns a skill.
	 *
	 * @param string $uri The address of its `SKILL.md`.
	 * @return array|null The skill.
	 */
	public function get( $uri ) {
		list( $name, $file ) = $this->parse_uri( $uri );
		return 'SKILL.md' === $file ? $this->get_skill( wp_get_skills()[ $name ] ) : null;
	}

	/**
	 * Describes a skill with its files.
	 *
	 * @param array $skill The skill. See wp_get_skills().
	 * @return array The skill in the format of the extension.
	 */
	private function get_skill( $skill ) {
		$resources = array();
		foreach ( $skill['files'] as $file => $data ) {
			$resources[] = array(
				'uri'    => $this->get_uri( $skill['name'], $file ),
				'digest' => 'sha256:' . $data['hash'],
				'size'   => $data['size'],
			);
		}
		return array(
			'uri'         => $this->get_uri( $skill['name'], 'SKILL.md' ),
			'frontmatter' => $skill['frontmatter'],
			'resources'   => $resources,
		);
	}

	/**
	 * Returns the list of resources: only the start of each skill, which mentions its other files.
	 *
	 * @return array[] The resources.
	 */
	public function get_resources() {
		$resources = array();
		foreach ( wp_get_skills() as $name => $skill ) {
			$resources[] = $this->get_resource( $name, 'SKILL.md', $skill );
		}
		return $resources;
	}

	/**
	 * Describes a file as a resource.
	 *
	 * @param string $name  The name of the skill.
	 * @param string $file  The path of the file.
	 * @param array  $skill The skill. See wp_get_skills().
	 * @return array The resource.
	 */
	private function get_resource( $name, $file, $skill ) {
		$resource = array(
			'uri'      => $this->get_uri( $name, $file ),
			'name'     => basename( $file ),
			'mimeType' => $this->get_mime_type( $file ),
			'size'     => $skill['files'][ $file ]['size'],
		);
		if ( 'SKILL.md' === $file ) {
			$resource['name']        = $skill['frontmatter']['name'];
			$resource['description'] = $skill['frontmatter']['description'];
		}
		return $resource;
	}

	/**
	 * Returns what is in a folder of a skill, without what is in the folders below it.
	 *
	 * @param string $uri The address of the folder.
	 * @return array[]|null The files and folders as resources, or null when there is no such folder.
	 */
	public function get_directory( $uri ) {
		foreach ( wp_get_skills() as $name => $skill ) {
			$root = $this->get_uri( $name );
			if ( 0 !== strpos( "$uri/", "$root/" ) ) {
				continue;
			}
			$folder    = implode( '/', array_map( 'rawurldecode', explode( '/', substr( "$uri/", strlen( $root ) + 1 ) ) ) );
			$resources = array();
			foreach ( array_keys( $skill['files'] ) as $file ) {
				if ( '' !== $folder && 0 !== strpos( $file, $folder ) ) {
					continue;
				}
				$parts = explode( '/', substr( $file, strlen( $folder ) ), 2 );
				$path  = $folder . $parts[0];

				$resources[ $path ] = isset( $parts[1] ) ? array(
					'uri'      => $this->get_uri( $name, $path ),
					'name'     => $parts[0],
					'mimeType' => 'inode/directory',
				) : $this->get_resource( $name, $file, $skill );
			}
			return $resources ? array_values( $resources ) : null;
		}
		return null;
	}

	/**
	 * Reads a file.
	 *
	 * @param string $uri The address.
	 * @return array|null The result of the protocol, or null when there is no such file.
	 */
	public function read( $uri ) {
		list( $name, $file ) = $this->parse_uri( $uri );
		if ( ! $name ) {
			return null;
		}
		$content = wp_get_skill_file( $name, $file );
		return array(
			'contents' => array(
				array(
					'uri'      => $uri,
					'mimeType' => $this->get_mime_type( $file ),
				) + ( wp_is_valid_utf8( $content ) ? array( 'text' => $content ) : array( 'blob' => base64_encode( $content ) ) ),
			),
		);
	}

	/**
	 * Returns the tool for apps that do not know skills. What it says about each skill is all that these see at first.
	 *
	 * @return array|null The tool, or null without any skills.
	 */
	public function get_tool() {
		$list = '';
		foreach ( wp_get_skills() as $name => $skill ) {
			$list .= "\n- $name: " . trim( $skill['frontmatter']['description'] );
		}
		return '' === $list ? null : array(
			'name'        => self::TOOL,
			'title'       => __( 'Read a guide of the site' ),
			'description' => "Reads a guide for working on this site. When one fits your task, read it first:$list",
			'inputSchema' => array(
				'type'                 => 'object',
				'properties'           => array(
					'name' => array( 'type' => 'string' ),
					'file' => array(
						'type'        => 'string',
						'description' => 'Another file that the guide mentions, such as "references/patterns.md".',
					),
				),
				'required'             => array( 'name' ),
				'additionalProperties' => false,
			),
			'annotations' => array( 'readOnlyHint' => true ),
		);
	}

	/**
	 * Runs that tool.
	 *
	 * @param array $arguments The `name` of the skill, and maybe a `file`.
	 * @return string|WP_Error The text of the file.
	 */
	public function run_tool( $arguments ) {
		$name    = is_string( $arguments['name'] ?? null ) ? $arguments['name'] : '';
		$file    = is_string( $arguments['file'] ?? null ) ? $arguments['file'] : 'SKILL.md';
		$skills  = wp_get_skills();
		$content = wp_get_skill_file( $name, $file );
		if ( null !== $content ) {
			return $content;
		}
		return new WP_Error( 'mcp_not_found', isset( $skills[ $name ] ) ? "$name has no file \"$file\". It has: " . implode( ', ', array_keys( $skills[ $name ]['files'] ) ) . '.' : "There is no guide \"$name\". There are: " . implode( ', ', array_keys( $skills ) ) . '.' );
	}

	/**
	 * Returns the address of a file.
	 *
	 * @param string $name The name of the skill.
	 * @param string $file Optional. The path of the file. Default is the folder of the skill.
	 * @return string The address.
	 */
	private function get_uri( $name, $file = '' ) {
		return "skill://$name" . ( '' === $file ? '' : '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $file ) ) ) );
	}

	/**
	 * Finds the file that an address is for.
	 *
	 * @param string $uri The address.
	 * @return array The name of the skill and the path of the file, or null for both.
	 */
	private function parse_uri( $uri ) {
		if ( 0 === strpos( $uri, 'skill://' ) ) {
			foreach ( wp_get_skills() as $name => $skill ) {
				foreach ( array_keys( $skill['files'] ) as $file ) {
					if ( $this->get_uri( $name, $file ) === $uri ) {
						return array( $name, $file );
					}
				}
			}
		}
		return array( null, null );
	}

	/**
	 * Returns the type of a file.
	 *
	 * @param string $file The path of the file.
	 * @return string The type.
	 */
	private function get_mime_type( $file ) {
		$types = array(
			'md'   => 'text/markdown',
			'json' => 'application/json',
			'txt'  => 'text/plain',
			'html' => 'text/html',
			'css'  => 'text/css',
			'js'   => 'text/javascript',
		);
		$type  = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
		return $types[ $type ] ?? ( wp_check_filetype( $file )['type'] ? wp_check_filetype( $file )['type'] : 'text/plain' );
	}
}
