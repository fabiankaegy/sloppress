<?php

/**
 * Tests for the questions that an ability asks the person.
 *
 * @group abilities-api
 *
 * @covers ::wp_ask_person
 */
class Tests_Abilities_API_WpAskPerson extends WP_UnitTestCase {

	/**
	 * Asks with an answer that is there already.
	 *
	 * @param array      $args   Arguments of the question.
	 * @param array|null $answer The answer to the question "key".
	 * @return array|WP_Error What the ability gets.
	 */
	private function ask( array $args, ?array $answer = null ) {
		add_filter( 'wp_ask_person_answer', static fn( $before, $question ) => 'key' === $question['key'] ? $answer : $before, 10, 2 );
		return wp_ask_person(
			$args + array(
				'key'     => 'key',
				'message' => 'Publish “Boats”?',
			)
		);
	}

	public function test_without_an_answer_the_error_has_the_question() {
		$error = $this->ask( array() );
		$this->assertSame( 'person_needed', $error->get_error_code() );
		$this->assertSame( 'Publish “Boats”?', $error->get_error_data()['question']['message'] );
		$this->assertSame( 'Nothing changed, because a person has to agree first: Publish “Boats”?', $error->get_error_message() );
	}

	public function test_the_message_says_what_to_do_instead() {
		$url = array( 'url' => 'https://example.org/edit' );
		$this->assertStringEndsWith( '? They can do it at https://example.org/edit instead.', $this->ask( $url )->get_error_message() );
		$this->assertStringEndsWith( '? Create a draft.', $this->ask( $url + array( 'hint' => 'Create a draft.' ) )->get_error_message() );
	}

	public function test_the_person_agrees() {
		$this->assertSame( array(), $this->ask( array(), array( 'action' => 'accept' ) ) );
	}

	/**
	 * @dataProvider data_other_answers
	 *
	 * @param array  $answer The answer.
	 * @param string $code   The code of the error.
	 */
	public function test_everything_else_is_not_a_yes( array $answer, string $code ) {
		$this->assertSame( $code, $this->ask( array(), $answer )->get_error_code() );
	}

	public static function data_other_answers(): array {
		return array(
			'no'                  => array( array( 'action' => 'decline' ), 'person_declined' ),
			'closed the question' => array( array( 'action' => 'cancel' ), 'person_declined' ),
			'nothing'             => array( array(), 'person_declined' ),
			'something else'      => array( array( 'action' => 'ok' ), 'person_declined' ),
		);
	}

	public function test_an_answer_is_only_for_its_question() {
		$this->assertSame( 'person_needed', $this->ask( array( 'key' => 'other' ), array( 'action' => 'accept' ) )->get_error_code() );
	}

	public function test_a_form_needs_what_is_required() {
		$form   = array(
			'fields'   => array( 'count' => array( 'type' => 'integer' ) ),
			'required' => array( 'count' ),
		);
		$answer = static fn( $content ) => array(
			'action'  => 'accept',
			'content' => $content,
		);
		$this->assertSame( 'person_needed', $this->ask( $form, $answer( array() ) )->get_error_code() );
		$this->assertSame( 'person_needed', $this->ask( $form, $answer( array( 'count' => 'many' ) ) )->get_error_code() );
		$this->assertSame( array( 'count' => 3 ), $this->ask( $form, $answer( array( 'count' => '3' ) ) ) );
	}
}
