<?php

namespace Tests\Unit;

use App\Services\HtmlSanitizer;
use Tests\TestCase;

final class HtmlSanitizerTest extends TestCase
{
    private function sanitizer(): HtmlSanitizer
    {
        return app(HtmlSanitizer::class);
    }

    public function test_scripts_and_event_handlers_are_removed(): void
    {
        $cleaned = $this->sanitizer()->clean('<p>Hi</p><script>alert(1)</script><img src="x" onerror="alert(2)">');

        $this->assertStringNotContainsString('<script', $cleaned);
        $this->assertStringNotContainsString('alert(1)', $cleaned);
        $this->assertStringNotContainsString('onerror', $cleaned);
        $this->assertStringContainsString('<p>Hi</p>', $cleaned);
    }

    public function test_allowed_formatting_tags_survive(): void
    {
        $html = '<p>Hello <strong>world</strong></p><ul><li>One</li><li>Two</li></ul>'
            .'<a href="https://example.com" target="_blank" rel="noopener">Link</a>';

        $cleaned = $this->sanitizer()->clean($html);

        $this->assertStringContainsString('<strong>world</strong>', $cleaned);
        $this->assertStringContainsString('<ul>', $cleaned);
        $this->assertStringContainsString('<li>One</li>', $cleaned);
        $this->assertStringContainsString('href="https://example.com"', $cleaned);
    }

    public function test_to_text_strips_tags_and_collapses_whitespace(): void
    {
        $text = $this->sanitizer()->toText('<p>Hello <strong>world</strong></p><p>Second   line</p>');

        $this->assertSame('Hello world Second line', $text);
    }
}
