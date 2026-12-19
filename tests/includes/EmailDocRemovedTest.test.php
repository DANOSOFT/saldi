<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * emailDoc.php put the file name from the address (archivefile) straight into system() and exec()
 * calls (rm, mv, cp, mogrify, convert), so a logged-in user could run shell commands as the web
 * server. No page linked to it any more and the copy under includes/ could not even load its own
 * includes, so both copies were deleted instead of being repaired (SD-662).
 */
final class EmailDocRemovedTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    public function testBothCopiesAreGone(): void
    {
        $this->assertFileDoesNotExist(self::ROOT . '/docsIncludes/emailDoc.php');
        $this->assertFileDoesNotExist(self::ROOT . '/includes/docsIncludes/emailDoc.php');
    }

    /**
     * No PHP code (comments aside) links, redirects to or includes the page again.
     */
    public function testNoCodePointsAtEmailDoc(): void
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
                    return $file->getExtension() === 'php';
                }
            )
        );
        foreach ($files as $file) {
            $source = (string) file_get_contents($file->getPathname());
            if (stripos($source, 'emaildoc.php') === false) {
                continue;
            }
            foreach (token_get_all($source) as $token) {
                if (is_array($token) && in_array($token[0], array(T_COMMENT, T_DOC_COMMENT), true)) {
                    continue;
                }
                $text = is_array($token) ? $token[1] : $token;
                if (stripos($text, 'emaildoc.php') !== false) {
                    $found[] = substr($file->getPathname(), strlen(self::ROOT) + 1);
                    break;
                }
            }
        }
        $this->assertSame(array(), $found);
    }
}
