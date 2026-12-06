<?php
// 20261206 CDX/ASR Capture mail attachments in memory; no mail or network transport exists in this double.

namespace PHPMailer\PHPMailer;

#[\AllowDynamicProperties]
final class PHPMailer
{
    public static int $messages = 0;
    public static array $attachments = [];

    /** Validate and capture the actual attachment bytes passed by send_mails(). */
    public function AddAttachment(string $path, string $name, string $encoding = 'base64', string $type = ''): void
    {
        self::$attachments[] = ['name'=>$name, 'contents'=>file_get_contents($path)];
    }

    /** Count a message without connecting to any mail server. */
    public function Send(): bool
    {
        self::$messages++;
        return true;
    }

    /** Accept address and formatting calls without transport side effects. */
    public function __call(string $name, array $arguments): void
    {
    }
}
