<?php

namespace App\Services\Outreach;

use App\Models\EmailAccount;
use Symfony\Component\Mailer\Transport\Smtp\Auth\XOAuth2Authenticator;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;

/**
 * How a mailbox logs in to its SMTP and IMAP servers, in one place: with its
 * password, or with a Google access token over XOAUTH2. Everything that talks
 * to a mailbox (sending, reading replies, the connection test) goes through
 * here, so a mailbox connected with Google behaves like any other.
 */
class MailboxLogin
{
    /**
     * Hosts whose self-signed certificate is accepted: a bridge running next
     * to the app, such as Proton Mail Bridge. `host.docker.internal` is the
     * machine running the Docker stack.
     */
    private const SELF_SIGNED = ['verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true];

    private const LOCAL_HOSTS = ['127.0.0.1', '::1', 'localhost', 'host.docker.internal'];

    public function __construct(private GoogleMail $google) {}

    /**
     * A name without a dot is a container on the same Docker network, such as
     * a Bridge container beside the app: never a server on the internet.
     */
    public static function isLocalHost(string $host): bool
    {
        $host = mb_strtolower(trim($host, '[]'));

        return in_array($host, self::LOCAL_HOSTS, true) || ($host !== '' && ! str_contains($host, '.') && ! str_contains($host, ':'));
    }

    /**
     * Implicit TLS from the first byte. 993 always is, whatever was picked:
     * this is how it worked before STARTTLS was spoken, so a mailbox saved
     * with STARTTLS on 993 keeps working.
     */
    public static function imapUsesImplicitTls(EmailAccount $account): bool
    {
        return $account->imap_encryption === 'tls' || $account->imap_port === 993;
    }

    public static function imapUsesStartTls(EmailAccount $account): bool
    {
        return ! self::imapUsesImplicitTls($account) && $account->imap_encryption === 'starttls';
    }

    /**
     * A connected IMAP socket, greeted and encrypted as the mailbox says, not
     * yet logged in.
     *
     * @return resource
     *
     * @throws ImapFailure with the server's own words, for `MailboxTester` to explain
     */
    public function imapSocket(EmailAccount $account, int $timeout)
    {
        $address = (self::imapUsesImplicitTls($account) ? 'ssl://' : 'tcp://').$account->imap_host.':'.$account->imap_port;
        $context = stream_context_create(self::isLocalHost($account->imap_host) ? ['ssl' => self::SELF_SIGNED] : []);

        $socket = @stream_socket_client($address, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $context);

        if ($socket === false) {
            throw new ImapFailure($errstr !== '' ? $errstr : 'Could not connect to '.$address);
        }

        stream_set_timeout($socket, $timeout);

        $greeting = (string) fgets($socket, 2048);

        if (! str_starts_with($greeting, '* OK')) {
            @fclose($socket);

            throw new ImapFailure($greeting !== '' ? mb_trim($greeting) : 'Server closed the connection before greeting');
        }

        if (self::imapUsesStartTls($account)) {
            $this->startTls($socket);
        }

        return $socket;
    }

    /**
     * @param  resource  $socket
     *
     * @throws ImapFailure
     */
    private function startTls($socket): void
    {
        fwrite($socket, "a0 STARTTLS\r\n");

        $tagged = '';

        while (($line = fgets($socket, 2048)) !== false) {
            if (str_starts_with($line, 'a0 ')) {
                $tagged = $line;

                break;
            }
        }

        if (! str_starts_with($tagged, 'a0 OK')) {
            @fclose($socket);

            throw new ImapFailure('STARTTLS refused: '.($tagged !== '' ? mb_trim($tagged) : 'no answer'));
        }

        if (@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) {
            @fclose($socket);

            throw new ImapFailure('The TLS handshake after STARTTLS failed');
        }
    }

    public function smtpTransport(EmailAccount $account): EsmtpTransport
    {
        $transport = new EsmtpTransport(
            $account->smtp_host,
            $account->smtp_port,
            $account->smtp_encryption === 'tls' || $account->smtp_port === 465,
        );

        $stream = $transport->getStream();

        if ($stream instanceof SocketStream && self::isLocalHost($account->smtp_host)) {
            // Symfony upgrades to STARTTLS on its own whenever the server
            // offers it, so this applies even with encryption off.
            $stream->setStreamOptions(['ssl' => self::SELF_SIGNED]);
        }

        $transport->setUsername($account->smtp_username);

        if ($account->usesGoogle()) {
            // Symfony's XOAUTH2 reads the token from the password slot.
            $transport->setPassword($this->google->accessToken($account));
            $transport->setAuthenticators([new XOAuth2Authenticator]);

            return $transport;
        }

        $transport->setPassword((string) $account->smtp_password);

        return $transport;
    }

    /**
     * The IMAP command that logs in, without its tag.
     *
     * The password is quoted so one containing a space still logs in, which is
     * exactly the shape Google's app passwords come in. The token goes as the
     * initial response, which Gmail accepts.
     */
    public function imapCommand(EmailAccount $account): string
    {
        if ($account->usesGoogle()) {
            $token = $this->google->accessToken($account);

            return 'AUTHENTICATE XOAUTH2 '.base64_encode('user='.$account->imap_username."\1auth=Bearer ".$token."\1\1");
        }

        return 'LOGIN "'.$account->imap_username.'" "'.$account->imap_password.'"';
    }
}
