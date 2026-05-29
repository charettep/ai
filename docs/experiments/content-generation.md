# Content Generation

## Summary

The Content Generation experiment adds wp-admin screens for generating draft posts and pages from a title, brief, keywords, tone, and advanced model configuration. It registers the `ai/content-generation` ability so the same behavior can be invoked through the Abilities API.

The experiment creates drafts only. Generated content is opened in the block editor for review before publication.

## Admin Screens

When the experiment is enabled, it adds:

- Posts > Generate Post
- Pages > Generate Page

Both screens use the same server-rendered form and support:

- Title
- Brief
- Keywords
- Tone
- Target length in words
- Output language
- Editable system instructions
- Source URLs or short text snippets
- Text-like source file uploads
- Target output token budget
- Target thinking token budget
- Temperature
- Thinking effort

## Ability Input

The `ai/content-generation` ability accepts:

- `title`: Post or page title.
- `prompt`: Brief describing what to generate.
- `keywords`: Focus keyword list.
- `tone`: One of `professional`, `casual`, `friendly`, `authoritative`, or `technical`.
- `target_length`: Approximate target length in words.
- `post_type`: `post` or `page`.
- `language`: Output language. Defaults to `English`.
- `system_instruction`: Optional per-run system instruction override.
- `max_output_tokens`: Optional output token budget. When the active WordPress AI Client supports `using_max_tokens()`, this is passed to the prompt builder.
- `max_thinking_tokens`: Optional reasoning budget guidance for compatible reasoning models.
- `temperature`: Generation temperature from `0.0` to `2.0`.
- `thinking_effort`: One of `none`, `low`, `medium`, or `high`.
- `sources`: Optional source list. Each source is an object with `type`, `value`, and optional `label`; supported source types are `url` and `text`.

## Prompt Behavior

The default system instruction is language-aware and budget-aware. It asks for WordPress-compatible HTML that the block editor can ingest safely, avoids duplicating the post title as an `<h1>`, and keeps generated content ready for editorial review.

If `system_instruction` is provided, it replaces the default instruction for that generation. Site editorial guidelines and the `wpai_system_instruction` filter are still applied so custom instructions remain consistent with the shared ability pipeline.

Source URLs and text snippets are included as prompt context. Uploaded files from the admin form are read during the request and converted into source text entries; they are not stored or exposed as arbitrary local file paths through the ability schema.

## Source Uploads

The admin form accepts text-like source uploads up to 1 MB per file. Supported extensions and MIME types include:

- `txt`
- `md` and `markdown`
- `csv`
- `json`
- `xml`
- `html` and `htm`
- `text/*`
- `application/json`
- `application/xml`

Unsupported file types are ignored.

## Validation

Focused coverage lives in:

- `tests/Integration/Includes/Abilities/Content_GenerationTest.php`
- `tests/Integration/Includes/Experiments/Content_Generation/Content_GenerationTest.php`

The tests cover schema exposure, sanitization, prompt construction, system instruction customization, rendered admin controls, source parsing, and source file type validation.
