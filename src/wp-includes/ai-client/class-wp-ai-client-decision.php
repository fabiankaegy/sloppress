<?php
/**
 * WP AI Client: WP_AI_Client_Decision class
 *
 * @package WordPress
 * @subpackage AI
 * @since 7.3.0
 */

/**
 * What an AI model decided.
 *
 * The probability is no permission to do something. Models that decide can be sure and wrong, also when the text says
 * nothing about the question, and the same number means something else for another model. Use it only to hold back, for
 * example to ask a person, with a limit that somebody has tried with real cases of this site.
 *
 * @since 7.3.0
 *
 * @see WP_AI_Client_Decision_Builder::choose()
 */
final class WP_AI_Client_Decision implements JsonSerializable {

	/**
	 * Name of the answer. Null when the model is unsure, or when it did not work. Whoever wrote the text can cause that too.
	 *
	 * @since 7.3.0
	 */
	public readonly ?string $choice;

	/**
	 * How likely the answer is for the model, from 0 to 1. Null for a model that only picks, such as one for text.
	 *
	 * @since 7.3.0
	 */
	public readonly ?float $probability;

	/**
	 * The same for all answers, keyed by their name. Empty for a model that only picks.
	 *
	 * @since 7.3.0
	 * @var array<string, float>
	 */
	public readonly array $probabilities;

	/**
	 * Why it did not work. Null when the model has answered, also when it is unsure.
	 *
	 * @since 7.3.0
	 */
	public readonly ?WP_Error $error;

	/**
	 * ID of the provider.
	 *
	 * @since 7.3.0
	 */
	public readonly string $provider;

	/**
	 * ID of the model that has answered.
	 *
	 * @since 7.3.0
	 */
	public readonly string $model;

	/**
	 * Number of tokens.
	 *
	 * @since 7.3.0
	 */
	public readonly int $tokens;

	/**
	 * Constructor.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $data The properties. All of them are optional.
	 */
	public function __construct( array $data ) {
		$this->choice        = $data['choice'] ?? null;
		$this->probability   = $data['probability'] ?? null;
		$this->probabilities = $data['probabilities'] ?? array();
		$this->error         = $data['error'] ?? null;
		$this->provider      = $data['provider'] ?? '';
		$this->model         = $data['model'] ?? '';
		$this->tokens        = $data['tokens'] ?? 0;
	}

	/**
	 * Returns the decision for JSON, such as for the log of a run.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, mixed> The properties.
	 */
	public function jsonSerialize(): array {
		return array( 'error' => $this->error ? $this->error->get_error_message() : null ) + get_object_vars( $this );
	}
}
