<?php
/**
 * Asks the person before an ability goes on.
 *
 * @package WordPress
 * @subpackage Abilities API
 * @since 7.3.0
 */

/**
 * Asks the person who works with an ability, before it goes on.
 *
 * An ability calls this for what only a person can decide, such as publishing. It returns the answer, or an error that
 * the ability returns as it is. Whoever runs the ability then asks, and runs it again with the same input:
 *
 *     $answer = wp_ask_person(
 *         array(
 *             'key'     => "publish-$post->ID-$post->post_modified_gmt",
 *             'message' => 'Publish “Summer menu”?',
 *         )
 *     );
 *     if ( is_wp_error( $answer ) ) {
 *         return $answer;
 *     }
 *
 * Nothing may change before the question, because the ability starts again from its beginning.
 *
 * @since 7.3.0
 *
 * @param array $args {
 *     The question.
 *
 *     @type string $key     A name for the question. An answer only counts for the same name, so it has to contain
 *                           everything that the answer is about, such as the version of a post.
 *     @type string $message The question, as one sentence.
 *     @type array  $fields  Optional. What to fill in, as the `properties` of a JSON Schema. Only texts, numbers,
 *                           booleans, and lists of choices. Without it, the person only agrees or not.
 *     @type array  $required Optional. The names of the fields that are required.
 *     @type string $url     Optional. Where the person can do the same in the admin, when nobody can be asked.
 *     @type string $hint    Optional. What the agent can do instead, when nobody can be asked.
 * }
 * @return array|WP_Error What the person filled in, or an error: `person_needed`, with all of $args as `question` in its
 *                        data, or `person_declined`.
 */
function wp_ask_person( $args ) {
	$args = wp_parse_args(
		$args,
		array(
			'key'      => '',
			'message'  => '',
			'fields'   => array(),
			'required' => array(),
			'url'      => '',
			'hint'     => '',
		)
	);

	/**
	 * Filters the answer of a person to a question of an ability.
	 *
	 * @since 7.3.0
	 *
	 * @param array|null $answer {
	 *     The answer, or null when there is none yet.
	 *
	 *     @type string $action  'accept', 'decline' or 'cancel'.
	 *     @type array  $content What the person filled in.
	 * }
	 * @param array      $args   The question. See wp_ask_person().
	 */
	$answer = apply_filters( 'wp_ask_person_answer', null, $args );

	if ( is_array( $answer ) && 'cancel' === ( $answer['action'] ?? '' ) ) {
		return new WP_Error( 'person_declined', __( 'Nobody answered the question, so nothing changed. Do not try again on your own. Say what is still to do.' ), array( 'status' => 403 ) );
	}
	if ( is_array( $answer ) && 'accept' !== ( $answer['action'] ?? '' ) ) {
		return new WP_Error( 'person_declined', __( 'The person said no. Nothing changed. Do not ask again, and ask them what they want instead.' ), array( 'status' => 403 ) );
	}
	if ( is_array( $answer ) ) {
		$content = (array) ( $answer['content'] ?? array() );
		$schema  = array(
			'type'       => 'object',
			'properties' => $args['fields'],
			'required'   => $args['required'],
		);
		if ( true === rest_validate_value_from_schema( $content, $schema, 'answer' ) ) {
			return rest_sanitize_value_from_schema( $content, $schema, 'answer' );
		}
	}

	// For whoever can not ask. Something that can uses the question in the data.
	/* translators: %s: A question, such as "Publish “Summer menu”?". */
	$text = sprintf( __( 'Nothing changed, because a person has to agree first: %s' ), $args['message'] );
	if ( '' !== $args['hint'] ) {
		$text .= ' ' . $args['hint'];
	} elseif ( '' !== $args['url'] ) {
		/* translators: %s: URL. */
		$text .= ' ' . sprintf( __( 'They can do it at %s instead.' ), $args['url'] );
	}
	return new WP_Error(
		'person_needed',
		$text,
		array(
			'status'   => 409,
			'question' => $args,
		)
	);
}
