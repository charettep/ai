<?php
/**
 * Integration tests for Content Generation advanced configuration.
 *
 * @package WordPress\AI\Tests\Integration\Includes\Abilities
 */

namespace WordPress\AI\Tests\Integration\Includes\Abilities;

use WP_UnitTestCase;
use WordPress\AI\Abilities\Content_Generation\Content_Generation;
use WordPress\AI\Abstracts\Abstract_Feature;

/**
 * Test experiment for Content Generation Ability tests.
 *
 * @since 1.0.0
 */
class Test_Content_Generation_Experiment extends Abstract_Feature {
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
			'label'       => 'Content Generation',
			'description' => 'Generates full post and page body content.',
		);
	}

	/**
	 * Registers the experiment.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		// No-op for testing.
	}
}

/**
 * Content Generation advanced configuration test case.
 *
 * @since 1.0.0
 */
class Content_GenerationTest extends WP_UnitTestCase {

	/**
	 * Content Generation ability instance.
	 *
	 * @var \WordPress\AI\Abilities\Content_Generation\Content_Generation
	 */
	private Content_Generation $ability;

	/**
	 * Set up test case.
	 *
	 * @since 1.0.0
	 */
	public function setUp(): void {
		parent::setUp();

		$experiment    = new Test_Content_Generation_Experiment();
		$this->ability = new Content_Generation(
			'ai/content-generation',
			array(
				'label'       => $experiment->get_label(),
				'description' => $experiment->get_description(),
			)
		);
	}

	/**
	 * Test that the advanced fields are exposed through the ability schema.
	 *
	 * @since 1.0.0
	 */
	public function test_input_schema_includes_advanced_configuration_fields(): void {
		$schema     = $this->invoke_private_method( 'input_schema' );
		$properties = $schema['properties'];

		$this->assertSame( 'string', $properties['language']['type'] );
		$this->assertSame( 'English', $properties['language']['default'] );
		$this->assertSame( 'string', $properties['system_instruction']['type'] );
		$this->assertSame( 'integer', $properties['max_output_tokens']['type'] );
		$this->assertSame( 0, $properties['max_output_tokens']['default'] );
		$this->assertSame( 'integer', $properties['max_thinking_tokens']['type'] );
		$this->assertSame( 0, $properties['max_thinking_tokens']['default'] );
		$this->assertSame( 'number', $properties['temperature']['type'] );
		$this->assertSame( 0.7, $properties['temperature']['default'] );
		$this->assertSame( array( 'none', 'low', 'medium', 'high' ), $properties['thinking_effort']['enum'] );
		$this->assertSame( 'medium', $properties['thinking_effort']['default'] );
		$this->assertSame( 'array', $properties['sources']['type'] );
		$this->assertSame( array( 'url', 'text' ), $properties['sources']['items']['properties']['type']['enum'] );
	}

	/**
	 * Test advanced input sanitization and normalization helpers.
	 *
	 * @since 1.0.0
	 */
	public function test_advanced_input_sanitization(): void {
		$this->assertSame( 'Spanish', $this->invoke_private_method( 'sanitize_language', array( ' Spanish ' ) ) );
		$this->assertSame( 'English', $this->invoke_private_method( 'sanitize_language', array( '' ) ) );
		$this->assertSame( 2.0, $this->invoke_private_method( 'sanitize_temperature', array( 9.5 ) ) );
		$this->assertSame( 0.0, $this->invoke_private_method( 'sanitize_temperature', array( -1 ) ) );
		$this->assertSame( 0.7, $this->invoke_private_method( 'sanitize_temperature', array( 'not-a-number' ) ) );
		$this->assertSame( 'high', $this->invoke_private_method( 'sanitize_thinking_effort', array( 'high' ) ) );
		$this->assertSame( 'medium', $this->invoke_private_method( 'sanitize_thinking_effort', array( 'invalid' ) ) );
	}

	/**
	 * Test source parsing from strings and structured arrays.
	 *
	 * @since 1.0.0
	 */
	public function test_sources_are_sanitized_as_urls_and_text(): void {
		$sources = $this->invoke_private_method(
			'sanitize_sources',
			array(
				array(
					array(
						'type'  => 'url',
						'value' => 'http://random-wpai-content-generation-8f31.local/research',
						'label' => 'Research',
					),
					array(
						'type'  => 'text',
						'value' => "  Source excerpt\nwith detail.  ",
						'label' => 'Excerpt',
					),
					array(
						'type'  => 'url',
						'value' => 'not-a-url',
						'label' => 'Invalid',
					),
				),
			)
		);

		$this->assertCount( 2, $sources );
		$this->assertSame( 'url', $sources[0]['type'] );
		$this->assertSame( 'http://random-wpai-content-generation-8f31.local/research', $sources[0]['value'] );
		$this->assertSame( 'Research', $sources[0]['label'] );
		$this->assertSame( 'text', $sources[1]['type'] );
		$this->assertSame( "Source excerpt\nwith detail.", $sources[1]['value'] );
	}

	/**
	 * Test the generated prompt includes every advanced configuration field.
	 *
	 * @since 1.0.0
	 */
	public function test_build_prompt_includes_advanced_configuration(): void {
		$prompt = $this->invoke_private_method(
			'build_prompt',
			array(
				array(
					'title'               => 'AI Strategy',
					'prompt'              => 'Cover implementation risks.',
					'keywords'            => array( 'automation', 'governance' ),
					'tone'                => 'technical',
					'target_length'       => 1200,
					'language'            => 'French',
					'system_instruction'  => '',
					'max_output_tokens'   => 4096,
					'max_thinking_tokens' => 1024,
					'temperature'         => 0.4,
					'thinking_effort'     => 'high',
					'sources'             => array(
						array(
							'type'  => 'url',
							'value' => 'http://random-wpai-content-generation-8f31.local/source',
							'label' => 'Primary',
						),
						array(
							'type'  => 'text',
							'value' => 'Internal research note.',
							'label' => 'Note',
						),
					),
					'post_type'           => 'post',
				),
			)
		);

		$this->assertStringContainsString( 'Title: AI Strategy', $prompt );
		$this->assertStringContainsString( 'Tone: technical.', $prompt );
		$this->assertStringContainsString( 'Language: French.', $prompt );
		$this->assertStringContainsString( 'Target length: about 1200 words.', $prompt );
		$this->assertStringContainsString( 'Target output token budget: about 4096 tokens.', $prompt );
		$this->assertStringContainsString( 'Target thinking token budget: about 1024 tokens.', $prompt );
		$this->assertStringContainsString( 'Thinking effort: high.', $prompt );
		$this->assertStringContainsString( '- Primary (url): http://random-wpai-content-generation-8f31.local/source', $prompt );
		$this->assertStringContainsString( '- Note (text): Internal research note.', $prompt );
	}

	/**
	 * Test default system instruction uses language and generation budgets.
	 *
	 * @since 1.0.0
	 */
	public function test_default_system_instruction_uses_language_and_budgets(): void {
		$instruction = $this->ability->get_system_instruction(
			'system-instruction.php',
			array(
				'post_type'           => 'page',
				'title'               => 'Market Guide',
				'tone'                => 'authoritative',
				'target_length'       => 1500,
				'language'            => 'German',
				'max_output_tokens'   => 6000,
				'max_thinking_tokens' => 1500,
				'thinking_effort'     => 'high',
			)
		);

		$this->assertStringContainsString( 'WordPress page in German', $instruction );
		$this->assertStringContainsString( 'Language: German', $instruction );
		$this->assertStringContainsString( 'Target output token usage: about 6000 tokens', $instruction );
		$this->assertStringContainsString( 'Target thinking token usage: about 1500 tokens', $instruction );
		$this->assertStringContainsString( 'Thinking effort: high', $instruction );
	}

	/**
	 * Test custom system instructions still pass through the shared system instruction filter.
	 *
	 * @since 1.0.0
	 */
	public function test_custom_system_instruction_uses_filter_path(): void {
		$filter = static function ( string $instruction, string $name ): string {
			return $instruction . "\nFiltered ability: " . $name;
		};

		add_filter( 'wpai_system_instruction', $filter, 10, 2 );

		$instruction = $this->invoke_private_method(
			'get_effective_system_instruction',
			array(
				array(
					'system_instruction' => 'Custom editorial system prompt.',
				),
			)
		);

		remove_filter( 'wpai_system_instruction', $filter, 10 );

		$this->assertStringContainsString( 'Custom editorial system prompt.', $instruction );
		$this->assertStringContainsString( 'Filtered ability: ai/content-generation', $instruction );
	}

	/**
	 * Invokes a private/protected ability method.
	 *
	 * @since 1.0.0
	 *
	 * @param string $method_name Method name.
	 * @param array  $args        Method arguments.
	 * @return mixed Method return value.
	 */
	private function invoke_private_method( string $method_name, array $args = array() ) {
		$reflection = new \ReflectionClass( $this->ability );
		$method     = $reflection->getMethod( $method_name );
		$method->setAccessible( true );

		return $method->invokeArgs( $this->ability, $args );
	}
}
