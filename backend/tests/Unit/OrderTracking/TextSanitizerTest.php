<?php

namespace Tests\Unit\OrderTracking;

use App\Modules\OrderTracking\Services\TextSanitizer;
use PHPUnit\Framework\TestCase;

class TextSanitizerTest extends TestCase
{
    private TextSanitizer $sanitizer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sanitizer = new TextSanitizer();
    }

    public function test_it_removes_zero_width_characters(): void
    {
        $this->assertSame(
            'Deal won',
            $this->sanitizer->sanitize("D\u{200B}e\u{200C}a\u{200D}l\u{2060}\u{FEFF} won")
        );
    }

    public function test_it_removes_non_breaking_spaces_and_collapses_whitespace(): void
    {
        $this->assertSame(
            'Deal won',
            $this->sanitizer->sanitize("\u{00A0}  Deal\u{00A0}\t\n won  ")
        );
    }

    public function test_it_trims_and_collapses_whitespace(): void
    {
        $this->assertSame(
            'Lead #1999',
            $this->sanitizer->sanitize(" \r\n Lead   #1999\t ")
        );
    }

    public function test_it_compares_text_case_insensitively_after_sanitizing(): void
    {
        $this->assertTrue(
            $this->sanitizer->equals("  Deal\u{200B} Won  ", "deal\u{00A0}won")
        );
        $this->assertFalse(
            $this->sanitizer->equals('Deal won', 'Deal lost')
        );
    }

    public function test_empty_string_returns_empty_string(): void
    {
        $this->assertSame('', $this->sanitizer->sanitize(''));
    }

    public function test_string_with_only_zero_width_characters_and_spaces_returns_empty_string(): void
    {
        $this->assertSame(
            '',
            $this->sanitizer->sanitize(" \u{200B}\u{200C}\u{200D}\u{2060}\u{FEFF} ")
        );
    }

    public function test_it_compares_accented_text_case_insensitively(): void
    {
        $this->assertTrue(
            $this->sanitizer->equals('Peña', 'PEÑA')
        );
    }

    public function test_it_collapses_a_narrow_no_break_space_to_a_normal_space(): void
    {
        $this->assertSame(
            'Deal won',
            $this->sanitizer->sanitize("Deal\u{202F}won")
        );
    }
}
