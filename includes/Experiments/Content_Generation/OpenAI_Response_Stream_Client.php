<?php
/**
 * OpenAI Responses API streaming client for content generation.
 *
 * @package WordPress\AI
 */

declare( strict_types=1 );

namespace WordPress\AI\Experiments\Content_Generation;

use WP_Error;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Streams OpenAI Responses API output as normalized JSON events.
 *
 * @since 1.0.0
 */
class OpenAI_Response_Stream_Client {

	/**
	 * OpenAI Responses API endpoint.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	private const RESPONSES_ENDPOINT = 'https://api.openai.com/v1/responses';

	/**
	 * The JSON schema response format name.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	private const RESPONSE_FORMAT_NAME = 'content_generation_response';

	/**
	 * The JSON key streamed back from the model.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	private const RESPONSE_FORMAT_CONTENT_KEY = 'content';

	/**
	 * Streams a response from OpenAI.
	 *
	 * @since 1.0.0
	 *
	 * @param string               $api_key       OpenAI API key.
	 * @param string               $model         OpenAI model ID.
	 * @param string               $prompt        User prompt.
	 * @param string               $instructions  System instructions.
	 * @param array<string, mixed> $data          Normalized generation data.
	 * @param callable             $event_handler Receives normalized event arrays.
	 * @return string|\WP_Error The accumulated content, or an error.
	 */
	public function stream( string $api_key, string $model, string $prompt, string $instructions, array $data, callable $event_handler ) {
		if ( '' === trim( $api_key ) ) {
			return new WP_Error(
				'openai_not_configured',
				esc_html__( 'OpenAI is not configured.', 'ai' )
			);
		}

		if ( '' === trim( $model ) ) {
			return new WP_Error(
				'openai_model_required',
				esc_html__( 'An OpenAI model must be selected for streaming content generation.', 'ai' )
			);
		}

		if ( ! function_exists( 'curl_init' ) ) {
			return new WP_Error(
				'curl_required',
				esc_html__( 'The PHP cURL extension is required for OpenAI streaming.', 'ai' )
			);
		}

		$body = wp_json_encode( $this->build_request_body( $model, $prompt, $instructions, $data ) );
		if ( ! is_string( $body ) ) {
			return new WP_Error(
				'openai_request_encoding_failed',
				esc_html__( 'The OpenAI streaming request could not be encoded.', 'ai' )
			);
		}

		$buffer         = '';
		$response_body  = '';
		$api_error      = null;
		$event_sender   = $event_handler;
		$content_parser = new Json_String_Stream_Parser( self::RESPONSE_FORMAT_CONTENT_KEY );

		$handle = curl_init( self::RESPONSES_ENDPOINT );
		if ( false === $handle ) {
			return new WP_Error(
				'openai_stream_init_failed',
				esc_html__( 'The OpenAI streaming request could not be initialized.', 'ai' )
			);
		}

		curl_setopt_array(
			$handle,
			array(
				CURLOPT_POST           => true,
				CURLOPT_HTTPHEADER     => array(
					'Authorization: Bearer ' . $api_key,
					'Content-Type: application/json',
					'Accept: text/event-stream',
				),
				CURLOPT_POSTFIELDS     => $body,
				CURLOPT_RETURNTRANSFER => false,
				CURLOPT_HEADER         => false,
				CURLOPT_CONNECTTIMEOUT => 30,
				CURLOPT_TIMEOUT        => 0,
				CURLOPT_WRITEFUNCTION  => static function ( $curl_handle, string $chunk ) use ( &$buffer, &$response_body, &$api_error, $event_sender, $content_parser ): int {
					$response_body .= $chunk;
					$buffer .= $chunk;

					while ( false !== strpos( $buffer, "\n\n" ) ) {
						$parts  = explode( "\n\n", $buffer, 2 );
						$event  = $parts[0];
						$buffer = $parts[1];

						$result = self::handle_sse_event( $event, $event_sender, $content_parser );
						if ( is_wp_error( $result ) ) {
							$api_error = $result;
							continue;
						}
					}

					return strlen( $chunk );
				},
			)
		);

		$ok          = curl_exec( $handle );
		$curl_error  = curl_error( $handle );
		$status_code = (int) curl_getinfo( $handle, CURLINFO_RESPONSE_CODE );
		curl_close( $handle );

		if ( is_wp_error( $api_error ) ) {
			return $api_error;
		}

		if ( false === $ok ) {
			return new WP_Error(
				'openai_stream_network_error',
				sprintf(
					/* translators: %s: cURL error message. */
					esc_html__( 'OpenAI streaming request failed: %s', 'ai' ),
					$curl_error
				)
			);
		}

		if ( $status_code < 200 || $status_code >= 300 ) {
			$error_message = $this->extract_http_error_message( $response_body );

			return new WP_Error(
				'openai_stream_http_error',
				'' !== $error_message
					? $error_message
					: sprintf(
						/* translators: %d: HTTP status code. */
						esc_html__( 'OpenAI streaming request failed with HTTP status %d.', 'ai' ),
						$status_code
					)
			);
		}

		$content = $content_parser->finish();
		if ( is_wp_error( $content ) ) {
			return $content;
		}

		return $content;
	}

	/**
	 * Builds the OpenAI Responses API request body.
	 *
	 * @since 1.0.0
	 *
	 * @param string               $model        OpenAI model ID.
	 * @param string               $prompt       User prompt.
	 * @param string               $instructions System instructions.
	 * @param array<string, mixed> $data         Normalized generation data.
	 * @return array<string, mixed> Request body.
	 */
	public function build_request_body( string $model, string $prompt, string $instructions, array $data ): array {
		$body = array(
			'model'          => $model,
			'instructions'   => $instructions,
			'input'          => array(
				array(
					'role'    => 'user',
					'content' => $prompt,
				),
			),
			'stream'         => true,
			'stream_options' => array(
				'include_obfuscation' => false,
			),
			'store'          => false,
		);

		if ( isset( $data['max_output_tokens'] ) && (int) $data['max_output_tokens'] > 0 ) {
			$body['max_output_tokens'] = (int) $data['max_output_tokens'];
		}

		if ( $this->supports_temperature( $model ) && isset( $data['temperature'] ) && is_numeric( $data['temperature'] ) ) {
			$body['temperature'] = min( 2.0, max( 0.0, (float) $data['temperature'] ) );
		}

		if ( isset( $data['thinking_effort'] ) && in_array( $data['thinking_effort'], array( 'low', 'medium', 'high' ), true ) ) {
			$body['reasoning'] = array(
				'effort' => $data['thinking_effort'],
			);
		}

		$body['text'] = array(
			'format' => $this->build_response_format(),
		);

		return $body;
	}

	/**
	 * Builds the structured response format for the streamed JSON payload.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, mixed> Response format definition.
	 */
	private function build_response_format(): array {
		return array(
			'type'   => 'json_schema',
			'name'   => self::RESPONSE_FORMAT_NAME,
			'strict' => true,
			'schema' => array(
				'type'                 => 'object',
				'properties'           => array(
					self::RESPONSE_FORMAT_CONTENT_KEY => array(
						'type'        => 'string',
						'description' => esc_html__( 'Generated HTML content for the draft.', 'ai' ),
					),
				),
				'required'             => array( self::RESPONSE_FORMAT_CONTENT_KEY ),
				'additionalProperties' => false,
			),
		);
	}

	/**
	 * Determines whether the model accepts the temperature parameter.
	 *
	 * @since 1.0.0
	 *
	 * @param string $model OpenAI model ID.
	 * @return bool Whether temperature should be included.
	 */
	private function supports_temperature( string $model ): bool {
		return 0 !== strpos( strtolower( $model ), 'gpt-5' );
	}

	/**
	 * Handles one OpenAI SSE event block.
	 *
	 * @since 1.0.0
	 *
	 * @param string   $event_block  Raw SSE event block.
	 * @param callable                     $event_sender  Receives normalized event arrays.
	 * @param \WordPress\AI\Experiments\Content_Generation\Json_String_Stream_Parser $content_parser Incrementally decodes the JSON stream.
	 * @return string|\WP_Error Text delta, empty string, or an error.
	 */
	private static function handle_sse_event( string $event_block, callable $event_sender, Json_String_Stream_Parser $content_parser ) {
		$payload = self::parse_sse_payload( $event_block );
		if ( null === $payload ) {
			return '';
		}

		$event = json_decode( $payload, true );
		if ( ! is_array( $event ) ) {
			return '';
		}

		$type = isset( $event['type'] ) ? (string) $event['type'] : '';
		if ( 'response.output_text.delta' === $type ) {
			$delta = isset( $event['delta'] ) ? (string) $event['delta'] : '';
			if ( '' !== $delta ) {
				$content_delta = $content_parser->push( $delta );
				$event_sender(
					array(
						'type'  => 'delta',
						'delta' => $content_delta,
					)
				);

				return $content_delta;
			}
		}

		if ( 'response.created' === $type ) {
			$event_sender( array( 'type' => 'created' ) );
		} elseif ( 'response.completed' === $type ) {
			$event_sender( array( 'type' => 'completed_upstream' ) );
		} elseif ( 'response.failed' === $type || 'error' === $type ) {
			$message = self::get_openai_error_message( $event );
			$event_sender(
				array(
					'type'    => 'error',
					'message' => $message,
				)
			);

			return new WP_Error( 'openai_stream_error', $message );
		}

		return '';
	}

	/**
	 * Extracts JSON data from an SSE event block.
	 *
	 * @since 1.0.0
	 *
	 * @param string $event_block Raw SSE event block.
	 * @return string|null JSON payload, or null.
	 */
	private static function parse_sse_payload( string $event_block ): ?string {
		$lines = preg_split( "/\r\n|\n|\r/", $event_block );
		if ( ! is_array( $lines ) ) {
			return null;
		}

		$data_lines = array();
		foreach ( $lines as $line ) {
			if ( 0 !== strpos( $line, 'data:' ) ) {
				continue;
			}

			$data_lines[] = ltrim( substr( $line, 5 ) );
		}

		$payload = trim( implode( "\n", $data_lines ) );
		if ( '' === $payload || '[DONE]' === $payload ) {
			return null;
		}

		return $payload;
	}

	/**
	 * Extracts a readable error message from an OpenAI stream event.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $event OpenAI event.
	 * @return string Error message.
	 */
	private static function get_openai_error_message( array $event ): string {
		if ( isset( $event['error'] ) && is_array( $event['error'] ) && isset( $event['error']['message'] ) ) {
			return sanitize_text_field( (string) $event['error']['message'] );
		}

		if ( isset( $event['message'] ) ) {
			return sanitize_text_field( (string) $event['message'] );
		}

		return esc_html__( 'OpenAI streaming failed.', 'ai' );
	}

	/**
	 * Extracts a readable message from a non-2xx OpenAI HTTP response body.
	 *
	 * @since 1.0.0
	 *
	 * @param string $response_body Raw response body.
	 * @return string Readable error message, or an empty string.
	 */
	private function extract_http_error_message( string $response_body ): string {
		$response_body = trim( $response_body );
		if ( '' === $response_body ) {
			return '';
		}

		$decoded = json_decode( $response_body, true );
		if ( is_array( $decoded ) ) {
			if ( isset( $decoded['error'] ) && is_array( $decoded['error'] ) && isset( $decoded['error']['message'] ) ) {
				return sanitize_text_field( (string) $decoded['error']['message'] );
			}

			if ( isset( $decoded['message'] ) ) {
				return sanitize_text_field( (string) $decoded['message'] );
			}
		}

		if ( str_contains( $response_body, 'error' ) ) {
			return sanitize_text_field( $response_body );
		}

		return '';
	}

}

/**
 * Incrementally decodes a streamed JSON string field.
 *
 * The OpenAI structured output stream returns JSON text in deltas. This parser
 * extracts and decodes a single string field so the UI can continue to preview
 * the generated HTML while the underlying response remains valid JSON.
 *
 * @since 1.0.0
 */
class Json_String_Stream_Parser {

	/**
	 * The JSON key to extract.
	 *
	 * @var string
	 */
	private string $target_key;

	/**
	 * The accumulated raw JSON text.
	 *
	 * @var string
	 */
	private string $raw = '';

	/**
	 * The current raw position that has already been processed.
	 *
	 * @var int
	 */
	private int $processed_offset = 0;

	/**
	 * The decoded content collected so far.
	 *
	 * @var string
	 */
	private string $content = '';

	/**
	 * The parser state.
	 *
	 * @var string
	 */
	private string $state = 'search_key';

	/**
	 * The current key-match progress.
	 *
	 * @var int
	 */
	private int $key_match_index = 0;

	/**
	 * Whether the next character inside the JSON string is escaped.
	 *
	 * @var bool
	 */
	private bool $escape_pending = false;

	/**
	 * Whether a unicode escape is being read.
	 *
	 * @var bool
	 */
	private bool $unicode_pending = false;

	/**
	 * The accumulated unicode escape digits.
	 *
	 * @var string
	 */
	private string $unicode_buffer = '';

	/**
	 * The remaining unicode escape digits to read.
	 *
	 * @var int
	 */
	private int $unicode_remaining = 0;

	/**
	 * Whether the JSON payload has completed.
	 *
	 * @var bool
	 */
	private bool $complete = false;

	/**
	 * Constructor.
	 *
	 * @param string $target_key The JSON key to extract.
	 */
	public function __construct( string $target_key ) {
		$this->target_key = $target_key;
	}

	/**
	 * Pushes a raw JSON text chunk through the parser.
	 *
	 * @param string $chunk Raw JSON text.
	 * @return string Decoded content delta.
	 */
	public function push( string $chunk ): string {
		if ( '' === $chunk ) {
			return '';
		}

		$this->raw .= $chunk;
		return $this->process_new_raw_text();
	}

	/**
	 * Finishes parsing and returns the decoded content or an error.
	 *
	 * @return string|\WP_Error Decoded content or an error if the payload was invalid.
	 */
	public function finish() {
		if ( $this->complete ) {
			return $this->content;
		}

		$decoded = json_decode( $this->raw, true );
		if ( is_array( $decoded ) && isset( $decoded[ $this->target_key ] ) && is_string( $decoded[ $this->target_key ] ) ) {
			$this->content = (string) $decoded[ $this->target_key ];
			$this->complete = true;
			return $this->content;
		}

		if ( '' === trim( $this->raw ) ) {
			return new WP_Error(
				'openai_stream_empty',
				esc_html__( 'The streamed response was empty.', 'ai' )
			);
		}

		if ( '' !== trim( $this->content ) ) {
			return $this->content;
		}

		return new WP_Error(
			'openai_stream_invalid_json',
			esc_html__( 'The streamed response was not valid JSON.', 'ai' )
		);
	}

	/**
	 * Returns whether the payload has completed.
	 *
	 * @return bool True when the parser has seen the closing quote for the field value.
	 */
	public function is_complete(): bool {
		return $this->complete;
	}

	/**
	 * Processes newly appended raw text and returns any newly decoded content.
	 *
	 * @return string Decoded content delta.
	 */
	private function process_new_raw_text(): string {
		$delta = '';
		$length = strlen( $this->raw );

		for ( $index = $this->processed_offset; $index < $length; ++$index ) {
			$character = $this->raw[ $index ];

			if ( 'search_key' === $this->state ) {
				$pattern = '"' . $this->target_key . '"';

				if ( $character === $pattern[ $this->key_match_index ] ) {
					++$this->key_match_index;

					if ( strlen( $pattern ) === $this->key_match_index ) {
						$this->state            = 'awaiting_colon';
						$this->key_match_index  = 0;
					}
					continue;
				}

				$this->key_match_index = ( $character === $pattern[0] ) ? 1 : 0;
				continue;
			}

			if ( 'awaiting_colon' === $this->state ) {
				if ( ':' === $character ) {
					$this->state = 'awaiting_value';
				}

				continue;
			}

			if ( 'awaiting_value' === $this->state ) {
				if ( '"' === $character ) {
					$this->state = 'in_value';
				}

				continue;
			}

			if ( 'in_value' !== $this->state ) {
				continue;
			}

			if ( $this->unicode_pending ) {
				if ( ctype_xdigit( $character ) ) {
					$this->unicode_buffer .= $character;
					--$this->unicode_remaining;

					if ( 0 === $this->unicode_remaining ) {
						$decoded = json_decode( '"\\u' . $this->unicode_buffer . '"' );
						if ( is_string( $decoded ) ) {
							$delta .= $decoded;
							$this->content .= $decoded;
						}

						$this->unicode_pending = false;
						$this->escape_pending  = false;
						$this->unicode_buffer  = '';
					}

					continue;
				}

				$this->unicode_pending = false;
				$this->escape_pending  = false;
				$delta .= '\\u' . $this->unicode_buffer . $character;
				$this->content .= '\\u' . $this->unicode_buffer . $character;
				$this->unicode_buffer = '';
				continue;
			}

			if ( $this->escape_pending ) {
				$this->escape_pending = false;

				if ( 'u' === $character ) {
					$this->unicode_pending  = true;
					$this->unicode_buffer   = '';
					$this->unicode_remaining = 4;
					continue;
				}

				$decoded = $this->decode_escape_character( $character );
				$delta   .= $decoded;
				$this->content .= $decoded;
				continue;
			}

			if ( '\\' === $character ) {
				$this->escape_pending = true;
				continue;
			}

			if ( '"' === $character ) {
				$this->complete = true;
				$this->state    = 'done';
				break;
			}

			$delta .= $character;
			$this->content .= $character;
		}

		$this->processed_offset = $length;

		return $delta;
	}

	/**
	 * Decodes a standard JSON escape character.
	 *
	 * @param string $character The escaped character.
	 * @return string The decoded character.
	 */
	private function decode_escape_character( string $character ): string {
		switch ( $character ) {
			case '"':
				return '"';
			case '\\':
				return '\\';
			case '/':
				return '/';
			case 'b':
				return "\x08";
			case 'f':
				return "\x0c";
			case 'n':
				return "\n";
			case 'r':
				return "\r";
			case 't':
				return "\t";
			default:
				return $character;
		}
	}
}
