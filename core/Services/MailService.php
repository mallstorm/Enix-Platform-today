<?php
/**
 * Enix Platform - service for transactional mail delivery.
 */

namespace Enix\Services;

use RuntimeException;

class MailService
{
    private array $config;

    public function __construct(array $config = [])
    {
        $this->config = array_merge([
            'mail_driver' => 'mail',
            'mail_host' => '',
            'mail_port' => 25,
            'mail_encryption' => 'none',
            'mail_username' => '',
            'mail_password' => '',
            'mail_from_email' => '',
            'mail_from_name' => '',
            'mail_reply_to' => '',
            'mail_admin_bcc' => '',
            'site_title' => 'Enix Platform',
            'site_url' => '',
        ], $config);
    }

    /**
     * @param array<string,mixed> $message
     * @return array{success:bool,error:string}
     */
    public function send(array $message): array
    {
        $to = $this->normalizeAddress($message['to'] ?? '');
        if ($to === '') {
            return ['success' => false, 'error' => 'Recipient email is required.'];
        }

        $subject = trim((string)($message['subject'] ?? ''));
        if ($subject === '') {
            return ['success' => false, 'error' => 'Email subject is required.'];
        }

        $body = (string)($message['body'] ?? '');
        $isHtml = !empty($message['is_html']);

        $driver = strtolower(trim((string)($this->config['mail_driver'] ?? 'mail')));
        try {
            if ($driver === 'smtp') {
                $this->sendViaSmtp($to, $subject, $body, $isHtml, $message);
            } else {
                $this->sendViaPhpMail($to, $subject, $body, $isHtml, $message);
            }

            $this->log('info', 'Mail sent', ['to' => $to, 'driver' => $driver, 'subject' => $subject]);
            return ['success' => true, 'error' => ''];
        } catch (\Throwable $e) {
            $this->log('error', 'Mail send failed', [
                'to' => $to,
                'driver' => $driver,
                'subject' => $subject,
                'error' => $e->getMessage(),
            ]);
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * @param array<string,mixed> $message
     */
    private function sendViaPhpMail(string $to, string $subject, string $body, bool $isHtml, array $message): void
    {
        if (!function_exists('mail')) {
            throw new RuntimeException('mail() is unavailable on this server.');
        }

        $headers = $this->buildHeaders($to, $isHtml, $message);
        $encodedSubject = $this->encodeHeader($subject);
        $success = @mail($to, $encodedSubject, $body, implode("\r\n", $headers));
        if (!$success) {
            throw new RuntimeException('mail() returned false.');
        }
    }

    /**
     * @param array<string,mixed> $message
     */
    private function sendViaSmtp(string $to, string $subject, string $body, bool $isHtml, array $message): void
    {
        $host = trim((string)($this->config['mail_host'] ?? ''));
        $port = (int)($this->config['mail_port'] ?? 25);
        $encryption = strtolower(trim((string)($this->config['mail_encryption'] ?? 'none')));
        $username = trim((string)($this->config['mail_username'] ?? ''));
        $password = (string)($this->config['mail_password'] ?? '');

        if ($host === '') {
            throw new RuntimeException('SMTP host is not configured.');
        }

        $remoteHost = $encryption === 'ssl' ? 'ssl://' . $host : $host;
        $errno = 0;
        $errstr = '';
        $socket = @stream_socket_client($remoteHost . ':' . $port, $errno, $errstr, 20, STREAM_CLIENT_CONNECT);
        if (!is_resource($socket)) {
            throw new RuntimeException('SMTP connection failed: ' . ($errstr !== '' ? $errstr : ('#' . $errno)));
        }

        stream_set_timeout($socket, 20);

        try {
            $this->expectCode($socket, [220]);
            $helloHost = parse_url((string)($this->config['site_url'] ?? ''), PHP_URL_HOST) ?: 'localhost';
            $this->writeLine($socket, 'EHLO ' . $helloHost);
            $this->expectCode($socket, [250], true);

            if (in_array($encryption, ['tls', 'starttls'], true)) {
                $this->writeLine($socket, 'STARTTLS');
                $this->expectCode($socket, [220]);
                if (!@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new RuntimeException('STARTTLS negotiation failed.');
                }
                $this->writeLine($socket, 'EHLO ' . $helloHost);
                $this->expectCode($socket, [250], true);
            }

            if ($username !== '') {
                $this->writeLine($socket, 'AUTH LOGIN');
                $this->expectCode($socket, [334]);
                $this->writeLine($socket, base64_encode($username));
                $this->expectCode($socket, [334]);
                $this->writeLine($socket, base64_encode($password));
                $this->expectCode($socket, [235]);
            }

            $fromEmail = $this->resolveFromEmail();
            $this->writeLine($socket, 'MAIL FROM:<' . $fromEmail . '>');
            $this->expectCode($socket, [250]);
            $this->writeLine($socket, 'RCPT TO:<' . $to . '>');
            $this->expectCode($socket, [250, 251]);

            $bcc = $this->normalizeAddress($this->config['mail_admin_bcc'] ?? '');
            if ($bcc !== '' && strcasecmp($bcc, $to) !== 0) {
                $this->writeLine($socket, 'RCPT TO:<' . $bcc . '>');
                $this->expectCode($socket, [250, 251]);
            }

            $this->writeLine($socket, 'DATA');
            $this->expectCode($socket, [354]);

            $headers = $this->buildHeaders($to, $isHtml, $message, true);
            $payload = implode("\r\n", $headers) . "\r\n\r\n" . $this->normalizeBodyForSmtp($body);
            fwrite($socket, $payload . "\r\n.\r\n");
            $this->expectCode($socket, [250]);

            $this->writeLine($socket, 'QUIT');
            $this->expectCode($socket, [221]);
        } finally {
            fclose($socket);
        }
    }

    /**
     * @param array<string,mixed> $message
     * @return array<int,string>
     */
    private function buildHeaders(string $to, bool $isHtml, array $message, bool $includeSubject = false): array
    {
        $fromEmail = $this->resolveFromEmail();
        $fromName = trim((string)($this->config['mail_from_name'] ?? $this->config['site_title'] ?? 'Enix Platform'));
        $replyTo = $this->normalizeAddress($message['reply_to'] ?? ($this->config['mail_reply_to'] ?? ''));
        $bcc = $this->normalizeAddress($message['bcc'] ?? ($this->config['mail_admin_bcc'] ?? ''));
        $headers = [
            'MIME-Version: 1.0',
            'Date: ' . date(DATE_RFC2822),
            'From: ' . $this->formatAddress($fromEmail, $fromName),
            'To: ' . $to,
            'Content-Type: ' . ($isHtml ? 'text/html' : 'text/plain') . '; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
        ];

        if ($includeSubject) {
            $headers[] = 'Subject: ' . $this->encodeHeader((string)($message['subject'] ?? ''));
        }

        if ($replyTo !== '') {
            $headers[] = 'Reply-To: ' . $replyTo;
        }
        if ($bcc !== '') {
            $headers[] = 'Bcc: ' . $bcc;
        }

        return $headers;
    }

    private function resolveFromEmail(): string
    {
        $fromEmail = $this->normalizeAddress($this->config['mail_from_email'] ?? '');
        if ($fromEmail !== '') {
            return $fromEmail;
        }

        $host = parse_url((string)($this->config['site_url'] ?? ''), PHP_URL_HOST);
        if (!is_string($host) || $host === '') {
            $host = 'localhost';
        }

        return 'no-reply@' . $host;
    }

    private function encodeHeader(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        return '=?UTF-8?B?' . base64_encode($value) . '?=';
    }

    private function formatAddress(string $email, string $name = ''): string
    {
        $name = trim($name);
        if ($name === '') {
            return $email;
        }

        return $this->encodeHeader($name) . ' <' . $email . '>';
    }

    private function normalizeAddress(mixed $email): string
    {
        $value = trim((string)$email);
        if ($value === '') {
            return '';
        }

        return filter_var($value, FILTER_VALIDATE_EMAIL) ? $value : '';
    }

    private function normalizeBodyForSmtp(string $body): string
    {
        $body = str_replace(["\r\n", "\r"], "\n", $body);
        $lines = explode("\n", $body);
        foreach ($lines as &$line) {
            if (str_starts_with($line, '.')) {
                $line = '.' . $line;
            }
        }
        unset($line);

        return implode("\r\n", $lines);
    }

    /**
     * @param array<int,int> $expected
     */
    private function expectCode($socket, array $expected, bool $multiline = false): void
    {
        $response = '';
        do {
            $line = fgets($socket, 515);
            if ($line === false) {
                throw new RuntimeException('Unexpected end of SMTP response.');
            }
            $response .= $line;
            $more = $multiline && isset($line[3]) && $line[3] === '-';
        } while ($more);

        $code = (int)substr($response, 0, 3);
        if (!in_array($code, $expected, true)) {
            throw new RuntimeException('SMTP error: ' . trim($response));
        }
    }

    private function writeLine($socket, string $line): void
    {
        fwrite($socket, $line . "\r\n");
    }

    /**
     * @param array<string,mixed> $context
     */
    private function log(string $level, string $message, array $context = []): void
    {
        if (!defined('DATA_DIR')) {
            return;
        }

        $dir = DATA_DIR . '/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $payload = json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($payload)) {
            $payload = '{}';
        }
        $line = sprintf("[%s] [%s] %s %s\n", date('Y-m-d H:i:s'), strtoupper($level), $message, $payload);
        @file_put_contents($dir . '/mail.log', $line, FILE_APPEND);
    }
}
