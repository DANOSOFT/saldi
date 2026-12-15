<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/driftsbesked.php';

final class DriftsbeskedTest extends TestCase
{
    public function testMissingOrBlankNoticeProducesNoPopup(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'saldi-notice-');
        try {
            file_put_contents($path, "  \n\n ");
            $this->assertSame('', driftsbeskedText($path));
        } finally {
            unlink($path);
        }
        $this->assertSame('', driftsbeskedText($path));
        $this->assertSame('', driftsbeskedHtml(''));
    }

    public function testNoticeKeepsUtf8AndEscapesHtml(): void
    {
        $example = driftsbeskedText(__DIR__ . '/../../doc/driftsbesked-eksempel.txt');
        $html = driftsbeskedHtml($example);
        $this->assertStringContainsString('Driftsforstyrrelse: bilag kan ikke vises lige nu', $html);
        $this->assertStringContainsString('Ingen bilag eller data er gået tabt', $html);
        $escaped = driftsbeskedHtml("Drift\nx & <b>y</b>");
        $this->assertStringContainsString('x &amp; &lt;b&gt;y&lt;/b&gt;', $escaped);
        $this->assertMatchesRegularExpression('/saldi_driftsbesked_[0-9a-f]{12}/', $html);
        $this->assertNotSame(driftsbeskedHtml('a'), driftsbeskedHtml('b'));
    }

    public function testNoticeIsCappedAtTwoThousandCharacters(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'saldi-notice-');
        try {
            file_put_contents($path, str_repeat('æ', 5000));
            $this->assertSame(2000, mb_strlen(driftsbeskedText($path)));
        } finally {
            unlink($path);
        }
    }
}
