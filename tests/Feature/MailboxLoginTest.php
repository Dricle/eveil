<?php

use App\Models\EmailAccount;
use App\Services\Outreach\MailboxLogin;
use App\Services\Outreach\MailboxTester;

/**
 * An IMAP server in a separate process, the way Proton Mail Bridge behaves:
 * plain greeting, STARTTLS, then a self-signed certificate.
 *
 * @return array{0: resource, 1: int}
 */
function startTlsImapServer(): array
{
    $key = openssl_pkey_new(['private_key_bits' => 2048]);
    $certificate = openssl_csr_sign(openssl_csr_new(['commonName' => 'bridge'], $key), null, $key, 1);
    openssl_x509_export($certificate, $pem);
    openssl_pkey_export($key, $keyPem);

    $pemPath = tempnam(sys_get_temp_dir(), 'imap').'.pem';
    file_put_contents($pemPath, $pem.$keyPem);

    $server = <<<'PHP'
        $context = stream_context_create(['ssl' => ['local_cert' => $argv[1], 'verify_peer' => false]]);
        $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
        echo explode(':', stream_socket_get_name($server, false))[1], "\n";
        $client = stream_socket_accept($server, 10);
        fwrite($client, "* OK ready\r\n");
        fgets($client);
        fwrite($client, "a0 OK begin TLS\r\n");
        stream_socket_enable_crypto($client, true, STREAM_CRYPTO_METHOD_TLS_SERVER);
        fgets($client);
        fwrite($client, "a1 OK logged in\r\n");
        fgets($client);
        PHP;

    $process = proc_open([PHP_BINARY, '-r', $server, $pemPath], [1 => ['pipe', 'w']], $pipes);

    return [$process, (int) fgets($pipes[1])];
}

it('logs in over STARTTLS to a local bridge with a self-signed certificate', function () {
    [$process, $port] = startTlsImapServer();

    $account = EmailAccount::factory()->make([
        'imap_host' => '127.0.0.1',
        'imap_port' => $port,
        'imap_encryption' => 'starttls',
    ]);

    expect(app(MailboxTester::class)->testImap($account))->toBeNull();

    proc_close($process);
});

it('keeps implicit TLS on port 993 for a mailbox saved with STARTTLS', function () {
    $account = EmailAccount::factory()->make(['imap_port' => 993, 'imap_encryption' => 'starttls']);

    expect(MailboxLogin::imapUsesImplicitTls($account))->toBeTrue()
        ->and(MailboxLogin::imapUsesStartTls($account))->toBeFalse();
});

it('accepts self-signed certificates only from the machine itself or its Docker network', function (string $host, bool $local) {
    expect(MailboxLogin::isLocalHost($host))->toBe($local);
})->with([
    ['127.0.0.1', true],
    ['localhost', true],
    ['host.docker.internal', true],
    ['protonmail-bridge', true],
    ['imap.gmail.com', false],
    ['127.0.0.1.evil.com', false],
]);
