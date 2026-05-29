<?php
/**
 * Integration tests for the OpenAI response streaming client.
 *
 * @package WordPress\AI\Tests\Integration\Includes\Experiments\Content_Generation
 */

namespace WordPress\AI\Tests\Integration\Includes\Experiments\Content_Generation;

use WP_UnitTestCase;
use WordPress\AI\Experiments\Content_Generation\Json_String_Stream_Parser;
use WordPress\AI\Experiments\Content_Generation\OpenAI_Response_Stream_Client;

/**
 * OpenAI response streaming client test case.
 *
 * @since 1.0.0
 */
class OpenAI_Response_Stream_ClientTest extends WP_UnitTestCase {

	/**
	 * Streams should request a structured JSON schema response.
	 *
	 * @since 1.0.0
	 */
	public function test_build_request_body_uses_structured_output_json_schema(): void {
		$client = new OpenAI_Response_Stream_Client();
		$body   = $client->build_request_body(
			'gpt-4o',
			'Write a draft.',
			'Return a draft.',
			array(
				'max_output_tokens' => 1024,
				'temperature'       => 0.5,
				'thinking_effort'   => 'medium',
			)
		);

		$this->assertSame( 'gpt-4o', $body['model'] );
		$this->assertSame( true, $body['stream'] );
		$this->assertSame( 'json_schema', $body['text']['format']['type'] );
		$this->assertSame( 'content_generation_response', $body['text']['format']['name'] );
		$this->assertSame( array( 'content' ), $body['text']['format']['schema']['required'] );
		$this->assertSame( 'content', array_key_first( $body['text']['format']['schema']['properties'] ) );
		$this->assertSame( 1024, $body['max_output_tokens'] );
		$this->assertSame( 0.5, $body['temperature'] );
	}

	/**
	 * gpt-5 family models should not receive temperature in the request body.
	 *
	 * @since 1.0.0
	 */
	public function test_build_request_body_omits_temperature_for_gpt_5_models(): void {
		$client = new OpenAI_Response_Stream_Client();
		$body   = $client->build_request_body(
			'gpt-5.4',
			'Write a draft.',
			'Return a draft.',
			array(
				'temperature' => 0.5,
			)
		);

		$this->assertArrayNotHasKey( 'temperature', $body );
	}

	/**
	 * Structured JSON text should stream into the decoded content value.
	 *
	 * @since 1.0.0
	 */
	public function test_json_stream_parser_decodes_incremental_string_content(): void {
		$parser = new Json_String_Stream_Parser( 'content' );

		$this->assertSame( '<p>Hello', $parser->push( '{"content":"<p>Hello' ) );
		$this->assertSame( ' world</p>' . "\n" . '<p>Quote: "hi"</p>', $parser->push( ' world</p>\\n<p>Quote: \\"hi\\"</p>"}' ) );
		$this->assertTrue( $parser->is_complete() );
		$this->assertSame( '<p>Hello world</p>' . "\n" . '<p>Quote: "hi"</p>', $parser->finish() );
	}

	/**
	 * Partial streamed content should be salvaged when the JSON wrapper truncates.
	 *
	 * @since 1.0.0
	 */
	public function test_json_stream_parser_salvages_partial_content_on_truncated_json(): void {
		$parser = new Json_String_Stream_Parser( 'content' );

		$this->assertSame( '<p>Hello', $parser->push( '{"content":"<p>Hello' ) );
		$this->assertSame( '<p>Hello', $parser->finish() );
	}
}
