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
 * An app outside of WordPress asks its question itself, and sends the answer. WordPress has to trust it, because nothing
 * shows if somebody was really asked. For what gives access or can not come back, that is not enough: use the argument
 * `needs_person` of wp_register_ability() with `'always'`. Then the person agrees in WordPress.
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
 *     @type string $button  Optional. The word on the button that agrees, which is a verb such as `Publish`. Default
 *                           `Answer` when there is something to fill in, because the person only says something then, and
 *                           `Allow` otherwise.
 *     @type string $sentence Optional. The question without who asks, for a line in a list. Default empty.
 *     @type array  $parts   Optional. The same in parts, for a line in a list. See WP_Ability::get_question_parts().
 *     @type string $asker   Optional. Who asks, such as `The app “Notebook” asks:`. A screen shows it above the question of
 *                           `parts`, and `message` still says all of it, for whoever can only show a sentence.
 *                           The name of an app has to be in quotes, because the app chose it. With `parts`, the default
 *                           is `An app or the assistant asks:`.
 *     @type string $note    Optional. What a yes means, as a sentence of its own.
 *     @type bool   $can_group Optional. Whether an agent can ask this together with others, as one question with a line for
 *                           each. Never for what can not be undone. Default false.
 *     @type string $url     Optional. Where the person can do the same in the admin, when nobody can be asked.
 *     @type string $own_words     Optional. What the model wrote, without the words around it. Only for its own text.
 *     @type bool   $is_from_model Optional. Whether a model wrote the question. Whoever shows it has to say that WordPress
 *                           does not ask this.
 *     @type string $hint    Optional. What the agent can do instead, when nobody can be asked.
 * }
 * @return array|WP_Error What the person filled in, or an error: `person_needed`, with all of $args as `question` in its
 *                        data, or `person_declined`. The message of the first one has the question, which can have tags
 *                        from a title in it, and is not escaped.
 */
function wp_ask_person( $args ) {
	$args = wp_parse_args(
		$args,
		array(
			'key'       => '',
			'message'   => '',
			'fields'    => array(),
			'required'  => array(),
			'button'    => '',
			'sentence'  => '',
			'can_group' => false,
			'parts'     => null,
			'note'      => '',
			'asker'     => '',
			'url'       => '',
			'hint'      => '',
		)
	);
	// Titles and texts of a model are in it.
	$args['message']  = _wp_clean_question( (string) $args['message'] );
	$args['sentence'] = _wp_clean_question( (string) $args['sentence'] );
	$args['asker']    = _wp_clean_question( (string) $args['asker'] );
	$args['parts']    = _wp_clean_question_parts( $args['parts'], '' === $args['sentence'] ? $args['message'] : $args['sentence'] );
	if ( $args['parts'] && '' === $args['asker'] ) {
		$args['asker'] = __( 'An app or the assistant asks:' );
	}
	if ( '' === $args['button'] ) {
		$args['button'] = $args['fields'] ? __( 'Answer' ) : __( 'Allow' );
	}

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
	 *     @type string $reason  Why the person said no, or what they want instead.
	 * }
	 * @param array      $args   The question. See wp_ask_person().
	 */
	$answer = apply_filters( 'wp_ask_person_answer', null, $args );

	if ( is_array( $answer ) && 'cancel' === ( $answer['action'] ?? '' ) ) {
		return new WP_Error( 'person_declined', __( 'Nobody answered the question, so nothing changed. Do not try again on your own. Say what is still to do.' ), array( 'status' => 403 ) );
	}
	if ( is_array( $answer ) && 'accept' !== ( $answer['action'] ?? '' ) && '' !== trim( (string) ( $answer['reason'] ?? '' ) ) ) {
		/* translators: %s: What the person wrote. */
		return new WP_Error( 'person_declined', sprintf( __( 'The person said no. Nothing changed. Do what they say instead: %s' ), trim( $answer['reason'] ) ), array( 'status' => 403 ) );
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
	$text = sprintf( __( 'Nothing changed, because a person has to agree first: %s' ), trim( $args['message'] . ' ' . $args['note'] ) );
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

/**
 * Registers the ability with which a model can ask the person something.
 *
 * It is not public: an app from outside has a person of its own to ask.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_register_person_ask_ability(): void {
	wp_register_ability(
		'core/person-ask',
		array(
			'label'               => __( 'Ask the Person' ),
			'description'         => __( 'Asks the person who gave you the task one question, and returns the answer. It can take days. Only ask for what you can not find out on the site, and what makes a difference for the result.' ),
			'category'            => 'site',
			'input_schema'        => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'required'             => array( 'question' ),
				'properties'           => array(
					'question' => array(
						'type'        => 'string',
						'minLength'   => 1,
						'maxLength'   => 500,
						'description' => __( 'One short sentence, in the language of the person.' ),
					),
					'choices'  => array(
						'type'        => 'array',
						'maxItems'    => 6,
						'items'       => array( 'type' => 'string' ),
						'description' => __( 'Likely answers. The person can always write another one.' ),
					),
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array( 'answer' => array( 'type' => 'string' ) ),
			),
			'execute_callback'    => static function ( $input ) {
				$field = array(
					'type'      => 'string',
					'minLength' => 1,
				);
				if ( ! empty( $input['choices'] ) ) {
					$field['examples'] = array_values( $input['choices'] );
				}
				return wp_ask_person(
					array(
						'key'           => 'ask-' . md5( $input['question'] ),
						// Any text can make the model ask for a password, so the question has to say who asks.
						/* translators: %s: A question. */
						'message'       => sprintf( __( 'The assistant wants to know: %s' ), '“' . str_replace( array( '“', '”' ), '"', $input['question'] ) . '”' ),
						'is_from_model' => true,
						// For a place that belongs to the assistant, where it is clear who asks.
						'own_words'     => _wp_clean_question( $input['question'] ),
						'fields'        => array( 'answer' => $field ),
						'required'      => array( 'answer' ),
					)
				);
			},
			'permission_callback' => 'is_user_logged_in',
			'meta'                => array(
				'annotations' => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
				'public'      => false,
			),
		)
	);
}
