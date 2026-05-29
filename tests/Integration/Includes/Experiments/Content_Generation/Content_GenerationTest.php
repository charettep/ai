<?php
/**
 * Integration tests for the Content Generation experiment advanced form.
 *
 * @package WordPress\AI\Tests\Integration\Includes\Experiments
 */

namespace WordPress\AI\Tests\Integration\Includes\Experiments\Content_Generation;

use WP_UnitTestCase;
use WordPress\AI\Experiments\Content_Generation\Content_Generation;
use WordPress\AI\Experiments\Experiment_Category;

/**
 * Content Generation experiment test case.
 *
 * @since 1.0.0
 */
class Content_GenerationTest extends WP_UnitTestCase {

	/**
	 * Content Generation experiment instance.
	 *
	 * @var \WordPress\AI\Experiments\Content_Generation\Content_Generation
	 */
	private Content_Generation $experiment;

	/**
	 * Set up test case.
	 *
	 * @since 1.0.0
	 */
	public function setUp(): void {
		parent::setUp();

		update_option( 'wpai_features_enabled', true );
		update_option( 'wpai_feature_content-generation_enabled', true );

		$this->experiment = new Content_Generation();
	}

	/**
	 * Tear down test case.
	 *
	 * @since 1.0.0
	 */
	public function tearDown(): void {
		wp_set_current_user( 0 );
		delete_option( 'wpai_features_enabled' );
		delete_option( 'wpai_feature_content-generation_enabled' );
		parent::tearDown();
	}

	/**
	 * Test experiment metadata.
	 *
	 * @since 1.0.0
	 */
	public function test_experiment_metadata(): void {
		$this->assertSame( 'content-generation', $this->experiment->get_id() );
		$this->assertSame( 'Content Generation', $this->experiment->get_label() );
		$this->assertSame( Experiment_Category::EDITOR, $this->experiment->get_category() );
		$this->assertTrue( $this->experiment->is_enabled() );
	}

	/**
	 * Test register() hooks the ability, admin menu, and admin-post handler.
	 *
	 * @since 1.0.0
	 */
	public function test_register_hooks_actions(): void {
		$this->experiment->register();

		$this->assertNotFalse( has_action( 'wp_abilities_api_init', array( $this->experiment, 'register_abilities' ) ) );
		$this->assertNotFalse( has_action( 'admin_menu', array( $this->experiment, 'register_admin_pages' ) ) );
		$this->assertNotFalse( has_action( 'admin_post_wpai_generate_content', array( $this->experiment, 'handle_form_submit' ) ) );
	}

	/**
	 * Test the Generate Post admin form renders all advanced configuration controls.
	 *
	 * @since 1.0.0
	 */
	public function test_render_form_includes_advanced_configuration_controls(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );

		ob_start();
		$this->invoke_private_method( 'render_form', array( 'post' ) );
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'enctype="multipart/form-data"', $html );
		$this->assertStringContainsString( 'name="language"', $html );
		$this->assertStringContainsString( 'name="system_instruction"', $html );
		$this->assertStringContainsString( 'name="sources"', $html );
		$this->assertStringContainsString( 'name="source_files[]"', $html );
		$this->assertStringContainsString( 'name="max_output_tokens"', $html );
		$this->assertStringContainsString( 'name="max_thinking_tokens"', $html );
		$this->assertStringContainsString( 'name="temperature"', $html );
		$this->assertStringContainsString( 'name="thinking_effort"', $html );
		$this->assertStringContainsString( '<option value="medium" selected>', $html );
	}

	/**
	 * Test source textarea parsing distinguishes valid URLs from text sources.
	 *
	 * @since 1.0.0
	 */
	public function test_parse_sources_from_textarea(): void {
		$sources = $this->invoke_private_method(
			'parse_sources_from_textarea',
			array(
				"https://example.com/source\nNot a URL but useful source text\n\nhttps://example.com/second",
			)
		);

		$this->assertCount( 3, $sources );
		$this->assertSame( 'url', $sources[0]['type'] );
		$this->assertSame( 'https://example.com/source', $sources[0]['value'] );
		$this->assertSame( 'text', $sources[1]['type'] );
		$this->assertSame( 'Not a URL but useful source text', $sources[1]['value'] );
		$this->assertSame( 'url', $sources[2]['type'] );
		$this->assertSame( 'https://example.com/second', $sources[2]['value'] );
	}

	/**
	 * Test source file type allow-list.
	 *
	 * @since 1.0.0
	 */
	public function test_supported_source_file_types(): void {
		$this->assertTrue( $this->invoke_private_method( 'is_supported_source_file_type', array( 'notes.md', '' ) ) );
		$this->assertTrue( $this->invoke_private_method( 'is_supported_source_file_type', array( 'data.json', 'application/json' ) ) );
		$this->assertTrue( $this->invoke_private_method( 'is_supported_source_file_type', array( 'plain.unknown', 'text/plain' ) ) );
		$this->assertFalse( $this->invoke_private_method( 'is_supported_source_file_type', array( 'image.png', 'image/png' ) ) );
		$this->assertFalse( $this->invoke_private_method( 'is_supported_source_file_type', array( 'archive.zip', 'application/zip' ) ) );
	}

	/**
	 * Test stream input building normalizes textarea and file sources.
	 *
	 * @since 1.0.0
	 */
	public function test_build_stream_input_merges_text_and_file_sources(): void {
		$request = new \WP_REST_Request( 'POST', '/wpai/v1/content-generation/stream' );
		$request->set_param( 'post_type', 'page' );
		$request->set_param( 'title', 'Streamed draft' );
		$request->set_param( 'prompt', 'Describe the project.' );
		$request->set_param( 'keywords', 'alpha, beta, gamma' );
		$request->set_param( 'tone', 'technical' );
		$request->set_param( 'target_length', '850' );
		$request->set_param( 'language', 'French' );
		$request->set_param( 'system_instruction', 'Use concise language.' );
		$request->set_param( 'max_output_tokens', '2048' );
		$request->set_param( 'max_thinking_tokens', '512' );
		$request->set_param( 'temperature', '0.4' );
		$request->set_param( 'thinking_effort', 'low' );
		$request->set_param(
			'sources',
			"https://example.com/source\nPlain source text"
		);
		$request->set_param(
			'source_file_texts',
			array(
				array(
					'label' => 'notes.md',
					'value' => 'File note content',
				),
			)
		);

		$input = $this->invoke_private_method( 'build_stream_input', array( $request ) );

		$this->assertSame( 'page', $input['post_type'] );
		$this->assertSame( array( 'alpha', 'beta', 'gamma' ), $input['keywords'] );
		$this->assertCount( 3, $input['sources'] );
		$this->assertSame( 'url', $input['sources'][0]['type'] );
		$this->assertSame( 'https://example.com/source', $input['sources'][0]['value'] );
		$this->assertSame( 'text', $input['sources'][1]['type'] );
		$this->assertSame( 'File note content', $input['sources'][2]['value'] );
	}

	/**
	 * Test uploaded source parsing returns no sources when the file field is absent.
	 *
	 * @since 1.0.0
	 */
	public function test_uploaded_file_sources_empty_without_uploads(): void {
		unset( $_FILES['source_files'] );

		$this->assertSame( array(), $this->invoke_private_method( 'get_uploaded_file_sources' ) );
	}

	/**
	 * Invokes a private/protected experiment method.
	 *
	 * @since 1.0.0
	 *
	 * @param string $method_name Method name.
	 * @param array  $args        Method arguments.
	 * @return mixed Method return value.
	 */
	private function invoke_private_method( string $method_name, array $args = array() ) {
		$reflection = new \ReflectionClass( $this->experiment );
		$method     = $reflection->getMethod( $method_name );
		$method->setAccessible( true );

		return $method->invokeArgs( $this->experiment, $args );
	}
}
