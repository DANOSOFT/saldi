<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/settings/components.php';

/**
 * Finans › Bilagsopbevaring: the FTP server, user and folders are refused with a line break or another
 * control character, because ncftp reads its commands line by line (SST-1052).
 */
final class settingsNoControlChars extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private function ftpServerDef(): array
    {
        return array('type' => 'text', 'validate' => array('no_control_chars'), 'maxlength' => 0, 'ensure_suffix' => '/');
    }

    public function testValidValuesAreSavedAsBefore(): void
    {
        $this->assertSame(array('raw' => 'ftp.example.test/', 'error' => null), st_posted_to_raw($this->ftpServerDef(), 'ftp.example.test', array()));
        $this->assertSame(array('raw' => 'ftp.example.test/', 'error' => null), st_posted_to_raw($this->ftpServerDef(), ' ftp.example.test/ ', array()));
        $this->assertSame(array('raw' => '', 'error' => null), st_posted_to_raw($this->ftpServerDef(), '', array()));
    }

    /**
     * @return array<string, mixed>
     */
    private function ftpPasswordDef(): array
    {
        return array('type' => 'secret', 'validate' => array('no_control_chars'), 'maxlength' => 0, 'ensure_suffix' => '',
            'storage' => array('grupper', 'bilag', 1, 'box3', 'urlencode'));
    }

    /**
     * @return list<string>
     */
    private function valuesWithControlCharacters(string $base): array
    {
        $values = array();
        foreach (array("\n", "\r", "\t", "\0", "\x7f") as $char) {
            $values[] = $char . $base;
            $values[] = substr($base, 0, 2) . $char . substr($base, 2);
            $values[] = $base . $char;
        }
        $values[] = "\n";
        return $values;
    }

    public function testControlCharactersAreRefusedAnywhereInTheValue(): void
    {
        foreach ($this->valuesWithControlCharacters('ftp.example.test') as $value) {
            $this->assertSame(5211, st_posted_to_raw($this->ftpServerDef(), $value, array())['error'], json_encode($value));
            $this->assertTrue(st_refuses_control_chars($this->ftpServerDef(), $value), json_encode($value));
        }
        foreach ($this->valuesWithControlCharacters('kode') as $value) {
            $this->assertSame(5211, st_posted_to_raw($this->ftpPasswordDef(), $value, array())['error'], json_encode($value));
            $this->assertTrue(st_refuses_control_chars($this->ftpPasswordDef(), $value), json_encode($value));
        }
    }

    public function testValidPasswordsAreStoredUrlEncodedAsBefore(): void
    {
        $this->assertSame(array('raw' => 'ny+kode%21', 'error' => null), st_posted_to_raw($this->ftpPasswordDef(), 'ny kode!', array()));
        $this->assertFalse(st_refuses_control_chars($this->ftpPasswordDef(), ''));
        $this->assertFalse(st_refuses_control_chars($this->ftpPasswordDef(), '   '));
    }

    /**
     * settings_section_save() keeps the stored secret for an empty field, but must not skip a field that is only a
     * control character, and must show 5211 even when the rest of the value equals the stored one.
     */
    public function testSectionSaveDoesNotSkipOrHideTheRefusal(): void
    {
        $source = (string) file_get_contents(__DIR__ . '/../../systemdata/settingsSection.php');
        $this->assertStringContainsString("if (\$def['type'] === 'secret' && trim(\$posted[\$key]) === '' && !st_refuses_control_chars(\$def, \$posted[\$key])) {", $source);
        $this->assertStringContainsString("|| st_refuses_control_chars(\$def, \$posted[\$key])) {", $source);
    }

    public function testFolderFieldsAlsoRefuseSemicolonButKeepOtherCharacters(): void
    {
        $folder = array('type' => 'text', 'validate' => array('ftp_folder'), 'maxlength' => 0, 'ensure_suffix' => '');
        $this->assertSame(5211, st_posted_to_raw($folder, 'bilag;x', array())['error']);
        $this->assertSame(5211, st_posted_to_raw($folder, "bilag\nx", array())['error']);
        foreach (array('bilag', 'Arkiv+2026', 'Salg & Marketing', 'Bilag 2026', 'a!b') as $value) {
            $this->assertSame(array('raw' => $value, 'error' => null), st_posted_to_raw($folder, $value, array()), $value);
        }
        // The server and the user travel in the URL argument, where ";" is ordinary text.
        $this->assertNull(st_posted_to_raw($this->ftpServerDef(), 'ftp.example.test;x', array())['error']);
    }

    public function testOtherTextFieldsAreNotChecked(): void
    {
        $def = array('type' => 'text', 'validate' => null, 'maxlength' => 0, 'ensure_suffix' => '');
        $this->assertNull(st_posted_to_raw($def, "a\nb", array())['error']);
    }

    public function testTheFtpFieldsUseTheCheck(): void
    {
        $source = (string) file_get_contents(__DIR__ . '/../../systemdata/settingsDefinitions.php');
        foreach (array('ftp_server' => array('box1', 'no_control_chars'), 'ftp_user' => array('box2', 'no_control_chars'), 'ftp_password' => array('box3', 'no_control_chars'),
            'ftp_folder_vouchers' => array('box4', 'ftp_folder'), 'ftp_folder_documents' => array('box5', 'ftp_folder')) as $key => list($box, $rule)) {
            $this->assertMatchesRegularExpression(
                "/'finance\\.document_storage\\.$key' => array\\(.*?'$box', '(raw|urlencode)'.*?'validate' => array\\('$rule'\\)/s",
                $source,
                $key
            );
        }
    }
}
