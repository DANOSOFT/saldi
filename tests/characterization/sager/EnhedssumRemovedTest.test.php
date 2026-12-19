<?php
// 20261218 CL/MMR SST-957 sager/enhedssum.php is deleted and nothing points at it.

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * sager/enhedssum.php answered HTTP 500 on PHP 8 (enhedssum.php?id=<wage slip> stopped right after <body>), and no
 * page, include or script used it: sager/beregn_loen.php has its own enhedssum() for the wage calculation. The dead
 * file was deleted instead of being repaired (SST-957).
 */
final class EnhedssumRemovedTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    public function testThePageIsGone(): void
    {
        $this->assertFileDoesNotExist(self::ROOT . '/sager/enhedssum.php');
    }

    /**
     * No PHP or JavaScript code (PHP comments aside) links, redirects to or includes the page. The protected update file
     * includes/betweenUpdates2.php is skipped without being read.
     */
    public function testNoCodePointsAtEnhedssum(): void
    {
        $skip = array('.git', 'vendor', 'node_modules', 'tests', 'temp', 'bilag', 'documents', 'owncloud');
        $found = array();
        $files = new RecursiveIteratorIterator(
            new RecursiveCallbackFilterIterator(
                new RecursiveDirectoryIterator(self::ROOT, FilesystemIterator::SKIP_DOTS),
                static function (SplFileInfo $file, string $key, RecursiveDirectoryIterator $it) use ($skip): bool {
                    if ($it->hasChildren()) {
                        return !in_array($file->getFilename(), $skip, true) && !$file->isLink();
                    }
                    return in_array($file->getExtension(), array('php', 'js'), true);
                }
            )
        );
        foreach ($files as $file) {
            $relative = substr($file->getPathname(), strlen(self::ROOT) + 1);
            if ($relative === 'includes/betweenUpdates2.php') {
                continue; // protected update file, never opened (doc/ai/feedback_protected_update_files.md)
            }
            $source = (string) file_get_contents($file->getPathname());
            if (stripos($source, 'enhedssum.php') === false) {
                continue;
            }
            if ($file->getExtension() === 'js') {
                $found[] = $relative;
                continue;
            }
            foreach (token_get_all($source) as $token) {
                if (is_array($token) && in_array($token[0], array(T_COMMENT, T_DOC_COMMENT), true)) {
                    continue;
                }
                $text = is_array($token) ? $token[1] : $token;
                if (stripos($text, 'enhedssum.php') !== false) {
                    $found[] = $relative;
                    break;
                }
            }
        }
        $this->assertSame(array(), $found, 'files that still point at enhedssum.php');
    }
}
