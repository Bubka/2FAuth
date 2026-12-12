<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Tests\FeatureTestCase;

class MailTransportConfigTest extends FeatureTestCase
{
    /**
     * Builds the smtp transport from config/mail.php evaluated with the given env values (null = unset).
     */
    private function buildSmtpTransport(?string $scheme, ?string $encryption, int $port = 587, ?string $requireTls = null): EsmtpTransport
    {
        $vars = ['MAIL_SCHEME' => $scheme, 'MAIL_ENCRYPTION' => $encryption, 'MAIL_REQUIRE_TLS' => $requireTls];
        $previous = array_map(fn (string $name) => [$_ENV[$name] ?? null, $_SERVER[$name] ?? null, getenv($name)], array_combine(array_keys($vars), array_keys($vars)));

        foreach ($vars as $name => $value) {
            $this->setEnv($name, $value, $value, $value);
        }

        try {
            $smtpConfig = (require config_path('mail.php'))['mailers']['smtp'];
        } finally {
            foreach ($previous as $name => $values) {
                $this->setEnv($name, ...$values);
            }
        }

        config(['mail.mailers.smtp' => array_merge($smtpConfig, ['host' => 'smtp.example.test', 'port' => $port])]);
        Mail::purge('smtp');

        return Mail::mailer('smtp')->getSymfonyTransport();
    }

    /**
     * The dotenv repository is immutable, so every source env() reads from is set directly.
     */
    private function setEnv(string $name, ?string $env, ?string $server, string|false|null $putenv): void
    {
        if ($env === null) {
            unset($_ENV[$name]);
        } else {
            $_ENV[$name] = $env;
        }

        if ($server === null) {
            unset($_SERVER[$name]);
        } else {
            $_SERVER[$name] = $server;
        }

        in_array($putenv, [null, false], true) ? putenv($name) : putenv($name . '=' . $putenv);
    }

    #[Test]
    #[DataProvider('tlsEncryptionProvider')]
    public function test_legacy_tls_encryption_makes_starttls_mandatory(?string $encryption)
    {
        $transport = $this->buildSmtpTransport(null, $encryption);

        $this->assertTrue($transport->isTlsRequired());
    }

    public static function tlsEncryptionProvider() : array
    {
        return [
            'TLS' => ['TLS'],
            'tls' => ['tls'],
            'STARTTLS' => ['STARTTLS'],
            'unset (default)' => [null],
        ];
    }

    #[Test]
    #[DataProvider('noEnforcementProvider')]
    public function test_legacy_disabled_encryption_does_not_enforce_tls(string $encryption)
    {
        $transport = $this->buildSmtpTransport(null, $encryption);

        $this->assertFalse($transport->isTlsRequired());
    }

    public static function noEnforcementProvider() : array
    {
        return [
            'null' => ['null'],
            'empty' => [''],
        ];
    }

    #[Test]
    public function test_legacy_ssl_encryption_uses_implicit_tls_whatever_the_port()
    {
        $transport = $this->buildSmtpTransport(null, 'SSL', 2465);

        $this->assertTrue($transport->getStream()->isTLS());
    }

    #[Test]
    public function test_mail_scheme_smtps_uses_implicit_tls_and_ignores_mail_encryption()
    {
        $transport = $this->buildSmtpTransport('smtps', 'null', 2465);

        $this->assertTrue($transport->getStream()->isTLS());
    }

    #[Test]
    public function test_mail_scheme_smtp_takes_precedence_over_mail_encryption()
    {
        $transport = $this->buildSmtpTransport('smtp', 'SSL', 587);

        $this->assertFalse($transport->getStream()->isTLS());
        $this->assertFalse($transport->isTlsRequired());
    }

    #[Test]
    public function test_null_mail_scheme_falls_back_to_mail_encryption()
    {
        $transport = $this->buildSmtpTransport('null', 'TLS');

        $this->assertTrue($transport->isTlsRequired());
    }

    #[Test]
    #[DataProvider('requireTlsProvider')]
    public function test_mail_require_tls_takes_precedence_over_scheme_and_encryption(?string $scheme, ?string $encryption, string $requireTls, bool $expected)
    {
        $transport = $this->buildSmtpTransport($scheme, $encryption, 587, $requireTls);

        $this->assertSame($expected, $transport->isTlsRequired());
    }

    public static function requireTlsProvider() : array
    {
        return [
            'enforced with smtp scheme' => ['smtp', null, 'true', true],
            'enforced over disabled encryption' => [null, 'null', 'true', true],
            'disabled over legacy TLS' => [null, 'TLS', 'false', false],
            'enforced with scheme and ignored encryption' => ['smtp', 'null', '1', true],
        ];
    }

    #[Test]
    public function test_empty_mail_require_tls_is_ignored()
    {
        $transport = $this->buildSmtpTransport(null, 'TLS', 587, '');

        $this->assertTrue($transport->isTlsRequired());
    }
}
