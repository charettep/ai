<?php
/**
 * Post and page body content generation WordPress Ability implementation.
 *
 * @package WordPress\AI
 */

declare( strict_types=1 );

namespace WordPress\AI\Abilities\Content_Generation;

use WP_Error;
use WordPress\AI\Abstracts\Abstract_Ability;
use WordPress\AI\Experiments\Content_Generation\Content_Generation as Content_Generation_Experiment;
use WordPress\AiClient\Providers\Http\DTO\RequestOptions;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Post and page body content generation WordPress Ability.
 *
 * @since 1.0.0
 */
class Content_Generation extends Abstract_Ability {

	/**
	 * The default tone of the generated content.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	protected const TONE_DEFAULT = 'professional';

	/**
	 * The default target length, in words.
	 *
	 * @since 1.0.0
	 *
	 * @var int
	 */
	protected const TARGET_LENGTH_DEFAULT = 900;

	/**
	 * The default post type to generate content for.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	protected const POST_TYPE_DEFAULT = 'post';

	/**
	 * The default output language.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	protected const LANGUAGE_DEFAULT = 'English';

	/**
	 * The default model temperature.
	 *
	 * @since 1.0.0
	 *
	 * @var float
	 */
	protected const TEMPERATURE_DEFAULT = 0.7;

	/**
	 * The default thinking effort.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	protected const THINKING_EFFORT_DEFAULT = 'medium';

	/**
	 * The default HTTP request timeout for long-form content generation.
	 *
	 * @since 1.0.0
	 *
	 * @var int
	 */
	protected const REQUEST_TIMEOUT_DEFAULT = 300;

	/**
	 * The maximum number of continuation generations allowed.
	 *
	 * @since 1.0.0
	 *
	 * @var int
	 */
	protected const MAX_CONTINUATIONS = 2;

	/**
	 * The minimum word gap that justifies a continuation generation.
	 *
	 * @since 1.0.0
	 *
	 * @var int
	 */
	protected const CONTINUATION_THRESHOLD = 100;

	/**
	 * {@inheritDoc}
	 *
	 * @since 1.0.0
	 */
	protected function guideline_categories(): array {
		return array( 'site', 'copy' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since 1.0.0
	 */
	protected function input_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'title'               => array(
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_text_field',
					'description'       => esc_html__( 'The title of the post or page to generate content for.', 'ai' ),
				),
				'prompt'              => array(
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_textarea_field',
					'description'       => esc_html__( 'A brief describing the content that should be generated.', 'ai' ),
				),
				'keywords'            => array(
					'type'        => 'array',
					'items'       => array(
						'type' => 'string',
					),
					'description' => esc_html__( 'Focus keywords to weave into the generated content.', 'ai' ),
				),
				'tone'                => array(
					'type'        => 'string',
					'enum'        => array( 'professional', 'casual', 'friendly', 'authoritative', 'technical' ),
					'default'     => self::TONE_DEFAULT,
					'description' => esc_html__( 'The tone of voice to use for the generated content.', 'ai' ),
				),
				'target_length'       => array(
					'type'        => 'integer',
					'default'     => self::TARGET_LENGTH_DEFAULT,
					'description' => esc_html__( 'The approximate target length of the generated content, in words.', 'ai' ),
				),
				'language'            => array(
					'type'              => 'string',
					'default'           => self::LANGUAGE_DEFAULT,
					'sanitize_callback' => 'sanitize_text_field',
					'description'       => esc_html__( 'The language to use for generated output.', 'ai' ),
				),
				'system_instruction'  => array(
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_textarea_field',
					'description'       => esc_html__( 'Optional system instructions to use instead of the default content generation instructions.', 'ai' ),
				),
				'max_output_tokens'   => array(
					'type'        => 'integer',
					'default'     => 0,
					'description' => esc_html__( 'Optional maximum output token budget for compatible providers.', 'ai' ),
				),
				'max_thinking_tokens' => array(
					'type'        => 'integer',
					'default'     => 0,
					'description' => esc_html__( 'Optional target thinking token budget for compatible reasoning models.', 'ai' ),
				),
				'temperature'         => array(
					'type'        => 'number',
					'default'     => self::TEMPERATURE_DEFAULT,
					'description' => esc_html__( 'Temperature to use for generation, from 0.0 to 2.0.', 'ai' ),
				),
				'thinking_effort'     => array(
					'type'        => 'string',
					'enum'        => array( 'none', 'low', 'medium', 'high' ),
					'default'     => self::THINKING_EFFORT_DEFAULT,
					'description' => esc_html__( 'Desired thinking effort for compatible reasoning models.', 'ai' ),
				),
				'sources'             => array(
					'type'        => 'array',
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'type'  => array(
								'type' => 'string',
								'enum' => array( 'url', 'text' ),
							),
							'value' => array(
								'type' => 'string',
							),
							'label' => array(
								'type' => 'string',
							),
						),
					),
					'description' => esc_html__( 'Optional source URLs or text excerpts to consider during generation.', 'ai' ),
				),
				'post_type'           => array(
					'type'        => 'string',
					'enum'        => array( 'post', 'page' ),
					'default'     => self::POST_TYPE_DEFAULT,
					'description' => esc_html__( 'The post type to generate content for.', 'ai' ),
				),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since 1.0.0
	 */
	protected function output_schema(): array {
		return array(
			'type'        => 'string',
			'description' => esc_html__( 'The generated post/page body content as HTML.', 'ai' ),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since 1.0.0
	 */
	protected function execute_callback( $input ) {
		$prepared = $this->prepare_generation_request( $input );

		if ( is_wp_error( $prepared ) ) {
			return $prepared;
		}

		$data = $prepared['data'];
		$this->set_runtime_time_limit( $data );

		// Generate the initial draft.
		$prompt_builder = $this->get_prompt_builder( $prepared['prompt'], $data );

		if ( is_wp_error( $prompt_builder ) ) {
			return $prompt_builder;
		}

		$result = $prompt_builder->generate_text();

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$content = is_string( $result ) ? trim( $result ) : '';

		if ( '' === $content ) {
			return new WP_Error(
				'no_results',
				esc_html__( 'No content was generated.', 'ai' )
			);
		}

		// Extend the draft toward the target length if needed.
		$content = $this->maybe_continue( $content, $data );

		// Sanitize the assembled HTML before returning it.
		$content = wp_kses_post( $content );

		if ( '' === trim( $content ) ) {
			return new WP_Error(
				'no_results',
				esc_html__( 'No content was generated.', 'ai' )
			);
		}

		return $content;
	}

	/**
	 * Prepares normalized content generation data and prompt text.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $input Raw content generation input.
	 * @return array{data: array<string, mixed>, prompt: string, system_instruction: string}|\WP_Error Prepared request data, or an error.
	 */
	public function prepare_generation_request( $input ) {
		// Default arguments.
		$args = wp_parse_args(
			$input,
			array(
				'title'               => '',
				'prompt'              => '',
				'keywords'            => array(),
				'tone'                => self::TONE_DEFAULT,
				'target_length'       => self::TARGET_LENGTH_DEFAULT,
				'language'            => self::LANGUAGE_DEFAULT,
				'system_instruction'  => '',
				'max_output_tokens'   => 0,
				'max_thinking_tokens' => 0,
				'temperature'         => self::TEMPERATURE_DEFAULT,
				'thinking_effort'     => self::THINKING_EFFORT_DEFAULT,
				'sources'             => array(),
				'post_type'           => self::POST_TYPE_DEFAULT,
			)
		);

		$title               = is_string( $args['title'] ) ? trim( $args['title'] ) : '';
		$prompt              = is_string( $args['prompt'] ) ? trim( $args['prompt'] ) : '';
		$tone                = $this->sanitize_tone( (string) $args['tone'] );
		$target_length       = max( 0, (int) $args['target_length'] );
		$language            = $this->sanitize_language( (string) $args['language'] );
		$system_instruction  = $this->sanitize_multiline_text( (string) $args['system_instruction'] );
		$max_output_tokens   = max( 0, (int) $args['max_output_tokens'] );
		$max_thinking_tokens = max( 0, (int) $args['max_thinking_tokens'] );
		$temperature         = $this->sanitize_temperature( $args['temperature'] );
		$thinking_effort     = $this->sanitize_thinking_effort( (string) $args['thinking_effort'] );
		$post_type           = 'page' === $args['post_type'] ? 'page' : 'post';
		$keywords            = $this->sanitize_keywords( $args['keywords'] );
		$sources             = $this->sanitize_sources( $args['sources'] );

		// At least a title or a brief is required to generate content.
		if ( '' === $title && '' === $prompt ) {
			return new WP_Error(
				'input_required',
				esc_html__( 'A title or a brief is required to generate content.', 'ai' )
			);
		}

		$data = array(
			'title'               => $title,
			'prompt'              => $prompt,
			'keywords'            => $keywords,
			'tone'                => $tone,
			'target_length'       => $target_length,
			'language'            => $language,
			'system_instruction'  => $system_instruction,
			'max_output_tokens'   => $max_output_tokens,
			'max_thinking_tokens' => $max_thinking_tokens,
			'temperature'         => $temperature,
			'thinking_effort'     => $thinking_effort,
			'sources'             => $sources,
			'post_type'           => $post_type,
		);

		return array(
			'data'               => $data,
			'prompt'             => $this->build_prompt( $data ),
			'system_instruction' => $this->get_effective_system_instruction( $data ),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since 1.0.0
	 */
	protected function permission_callback( $args ) {
		$is_page = isset( $args['post_type'] ) && 'page' === $args['post_type'];

		$has_permission = $is_page ? current_user_can( 'edit_pages' ) : current_user_can( 'edit_posts' );

		if ( ! $has_permission ) {
			return new WP_Error(
				'insufficient_capabilities',
				esc_html__( 'You do not have permission to generate content.', 'ai' )
			);
		}

		return true;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since 1.0.0
	 */
	protected function meta(): array {
		return array(
			'show_in_rest' => true,
		);
	}

	/**
	 * Sanitizes the requested tone against the supported enum.
	 *
	 * @since 1.0.0
	 *
	 * @param string $tone The requested tone.
	 * @return string A supported tone, defaulting to the professional tone.
	 */
	private function sanitize_tone( string $tone ): string {
		$allowed = array( 'professional', 'casual', 'friendly', 'authoritative', 'technical' );
		$tone    = sanitize_text_field( $tone );

		return in_array( $tone, $allowed, true ) ? $tone : self::TONE_DEFAULT;
	}

	/**
	 * Sanitizes the requested output language.
	 *
	 * @since 1.0.0
	 *
	 * @param string $language The requested language.
	 * @return string A clean language label.
	 */
	private function sanitize_language( string $language ): string {
		$language = sanitize_text_field( $language );

		return '' === $language ? self::LANGUAGE_DEFAULT : $language;
	}

	/**
	 * Sanitizes freeform multiline text.
	 *
	 * @since 1.0.0
	 *
	 * @param string $text The raw text.
	 * @return string The sanitized text.
	 */
	private function sanitize_multiline_text( string $text ): string {
		$text = sanitize_textarea_field( $text );
		$text = (string) preg_replace( "/\r\n?/", "\n", $text );

		return trim( $text );
	}

	/**
	 * Sanitizes the model temperature.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $temperature The raw temperature.
	 * @return float A temperature from 0.0 to 2.0.
	 */
	private function sanitize_temperature( $temperature ): float {
		if ( ! is_numeric( $temperature ) ) {
			return self::TEMPERATURE_DEFAULT;
		}

		return min( 2.0, max( 0.0, (float) $temperature ) );
	}

	/**
	 * Sanitizes the requested thinking effort.
	 *
	 * @since 1.0.0
	 *
	 * @param string $thinking_effort The requested thinking effort.
	 * @return string A supported thinking effort.
	 */
	private function sanitize_thinking_effort( string $thinking_effort ): string {
		$allowed         = array( 'none', 'low', 'medium', 'high' );
		$thinking_effort = sanitize_key( $thinking_effort );

		return in_array( $thinking_effort, $allowed, true ) ? $thinking_effort : self::THINKING_EFFORT_DEFAULT;
	}

	/**
	 * Sanitizes the keywords input into a clean list of strings.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $keywords The raw keywords input.
	 * @return array<int, string> The sanitized keywords.
	 */
	private function sanitize_keywords( $keywords ): array {
		if ( is_string( $keywords ) ) {
			$keywords = explode( ',', $keywords );
		}

		if ( ! is_array( $keywords ) ) {
			return array();
		}

		$clean = array();
		foreach ( $keywords as $keyword ) {
			$keyword = sanitize_text_field( (string) $keyword );
			if ( '' === $keyword ) {
				continue;
			}

			$clean[] = $keyword;
		}

		return $clean;
	}

	/**
	 * Sanitizes source URLs and source text excerpts.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $sources The raw sources input.
	 * @return array<int, array{type: string, value: string, label: string}> The sanitized sources.
	 */
	private function sanitize_sources( $sources ): array {
		if ( is_string( $sources ) ) {
			$sources = $this->parse_sources_textarea( $sources );
		}

		if ( ! is_array( $sources ) ) {
			return array();
		}

		$clean = array();
		foreach ( $sources as $source ) {
			if ( is_string( $source ) ) {
				$source = array(
					'type'  => $this->is_valid_source_url( $source ) ? 'url' : 'text',
					'value' => $source,
					'label' => '',
				);
			}

			if ( ! is_array( $source ) ) {
				continue;
			}

			$type  = isset( $source['type'] ) ? sanitize_key( (string) $source['type'] ) : 'text';
			$value = isset( $source['value'] ) ? trim( (string) $source['value'] ) : '';
			$label = isset( $source['label'] ) ? sanitize_text_field( (string) $source['label'] ) : '';

			if ( 'url' === $type ) {
				if ( ! $this->is_valid_source_url( $value ) ) {
					continue;
				}

				$value = esc_url_raw( $value );
			} else {
				$type  = 'text';
				$value = $this->sanitize_multiline_text( $value );
				if ( '' === $value ) {
					continue;
				}
			}

			$clean[] = array(
				'type'  => $type,
				'value' => $value,
				'label' => $label,
			);
		}

		return $clean;
	}

	/**
	 * Determines whether a string should be treated as a source URL.
	 *
	 * @since 1.0.0
	 *
	 * @param string $url The candidate URL.
	 * @return bool Whether the string is a valid http(s) URL.
	 */
	private function is_valid_source_url( string $url ): bool {
		$url = trim( $url );

		if ( '' === $url ) {
			return false;
		}

		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return false;
		}

		return in_array( strtolower( (string) $parts['scheme'] ), array( 'http', 'https' ), true );
	}

	/**
	 * Parses a textarea of sources into source items.
	 *
	 * @since 1.0.0
	 *
	 * @param string $sources_text Raw textarea text.
	 * @return array<int, array{type: string, value: string, label: string}> Parsed sources.
	 */
	private function parse_sources_textarea( string $sources_text ): array {
		$items = array();
		$lines = preg_split( '/\R+/', $sources_text );
		if ( ! is_array( $lines ) ) {
			return $items;
		}

		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}

			$items[] = array(
				'type'  => wp_http_validate_url( $line ) ? 'url' : 'text',
				'value' => $line,
				'label' => '',
			);
		}

		return $items;
	}

	/**
	 * Builds the user-facing prompt text for the initial generation.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $data The normalized generation data.
	 * @return string The prompt text.
	 */
	private function build_prompt( array $data ): string {
		$lines = array();

		if ( '' !== $data['title'] ) {
			/* translators: %s: The post type to generate (post or page). */
			$lines[] = sprintf( __( 'Write a %s with the title below.', 'ai' ), $data['post_type'] );
			$lines[] = 'Title: ' . $data['title'];
		} else {
			/* translators: %s: The post type to generate (post or page). */
			$lines[] = sprintf( __( 'Write a %s based on the brief below.', 'ai' ), $data['post_type'] );
		}

		if ( '' !== $data['prompt'] ) {
			$lines[] = 'Brief: ' . $data['prompt'];
		}

		if ( ! empty( $data['keywords'] ) ) {
			$lines[] = 'Focus keywords: ' . implode( ', ', $data['keywords'] ) . '.';
		}

		$lines[] = 'Tone: ' . $data['tone'] . '.';
		$lines[] = 'Language: ' . $data['language'] . '.';

		if ( $data['target_length'] > 0 ) {
			$lines[] = 'Target length: about ' . $data['target_length'] . ' words.';
		}

		if ( $data['max_output_tokens'] > 0 ) {
			$lines[] = 'Target output token budget: about ' . $data['max_output_tokens'] . ' tokens.';
		}

		if ( $data['max_thinking_tokens'] > 0 ) {
			$lines[] = 'Target thinking token budget: about ' . $data['max_thinking_tokens'] . ' tokens.';
		}

		if ( 'none' !== $data['thinking_effort'] ) {
			$lines[] = 'Thinking effort: ' . $data['thinking_effort'] . '.';
		}

		$sources_prompt = $this->format_sources_for_prompt( $data );
		if ( '' !== $sources_prompt ) {
			$lines[] = $sources_prompt;
		}

		return implode( "\n", $lines );
	}

	/**
	 * Counts the number of words in the given text, ignoring HTML markup.
	 *
	 * @since 1.0.0
	 *
	 * @param string $text The text to count words in.
	 * @return int The number of words.
	 */
	private function count_words( string $text ): int {
		$plain = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $text ) ) );

		if ( '' === $plain ) {
			return 0;
		}

		$parts = preg_split( '/\s+/', $plain );

		return is_array( $parts ) ? count( $parts ) : 0;
	}

	/**
	 * Optionally issues continuation generations to extend the draft toward the target length.
	 *
	 * @since 1.0.0
	 *
	 * @param string               $content The initial generated content.
	 * @param array<string, mixed> $data    The normalized generation data.
	 * @return string The (possibly extended) content.
	 */
	private function maybe_continue( string $content, array $data ): string {
		$target_length = (int) $data['target_length'];

		if ( $target_length <= 0 ) {
			return $content;
		}

		$continuations = 0;

		while ( $continuations < self::MAX_CONTINUATIONS ) {
			$current_words = $this->count_words( $content );
			$missing_words = $target_length - $current_words;

			if ( $missing_words <= self::CONTINUATION_THRESHOLD ) {
				break;
			}

			$continuation_prompt = $this->build_continuation_prompt( $content, $data, $current_words, $missing_words );
			$prompt_builder      = $this->get_prompt_builder( $continuation_prompt, $data );

			if ( is_wp_error( $prompt_builder ) ) {
				break;
			}

			$result = $prompt_builder->generate_text();

			if ( is_wp_error( $result ) ) {
				break;
			}

			$addition = is_string( $result ) ? trim( $result ) : '';

			if ( '' === $addition ) {
				break;
			}

			$content .= "\n" . $addition;
			++$continuations;
		}

		return $content;
	}

	/**
	 * Builds the prompt text for a continuation generation.
	 *
	 * @since 1.0.0
	 *
	 * @param string               $content       The current draft content.
	 * @param array<string, mixed> $data          The normalized generation data.
	 * @param int                  $current_words The current draft word count.
	 * @param int                  $missing_words The number of words still needed.
	 * @return string The continuation prompt text.
	 */
	private function build_continuation_prompt( string $content, array $data, int $current_words, int $missing_words ): string {
		$tail  = mb_substr( $content, -8000 );
		$title = '' !== $data['title'] ? $data['title'] : '(continue with the established title)';

		return implode(
			"\n",
			array(
				sprintf( 'Continue the same WordPress %1$s seamlessly in %2$s.', $data['post_type'], $data['language'] ),
				'',
				'Title: ' . $title,
				'Tone: ' . $data['tone'],
				'Current draft length: about ' . $current_words . ' words.',
				'Target length: about ' . $data['target_length'] . ' words total.',
				'Missing length to add: about ' . $missing_words . ' words.',
				'',
				'Continuation requirements:',
				'- Continue exactly where the current draft stops.',
				'- Do not restart the article, repeat earlier sections, or add a second introduction.',
				'- Preserve the same structure, voice, and HTML style.',
				'- Add the most valuable missing sections, depth, examples, and details needed to reach the target length.',
				'- Finish with a strong conclusion only if the current draft has not already concluded.',
				'- Return only the next HTML/content that should be appended after the current draft.',
				'',
				'Current draft tail (raw HTML/content to continue from):',
				'---',
				$tail,
				'---',
			)
		);
	}

	/**
	 * Gets a prompt builder for generating content.
	 *
	 * @since 1.0.0
	 *
	 * @param string               $prompt The prompt to generate content from.
	 * @param array<string, mixed> $data   The normalized generation data exposed to the system instruction.
	 * @return \WP_AI_Client_Prompt_Builder|\WP_Error The prompt builder, or a WP_Error on failure.
	 */
	private function get_prompt_builder( string $prompt, array $data ) {
		$system_instruction = $this->get_effective_system_instruction( $data );
		$request_options    = new RequestOptions();
		$request_options->setTimeout( $this->get_request_timeout( $data ) );

		$prompt_builder = wp_ai_client_prompt( $prompt )
			->using_request_options( $request_options )
			->using_system_instruction( $system_instruction )
			->using_temperature( (float) $data['temperature'] );

		if ( $data['max_output_tokens'] > 0 && is_object( $prompt_builder ) && method_exists( $prompt_builder, 'using_max_tokens' ) ) {
			$prompt_builder->using_max_tokens( (int) $data['max_output_tokens'] );
		}

		$prompt_builder = $this->set_provider_model_preference( $prompt_builder, Content_Generation_Experiment::class );

		return $this->ensure_text_generation_supported(
			$prompt_builder,
			esc_html__( 'Content generation failed. Please ensure you have a connected provider that supports text generation.', 'ai' )
		);
	}

	/**
	 * Returns the HTTP request timeout for content generation.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $data The normalized generation data.
	 * @return float Request timeout in seconds.
	 */
	private function get_request_timeout( array $data ): float {
		/**
		 * Filters the request timeout for content generation AI calls.
		 *
		 * @since 1.0.0
		 *
		 * @param int                  $timeout Timeout in seconds.
		 * @param array<string, mixed> $data    Normalized generation data.
		 */
		$timeout = apply_filters( 'wpai_content_generation_request_timeout', self::REQUEST_TIMEOUT_DEFAULT, $data );

		if ( ! is_numeric( $timeout ) ) {
			return (float) self::REQUEST_TIMEOUT_DEFAULT;
		}

		return (float) min( 600, max( 30, (float) $timeout ) );
	}

	/**
	 * Gives long-running content generation requests enough PHP execution time.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $data The normalized generation data.
	 */
	private function set_runtime_time_limit( array $data ): void {
		if ( ! function_exists( 'set_time_limit' ) ) {
			return;
		}

		$time_limit = (int) $this->get_request_timeout( $data ) + 30;
		set_time_limit( $time_limit );
	}

	/**
	 * Returns the configured system instruction, preserving guidelines and filters.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $data The normalized generation data.
	 * @return string The effective system instruction.
	 */
	private function get_effective_system_instruction( array $data ): string {
		if ( '' === $data['system_instruction'] ) {
			return $this->get_system_instruction( 'system-instruction.php', $data );
		}

		$system_instruction = $data['system_instruction'];
		$guidelines         = $this->get_guidelines_for_prompt();

		if ( $guidelines ) {
			$system_instruction .= "\n\n" . 'The following guidelines represent the site&#039;s editorial standards. Apply them where relevant. Do not fabricate content to satisfy guidelines. If guidelines conflict with the input, prioritize accuracy.';
			$system_instruction .= "\n\n" . $guidelines;
		}

		/** This mirrors Abstract_Ability::get_system_instruction() for per-run custom instructions. */
		return apply_filters( 'wpai_system_instruction', $system_instruction, $this->get_name(), $data );
	}

	/**
	 * Formats source references for the model prompt.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $data The normalized generation data.
	 * @return string Prompt-ready source guidance.
	 */
	private function format_sources_for_prompt( array $data ): string {
		$lines = array();

		foreach ( $data['sources'] as $index => $source ) {
			$label   = '' !== $source['label'] ? $source['label'] : sprintf( 'Source %d', $index + 1 );
			$lines[] = sprintf( '- %1$s (%2$s): %3$s', $label, $source['type'], $source['value'] );
		}

		if ( empty( $lines ) ) {
			return '';
		}

		return "Sources to consider:\n" . implode( "\n", $lines );
	}
}
