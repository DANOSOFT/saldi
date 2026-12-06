<?php
// 20261206 CDX/ASR Capture mail attachments in memory; no mail or network transport exists in this double.
// 20261206 CDX/ASR Simulate an unacknowledged SMTP message and capture recipient normalization.

namespace PHPMailer\PHPMailer;

#[\AllowDynamicProperties]
final class PHPMailer
{
    public static int $messages = 0;
    public static array $attachments = [];
    public static array $addresses = [];
    public static bool $failNext = false;
    public string $ErrorInfo = 'Fixture SMTP acknowledgement lost';

    /** Validate and capture the actual attachment bytes passed by send_mails(). */
    public function AddAttachment(string $path, string $name, string $encoding = 'base64', string $type = ''): void
    {
        self::$attachments[] = ['name'=>$name, 'contents'=>file_get_contents($path)];
    }

    /** Count a message without connecting to any mail server. */
    public function Send(): bool
    {
        self::$messages++;
        $success = !self::$failNext;
        self::$failNext = false;
        return $success;
    }

    /** Accept address and formatting calls without transport side effects. */
    public function __call(string $name, array $arguments): void
    {
        if (in_array(strtolower($name), ['addaddress','addcc'], true)) {
            self::$addresses[] = $arguments[0];
        }
    }
}
