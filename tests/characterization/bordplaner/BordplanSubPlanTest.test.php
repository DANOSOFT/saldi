<?php
// 20261217 CL/SZ MB-202 ?bordplan= on the table plan loads a sub-plan from the bordplaner folder and nothing else.

declare(strict_types=1);

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

/**
 * The POS table plan (bordplaner/bordplan.php) can show a sub-plan ("underborde") named in
 * ?bordplan=. Only a bordplan_*.php file in the bordplaner folder may be loaded; any other value
 * falls back to the tenant's normal plan.
 */
final class BordplanSubPlanTest extends CharacterizationTestCase
{
    private const FOLDER = __DIR__ . '/../../../bordplaner';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::rows("DELETE FROM grupper WHERE art='POS' AND kodenr='2'");
        self::rows("INSERT INTO grupper (art,kodenr,fiscal_year,box7) VALUES ('POS','2',$1,$2)",
            [self::$regnaar, "Bord A\tBord B"]);
    }

    /** @return string The page's HTML. */
    private function page(array $get): string
    {
        $output = (string)tempnam(sys_get_temp_dir(), 'bordplan-');
        try {
            $result = CharacterizationEnv::runChild(
                __DIR__ . '/../support/run_bordplan_page.php',
                [CharacterizationEnv::sessionId(), json_encode(['get' => $get], JSON_THROW_ON_ERROR), $output]
            );
            self::assertSame(0, $result['exit'], $result['stderr']);
            return (string)file_get_contents($output);
        } finally {
            unlink($output);
        }
    }

    public function testFileOutsideTheFolderIsNotLoaded(): void
    {
        $marker = 'MB202-OUTSIDE-' . bin2hex(random_bytes(4));
        $file = (string)tempnam(sys_get_temp_dir(), 'mb202-');
        file_put_contents($file, $marker);
        try {
            foreach ([$file, '../AGENTS.md', 'style.css'] as $value) {
                $html = $this->page(['bordplan' => $value]);
                self::assertStringNotContainsString($marker, $html, $value);
                self::assertStringNotContainsString('Agent Instructions', $html, $value);
                self::assertStringContainsString('value="Bord A"', $html, "$value: the normal plan is shown instead");
            }
        } finally {
            unlink($file);
        }
    }

    public function testSubPlanInTheFolderIsLoaded(): void
    {
        $name = 'bordplan_mb202test' . bin2hex(random_bytes(4)) . '.php';
        $marker = 'MB202-SUBPLAN-' . bin2hex(random_bytes(4));
        file_put_contents(self::FOLDER . '/' . $name, "<?php\nprint '$marker';\n");
        try {
            $html = $this->page(['bordplan' => $name]);
            self::assertStringContainsString($marker, $html);
            self::assertStringNotContainsString('value="Bord A"', $html, 'the sub-plan replaces the normal plan');
        } finally {
            unlink(self::FOLDER . '/' . $name);
        }
    }
}
