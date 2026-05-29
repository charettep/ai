<?php
/**
 * Post and page body content generation experiment implementation.
 *
 * @package WordPress\AI
 */

declare( strict_types=1 );

namespace WordPress\AI\Experiments\Content_Generation;

use WP_Error;
use WP_REST_Request;
use WordPress\AI\Abilities\Content_Generation\Content_Generation as Content_Generation_Ability;
use WordPress\AI\Abstracts\Abstract_Feature;
use WordPress\AI\Experiments\Experiment_Category;
use function WordPress\AI\get_feature_developer_model_config;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Post and page body content generation experiment.
 *
 * @since 1.0.0
 */
class Content_Generation extends Abstract_Feature {

	/**
	 * The menu slug for the "Generate Post" page.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	private const POST_PAGE_SLUG = 'wpai-generate-post';

	/**
	 * The menu slug for the "Generate Page" page.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	private const PAGE_PAGE_SLUG = 'wpai-generate-page';

	/**
	 * The admin-post action used by the generation form.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	private const FORM_ACTION = 'wpai_generate_content';

	/**
	 * The REST API namespace used by the streaming endpoint.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	private const REST_NAMESPACE = 'wpai/v1';

	/**
	 * The REST route used by the streaming endpoint.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	private const STREAM_ROUTE = '/content-generation/stream';

	/**
	 * Allow-listed admin error messages, keyed by error slug.
	 *
	 * @since 1.0.0
	 *
	 * @var array<string, string>|null
	 */
	private ?array $notice_map = null;

	/**
	 * {@inheritDoc}
	 */
	public static function get_id(): string {
		return 'content-generation';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function load_metadata(): array {
		return array(
			'label'       => __( 'Content Generation', 'ai' ),
			'description' => __( 'Generates full post and page body content from a title and brief. Requires an AI connector that includes support for text generation models.', 'ai' ),
			'category'    => Experiment_Category::EDITOR,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
		add_action( 'admin_menu', array( $this, 'register_admin_pages' ) );
		add_action( 'admin_post_' . self::FORM_ACTION, array( $this, 'handle_form_submit' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
	}

	/**
	 * Registers any needed abilities.
	 *
	 * @since 1.0.0
	 */
	public function register_abilities(): void {
		wp_register_ability(
			'ai/' . $this->get_id(),
			array(
				'label'         => $this->get_label(),
				'description'   => $this->get_description(),
				'ability_class' => Content_Generation_Ability::class,
			)
		);
	}

	/**
	 * Registers the REST route used for streaming content generation.
	 *
	 * @since 1.0.0
	 */
	public function register_rest_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			self::STREAM_ROUTE,
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_stream_request' ),
				'permission_callback' => array( $this, 'stream_permission_callback' ),
			)
		);
	}

	/**
	 * Registers the "Generate Post" and "Generate Page" admin submenu pages.
	 *
	 * @since 1.0.0
	 */
	public function register_admin_pages(): void {
		if ( ! $this->is_enabled() ) {
			return;
		}

		add_submenu_page(
			'edit.php',
			__( 'Generate Post', 'ai' ),
			__( 'Generate Post', 'ai' ),
			'edit_posts',
			self::POST_PAGE_SLUG,
			array( $this, 'render_post_page' )
		);

		add_submenu_page(
			'edit.php?post_type=page',
			__( 'Generate Page', 'ai' ),
			__( 'Generate Page', 'ai' ),
			'edit_pages',
			self::PAGE_PAGE_SLUG,
			array( $this, 'render_page_page' )
		);
	}

	/**
	 * Renders the "Generate Post" admin page.
	 *
	 * @since 1.0.0
	 */
	public function render_post_page(): void {
		$this->render_form( 'post' );
	}

	/**
	 * Renders the "Generate Page" admin page.
	 *
	 * @since 1.0.0
	 */
	public function render_page_page(): void {
		$this->render_form( 'page' );
	}

	/**
	 * Checks whether the current user may generate content for the given post type.
	 *
	 * @since 1.0.0
	 *
	 * @param string $post_type The post type ('post' or 'page').
	 * @return bool True if the user has the required capability.
	 */
	private function current_user_can_generate( string $post_type ): bool {
		return 'page' === $post_type ? current_user_can( 'edit_pages' ) : current_user_can( 'edit_posts' );
	}

	/**
	 * Returns the admin URL of the generation form for the given post type.
	 *
	 * @since 1.0.0
	 *
	 * @param string $post_type The post type ('post' or 'page').
	 * @return string The admin URL.
	 */
	private function form_url( string $post_type ): string {
		if ( 'page' === $post_type ) {
			return admin_url( 'edit.php?post_type=page&page=' . self::PAGE_PAGE_SLUG );
		}

		return admin_url( 'edit.php?page=' . self::POST_PAGE_SLUG );
	}

	/**
	 * Returns the allow-listed admin error messages.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string> Map of error key to message.
	 */
	private function get_notice_map(): array {
		if ( null === $this->notice_map ) {
			$this->notice_map = array(
				'no_connector'      => __( 'No connector with text-generation support is configured. Please configure an AI connector and try again.', 'ai' ),
				'generation_failed' => __( 'Content generation failed. Please try again.', 'ai' ),
				'input_required'    => __( 'A title or a brief is required to generate content.', 'ai' ),
				'insert_failed'     => __( 'The generated content could not be saved as a draft.', 'ai' ),
				'network_timeout'   => __( 'The AI provider request timed out. Try a smaller token budget or try again later.', 'ai' ),
			);
		}

		return $this->notice_map;
	}

	/**
	 * Renders an error admin notice based on the allow-listed query key, if present.
	 *
	 * @since 1.0.0
	 */
	private function maybe_render_notice(): void {
		$map = $this->get_notice_map();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display of an allow-listed notice key.
		$error_key = isset( $_GET['wpai_error'] ) ? sanitize_key( wp_unslash( $_GET['wpai_error'] ) ) : '';
		if ( '' === $error_key || ! isset( $map[ $error_key ] ) ) {
			return;
		}

		printf(
			'<div class="notice notice-error is-dismissible"><p>%s</p></div>',
			esc_html( $map[ $error_key ] )
		);
	}

	/**
	 * Renders the server-rendered generation form for the given post type.
	 *
	 * @since 1.0.0
	 *
	 * @param string $post_type The post type ('post' or 'page').
	 */
	private function render_form( string $post_type ): void {
		$post_type = 'page' === $post_type ? 'page' : 'post';

		if ( ! $this->current_user_can_generate( $post_type ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'ai' ) );
		}

		$heading = 'page' === $post_type
			? __( 'Generate Page', 'ai' )
			: __( 'Generate Post', 'ai' );

		echo '<div class="wrap">';
		echo '<h1>' . esc_html( $heading ) . '</h1>';

		$this->maybe_render_notice();

		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" data-wpai-stream-url="<?php echo esc_url( rest_url( self::REST_NAMESPACE . self::STREAM_ROUTE ) ); ?>" data-wpai-rest-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::FORM_ACTION ); ?>" />
			<input type="hidden" name="post_type" value="<?php echo esc_attr( $post_type ); ?>" />
			<?php wp_nonce_field( self::FORM_ACTION, 'wpai_nonce' ); ?>

			<table class="form-table" role="presentation">
				<tbody>
					<tr>
						<th scope="row">
							<label for="wpai-title"><?php esc_html_e( 'Title', 'ai' ); ?></label>
						</th>
						<td>
							<input name="title" type="text" id="wpai-title" class="regular-text" value="" />
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="wpai-prompt"><?php esc_html_e( 'Brief', 'ai' ); ?></label>
						</th>
						<td>
							<textarea name="prompt" id="wpai-prompt" class="large-text" rows="5"></textarea>
							<p class="description"><?php esc_html_e( 'Describe what the content should cover.', 'ai' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="wpai-keywords"><?php esc_html_e( 'Keywords', 'ai' ); ?></label>
						</th>
						<td>
							<input name="keywords" type="text" id="wpai-keywords" class="regular-text" value="" />
							<p class="description"><?php esc_html_e( 'Comma-separated focus keywords.', 'ai' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="wpai-tone"><?php esc_html_e( 'Tone', 'ai' ); ?></label>
						</th>
						<td>
							<select name="tone" id="wpai-tone">
								<option value="professional"><?php esc_html_e( 'Professional', 'ai' ); ?></option>
								<option value="casual"><?php esc_html_e( 'Casual', 'ai' ); ?></option>
								<option value="friendly"><?php esc_html_e( 'Friendly', 'ai' ); ?></option>
								<option value="authoritative"><?php esc_html_e( 'Authoritative', 'ai' ); ?></option>
								<option value="technical"><?php esc_html_e( 'Technical', 'ai' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="wpai-target-length"><?php esc_html_e( 'Target length (words)', 'ai' ); ?></label>
						</th>
						<td>
							<input name="target_length" type="number" id="wpai-target-length" class="small-text" min="0" step="1" value="900" />
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="wpai-language"><?php esc_html_e( 'Output language', 'ai' ); ?></label>
						</th>
						<td>
							<input name="language" type="text" id="wpai-language" class="regular-text" value="<?php echo esc_attr__( 'English', 'ai' ); ?>" />
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="wpai-system-instruction"><?php esc_html_e( 'System instructions', 'ai' ); ?></label>
						</th>
						<td>
							<textarea name="system_instruction" id="wpai-system-instruction" class="large-text code" rows="8"></textarea>
							<p class="description"><?php esc_html_e( 'Optional. Leave blank to use the default WordPress content writer instructions.', 'ai' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="wpai-sources"><?php esc_html_e( 'Sources', 'ai' ); ?></label>
						</th>
						<td>
							<textarea name="sources" id="wpai-sources" class="large-text" rows="4"></textarea>
							<p class="description"><?php esc_html_e( 'Optional. Add one URL or short text source per line.', 'ai' ); ?></p>
							<input name="source_files[]" type="file" id="wpai-source-files" multiple />
							<p class="description"><?php esc_html_e( 'Optional. Upload text, Markdown, CSV, JSON, XML, or HTML files as source material.', 'ai' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="wpai-max-output-tokens"><?php esc_html_e( 'Target output tokens', 'ai' ); ?></label>
						</th>
						<td>
							<input name="max_output_tokens" type="number" id="wpai-max-output-tokens" class="small-text" min="0" step="1" value="0" />
							<p class="description"><?php esc_html_e( 'Optional. 0 lets the configured model choose its normal output budget.', 'ai' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="wpai-max-thinking-tokens"><?php esc_html_e( 'Target thinking tokens', 'ai' ); ?></label>
						</th>
						<td>
							<input name="max_thinking_tokens" type="number" id="wpai-max-thinking-tokens" class="small-text" min="0" step="1" value="0" />
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="wpai-temperature"><?php esc_html_e( 'Temperature', 'ai' ); ?></label>
						</th>
						<td>
							<input name="temperature" type="number" id="wpai-temperature" class="small-text" min="0" max="2" step="0.1" value="0.7" />
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="wpai-thinking-effort"><?php esc_html_e( 'Thinking effort', 'ai' ); ?></label>
						</th>
						<td>
							<select name="thinking_effort" id="wpai-thinking-effort">
								<option value="none"><?php esc_html_e( 'None', 'ai' ); ?></option>
								<option value="low"><?php esc_html_e( 'Low', 'ai' ); ?></option>
								<option value="medium" selected><?php esc_html_e( 'Medium', 'ai' ); ?></option>
								<option value="high"><?php esc_html_e( 'High', 'ai' ); ?></option>
							</select>
						</td>
					</tr>
				</tbody>
			</table>

			<?php submit_button( __( 'Generate draft', 'ai' ) ); ?>
		</form>
		<div id="wpai-generation-stream" style="display:none;margin-top:16px;">
			<p><strong><?php esc_html_e( 'Generating draft...', 'ai' ); ?></strong></p>
			<textarea id="wpai-generation-preview" class="large-text code" rows="14" readonly></textarea>
		</div>
		<script>
			( function () {
				const form = document.querySelector( 'form[data-wpai-stream-url]' );
				if ( ! form || ! window.fetch || ! window.ReadableStream ) {
					return;
				}

				const streamPanel = document.getElementById( 'wpai-generation-stream' );
				const preview = document.getElementById( 'wpai-generation-preview' );
				const submit = form.querySelector( '[type="submit"]' );

				const getTextareaValue = function ( name ) {
					const field = form.querySelector( '[name="' + name + '"]' );
					return field && 'value' in field ? field.value : '';
				};

				const getSourceFiles = async function () {
					const input = form.querySelector( '#wpai-source-files' );
					if ( ! input || ! input.files ) {
						return [];
					}

					return Promise.all(
						Array.from( input.files ).map( async function ( file ) {
							return {
								label: file.name,
								value: 'Uploaded source file: ' + file.name + '\n\n' + await file.text(),
							};
						} )
					);
				};

				const buildPayload = async function () {
					return {
						post_type: getTextareaValue( 'post_type' ) || 'post',
						title: getTextareaValue( 'title' ),
						prompt: getTextareaValue( 'prompt' ),
						keywords: getTextareaValue( 'keywords' ),
						tone: getTextareaValue( 'tone' ),
						target_length: getTextareaValue( 'target_length' ),
						language: getTextareaValue( 'language' ),
						system_instruction: getTextareaValue( 'system_instruction' ),
						sources: getTextareaValue( 'sources' ),
						source_file_texts: await getSourceFiles(),
						max_output_tokens: getTextareaValue( 'max_output_tokens' ),
						max_thinking_tokens: getTextareaValue( 'max_thinking_tokens' ),
						temperature: getTextareaValue( 'temperature' ),
						thinking_effort: getTextareaValue( 'thinking_effort' ),
					};
				};

				const appendEvent = function ( event ) {
					if ( ! event || ! event.type ) {
						return;
					}

					if ( 'delta' === event.type && preview ) {
						preview.value += event.delta || '';
						preview.scrollTop = preview.scrollHeight;
						return;
					}

					if ( 'completed' === event.type && event.edit_url ) {
						window.location.href = event.edit_url;
					}
				};

				form.addEventListener( 'submit', async function ( event ) {
					event.preventDefault();

					if ( submit ) {
						submit.disabled = true;
					}

					if ( streamPanel ) {
						streamPanel.style.display = '';
					}

					if ( preview ) {
						preview.value = '';
					}

					try {
						const response = await fetch( form.dataset.wpaiStreamUrl, {
							method: 'POST',
							headers: {
								'Content-Type': 'application/json',
								'X-WP-Nonce': form.dataset.wpaiRestNonce,
							},
							body: JSON.stringify( await buildPayload() ),
						} );

						if ( ! response.ok || ! response.body ) {
							throw new Error( 'Request failed.' );
						}

						const reader = response.body.getReader();
						const decoder = new TextDecoder();
						let buffer = '';

						while ( true ) {
							const result = await reader.read();
							if ( result.done ) {
								break;
							}

							buffer += decoder.decode( result.value, { stream: true } );
							let split = buffer.split( '\n' );
							buffer = split.pop() || '';

							split.forEach( function ( line ) {
								const trimmed = line.trim();
								if ( ! trimmed ) {
									return;
								}

								appendEvent( JSON.parse( trimmed ) );
							} );
						}

						if ( buffer.trim() ) {
							appendEvent( JSON.parse( buffer ) );
						}
					} catch ( error ) {
						window.location.href = <?php echo wp_json_encode( add_query_arg( 'wpai_error', 'generation_failed', $this->form_url( $post_type ) ) ); ?>;
					} finally {
						if ( submit ) {
							submit.disabled = false;
						}
					}
				} );
			}() );
		</script>
		<?php

		echo '</div>';
	}

	/**
	 * Checks whether the current user may stream content generation.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return bool|\WP_Error True if permitted or WP_Error if not.
	 */
	public function stream_permission_callback( WP_REST_Request $request ) {
		$post_type = 'page' === $request->get_param( 'post_type' ) ? 'page' : 'post';

		if ( $this->current_user_can_generate( $post_type ) ) {
			return true;
		}

		return new WP_Error(
			'rest_forbidden',
			esc_html__( 'You do not have permission to generate content.', 'ai' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Builds the normalized stream input from the REST request.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return array<string, mixed> Normalized input for the ability.
	 */
	private function build_stream_input( WP_REST_Request $request ): array {
		$post_type = 'page' === $request->get_param( 'post_type' ) ? 'page' : 'post';

		$sources = $this->parse_sources_from_textarea( (string) $request->get_param( 'sources' ) );
		$source_file_texts = $request->get_param( 'source_file_texts' );

		if ( is_array( $source_file_texts ) ) {
			foreach ( $source_file_texts as $source ) {
				if ( ! is_array( $source ) ) {
					continue;
				}

				$value = isset( $source['value'] ) ? sanitize_textarea_field( (string) $source['value'] ) : '';
				if ( '' === trim( $value ) ) {
					continue;
				}

				$sources[] = array(
					'type'  => 'text',
					'value' => $value,
					'label' => isset( $source['label'] ) ? sanitize_text_field( (string) $source['label'] ) : '',
				);
			}
		}

		$keywords = array();
		$raw_keywords = (string) $request->get_param( 'keywords' );
		if ( '' !== trim( $raw_keywords ) ) {
			foreach ( explode( ',', $raw_keywords ) as $keyword ) {
				$keyword = trim( $keyword );
				if ( '' !== $keyword ) {
					$keywords[] = $keyword;
				}
			}
		}

		return array(
			'title'               => (string) $request->get_param( 'title' ),
			'prompt'              => (string) $request->get_param( 'prompt' ),
			'keywords'            => $keywords,
			'tone'                => (string) $request->get_param( 'tone' ),
			'target_length'       => (int) $request->get_param( 'target_length' ),
			'language'            => (string) $request->get_param( 'language' ),
			'system_instruction'  => (string) $request->get_param( 'system_instruction' ),
			'max_output_tokens'   => (int) $request->get_param( 'max_output_tokens' ),
			'max_thinking_tokens' => (int) $request->get_param( 'max_thinking_tokens' ),
			'temperature'         => (float) $request->get_param( 'temperature' ),
			'thinking_effort'     => (string) $request->get_param( 'thinking_effort' ),
			'sources'             => $sources,
			'post_type'           => $post_type,
		);
	}

	/**
	 * Sends stream-friendly headers for a JSON line response.
	 *
	 * @since 1.0.0
	 */
	private function send_stream_headers(): void {
		if ( headers_sent() ) {
			return;
		}

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Cache-Control: no-cache, no-transform' );
		header( 'X-Accel-Buffering: no' );

		while ( ob_get_level() > 0 ) {
			ob_end_flush();
		}
	}

	/**
	 * Emits a single newline-delimited JSON stream event.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $event Stream event.
	 */
	public function send_stream_event( array $event ): void {
		echo wp_json_encode( $event, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n";

		if ( function_exists( 'ob_flush' ) ) {
			@ob_flush(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Output buffering flush is best-effort for streaming.
		}

		flush();
	}

	/**
	 * Handles the streaming OpenAI generation request.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return array<string, mixed>|WP_Error A REST error on early failure, otherwise streamed output is emitted and the request exits.
	 */
	public function handle_stream_request( WP_REST_Request $request ) {
		$model_config = get_feature_developer_model_config( self::get_id() );
		if ( 'openai' !== $model_config['provider'] ) {
			return new WP_Error(
				'openai_streaming_required',
				esc_html__( 'Streaming content generation currently supports OpenAI models only.', 'ai' ),
				array( 'status' => 400 )
			);
		}

		$ability = wp_get_ability( 'ai/' . $this->get_id() );
		if ( ! $ability || ! method_exists( $ability, 'prepare_generation_request' ) ) {
			return new WP_Error(
				'ability_unavailable',
				esc_html__( 'The content generation ability is unavailable.', 'ai' ),
				array( 'status' => 500 )
			);
		}

		$input    = $this->build_stream_input( $request );
		$prepared = $ability->prepare_generation_request( $input );

		if ( is_wp_error( $prepared ) ) {
			return $prepared;
		}

		ignore_user_abort( true );
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 );
		}

		$this->send_stream_headers();
		$this->send_stream_event( array( 'type' => 'started' ) );

		$api_key = $this->get_openai_api_key();
		$client  = new OpenAI_Response_Stream_Client();
		$content = $client->stream(
			$api_key,
			$model_config['model'],
			$prepared['prompt'],
			$prepared['system_instruction'],
			$prepared['data'],
			array( $this, 'send_stream_event' )
		);

		if ( is_wp_error( $content ) ) {
			$this->send_stream_event(
				array(
					'type'    => 'error',
					'message' => $content->get_error_message(),
				)
			);
			exit;
		}

		$generated = wp_kses_post( trim( (string) $content ) );
		if ( '' === $generated ) {
			$this->send_stream_event(
				array(
					'type'    => 'error',
					'message' => __( 'No content was generated.', 'ai' ),
				)
			);
			exit;
		}

		$new_id = wp_insert_post(
			array(
				'post_title'   => $prepared['data']['title'],
				'post_content' => $generated,
				'post_type'    => $prepared['data']['post_type'],
				'post_status'  => 'draft',
			),
			true
		);

		if ( is_wp_error( $new_id ) || ! $new_id ) {
			$this->send_stream_event(
				array(
					'type'    => 'error',
					'message' => __( 'The generated content could not be saved as a draft.', 'ai' ),
				)
			);
			exit;
		}

		$this->send_stream_event(
			array(
				'type'     => 'completed',
				'post_id'  => (int) $new_id,
				'edit_url' => admin_url( 'post.php?post=' . $new_id . '&action=edit' ),
			)
		);
		exit;
	}

	/**
	 * Returns the OpenAI API key from the configured connector or env var.
	 *
	 * @since 1.0.0
	 *
	 * @return string The API key, if available.
	 */
	private function get_openai_api_key(): string {
		$api_key = (string) get_option( 'connectors_ai_openai_api_key', '' );
		if ( '' !== trim( $api_key ) ) {
			return $api_key;
		}

		$env_key = getenv( 'OPENAI_API_KEY' );
		if ( false !== $env_key && is_string( $env_key ) ) {
			return trim( $env_key );
		}

		return '';
	}

	/**
	 * Handles the generation form submission.
	 *
	 * @since 1.0.0
	 */
	public function handle_form_submit(): void {
		check_admin_referer( self::FORM_ACTION, 'wpai_nonce' );

		// Sanitize and validate the post type.
		$post_type = isset( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : 'post';
		$post_type = 'page' === $post_type ? 'page' : 'post';

		if ( ! $this->current_user_can_generate( $post_type ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to perform this action.', 'ai' ) );
		}

		// Sanitize the inputs.
		$title               = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$prompt              = isset( $_POST['prompt'] ) ? sanitize_textarea_field( wp_unslash( $_POST['prompt'] ) ) : '';
		$tone                = isset( $_POST['tone'] ) ? sanitize_text_field( wp_unslash( $_POST['tone'] ) ) : 'professional';
		$target_length       = isset( $_POST['target_length'] ) ? absint( wp_unslash( $_POST['target_length'] ) ) : 900;
		$language            = isset( $_POST['language'] ) ? sanitize_text_field( wp_unslash( $_POST['language'] ) ) : 'English';
		$system_instruction  = isset( $_POST['system_instruction'] ) ? sanitize_textarea_field( wp_unslash( $_POST['system_instruction'] ) ) : '';
		$max_output_tokens   = isset( $_POST['max_output_tokens'] ) ? absint( wp_unslash( $_POST['max_output_tokens'] ) ) : 0;
		$max_thinking_tokens = isset( $_POST['max_thinking_tokens'] ) ? absint( wp_unslash( $_POST['max_thinking_tokens'] ) ) : 0;
		$temperature_raw     = isset( $_POST['temperature'] ) ? sanitize_text_field( wp_unslash( $_POST['temperature'] ) ) : '';
		$temperature         = is_numeric( $temperature_raw ) ? (float) $temperature_raw : 0.7;
		$thinking_effort     = isset( $_POST['thinking_effort'] ) ? sanitize_key( wp_unslash( $_POST['thinking_effort'] ) ) : 'medium';

		$keywords_raw = isset( $_POST['keywords'] ) ? sanitize_text_field( wp_unslash( $_POST['keywords'] ) ) : '';
		$keywords     = array();
		if ( '' !== $keywords_raw ) {
			foreach ( explode( ',', $keywords_raw ) as $keyword ) {
				$keyword = trim( $keyword );
				if ( '' === $keyword ) {
					continue;
				}

				$keywords[] = $keyword;
			}
		}

		$sources = $this->parse_sources_from_textarea(
			isset( $_POST['sources'] ) ? sanitize_textarea_field( wp_unslash( $_POST['sources'] ) ) : ''
		);
		$sources = array_merge( $sources, $this->get_uploaded_file_sources() );

		$input = array(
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

		$ability = wp_get_ability( 'ai/' . $this->get_id() );

		if ( ! $ability ) {
			$this->redirect_with_error( $post_type, 'no_connector' );
		}

		$result = $ability->execute( $input );

		if ( is_wp_error( $result ) ) {
			$error_code = $result->get_error_code();

			if ( 'unsupported_model' === $error_code ) {
				$notice = 'no_connector';
			} elseif ( 'prompt_network_error' === $error_code ) {
				$notice = 'network_timeout';
			} elseif ( 'input_required' === $error_code ) {
				$notice = 'input_required';
			} else {
				$notice = 'generation_failed';
			}

			$this->redirect_with_error( $post_type, $notice );
		}

		$generated = is_string( $result ) ? $result : '';

		$new_id = wp_insert_post(
			array(
				'post_title'   => $title,
				'post_content' => $generated,
				'post_type'    => $post_type,
				'post_status'  => 'draft',
			),
			true
		);

		if ( is_wp_error( $new_id ) || ! $new_id ) {
			$this->redirect_with_error( $post_type, 'insert_failed' );
		}

		// The draft opening in the block editor serves as the success confirmation.
		wp_safe_redirect( admin_url( 'post.php?post=' . $new_id . '&action=edit' ) );
		exit;
	}

	/**
	 * Parses source lines from the admin textarea.
	 *
	 * @since 1.0.0
	 *
	 * @param string $sources_text Raw source textarea text.
	 * @return array<int, array{type: string, value: string, label: string}> Parsed sources.
	 */
	private function parse_sources_from_textarea( string $sources_text ): array {
		$sources = array();
		$lines   = preg_split( '/\R+/', $sources_text );

		if ( ! is_array( $lines ) ) {
			return $sources;
		}

		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}

			$sources[] = array(
				'type'  => $this->is_valid_source_url( $line ) ? 'url' : 'text',
				'value' => $line,
				'label' => '',
			);
		}

		return $sources;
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
	 * Reads supported uploaded source files into source text entries.
	 *
	 * @since 1.0.0
	 *
	 * @return array<int, array{type: string, value: string, label: string}> Uploaded file sources.
	 */
	private function get_uploaded_file_sources(): array {
		// Nonce and capability checks are completed in handle_form_submit() before this method is called.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( empty( $_FILES['source_files'] ) || ! is_array( $_FILES['source_files'] ) ) {
			return array();
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- File metadata is sanitized per field below.
		$files   = $_FILES['source_files'];
		$sources = array();
		$count   = isset( $files['name'] ) && is_array( $files['name'] ) ? count( $files['name'] ) : 0;

		for ( $index = 0; $index < $count; ++$index ) {
			$error = isset( $files['error'][ $index ] ) ? (int) $files['error'][ $index ] : UPLOAD_ERR_NO_FILE;
			if ( UPLOAD_ERR_OK !== $error ) {
				continue;
			}

			$name     = isset( $files['name'][ $index ] ) ? sanitize_file_name( (string) $files['name'][ $index ] ) : '';
			$tmp_name = isset( $files['tmp_name'][ $index ] ) ? (string) $files['tmp_name'][ $index ] : '';
			$size     = isset( $files['size'][ $index ] ) ? (int) $files['size'][ $index ] : 0;
			$type     = isset( $files['type'][ $index ] ) ? sanitize_mime_type( (string) $files['type'][ $index ] ) : '';

			if ( '' === $tmp_name || ! is_uploaded_file( $tmp_name ) || $size <= 0 || $size > 1024 * 1024 ) {
				continue;
			}

			if ( ! $this->is_supported_source_file_type( $name, $type ) ) {
				continue;
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPressVIPMinimum.Performance.FetchingRemoteData.FileGetContentsUnknown -- Uploaded temp file is local.
			$content = file_get_contents( $tmp_name );
			if ( ! is_string( $content ) || '' === trim( $content ) ) {
				continue;
			}

			$sources[] = array(
				'type'  => 'text',
				'value' => sprintf(
					"Uploaded source file: %s\n\n%s",
					$name,
					wp_check_invalid_utf8( $content )
				),
				'label' => $name,
			);
		}

		return $sources;
	}

	/**
	 * Checks whether an uploaded file can be read as source text.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name File name.
	 * @param string $type Browser-reported MIME type.
	 * @return bool Whether the file type is supported.
	 */
	private function is_supported_source_file_type( string $name, string $type ): bool {
		$extension = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );

		if ( in_array( $extension, array( 'txt', 'md', 'markdown', 'csv', 'json', 'xml', 'html', 'htm' ), true ) ) {
			return true;
		}

		return 0 === strpos( $type, 'text/' ) || in_array( $type, array( 'application/json', 'application/xml' ), true );
	}

	/**
	 * Redirects back to the form page with an allow-listed error key, then exits.
	 *
	 * @since 1.0.0
	 *
	 * @param string $post_type The post type the form was submitted for.
	 * @param string $error_key The allow-listed error key.
	 *
	 * @phpstan-return never
	 */
	private function redirect_with_error( string $post_type, string $error_key ): void {
		wp_safe_redirect( add_query_arg( 'wpai_error', $error_key, $this->form_url( $post_type ) ) );
		exit;
	}
}
