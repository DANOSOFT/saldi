<?php
// tests/characterization/support/LegacyPhpMailerStandIn.php
//
// A stand-in for the legacy global PHPMailer class (../phpmailer/class.phpmailer.php,
// not in the repository) for child runners. Loaded before a page that loads the
// legacy file only when the class is not there yet, it takes the page's mail
// and sends nothing: Send() records the mail in PHPMailer::$sent and answers
// that it was sent, so the page carries on as after a real mail.
//
// Only what the pages that use it set is here: mysale/mysale.php ("Glemt kode").
//
// History:
// 20261214 CL/MMR Created for MySaleForgotCodeTest (MB-210).

final class PHPMailer
{
    /** @var list<array{to:list<string>, subject:string, body:string}> every mail Send() took, in order */
    public static array $sent = [];

    public string $Host = '';
    public bool $SMTPAuth = false;
    public string $From = '';
    public string $FromName = '';
    public string $CharSet = '';
    public string $Subject = '';
    public string $Body = '';

    /** @var list<string> the addresses AddAddress() was given */
    private array $to = [];

    /**
     * The legacy class's "send via SMTP"; here nothing is sent at all.
     *
     * @return void
     */
    public function IsSMTP(): void
    {
    }

    /**
     * @param string $address a recipient
     * @param string $name the recipient's name (not kept)
     * @return bool always true
     */
    public function AddAddress(string $address, string $name = ''): bool
    {
        $this->to[] = $address;
        return true;
    }

    /**
     * Records the mail instead of sending it.
     *
     * @return bool always true, as for a mail sent
     */
    public function Send(): bool
    {
        self::$sent[] = ['to' => $this->to, 'subject' => $this->Subject, 'body' => $this->Body];
        return true;
    }
}
