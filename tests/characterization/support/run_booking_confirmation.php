<?php
// 20261219 CDX/ASR Exercise the confirmation endpoint with a mail transport double; never contact SMTP in this test.

namespace PHPMailer\PHPMailer {
    #[\AllowDynamicProperties]
    final class PHPMailer
    {
        public const CHARSET_UTF8 = 'UTF-8';

        /** @return void */
        public function __construct(...$arguments) {}

        /** @return bool */
        public function __call(string $method, array $arguments): bool
        {
            return true;
        }
    }

    final class SMTP
    {
        public const DEBUG_OFF = 0;
    }
}

namespace {
    if (!in_array($argv[1] ?? '', ['remoteBooking/sendMail.php', 'mysale/sendMail.php'], true)) {
        throw new \RuntimeException('Only booking confirmation scripts use this transport double');
    }
    require __DIR__ . '/run_public_booking_api.php';
}
