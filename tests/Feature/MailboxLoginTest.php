<?php

use App\Models\EmailAccount;
use App\Services\Outreach\MailboxLogin;
use App\Services\Outreach\MailboxTester;

/**
 * Runs the connection test against an IMAP server in a child process that
 * behaves like Proton Mail Bridge: plain greeting, STARTTLS, then a
 * self-signed certificate. Returns the test's verdict and every line the
 * server received.
 *
 * @return array{0: string|null, 1: string}
 */
function testAgainstBridge(string $host, string $starttlsAnswer = 'OK'): array
{
    $key = openssl_pkey_new(['private_key_bits' => 2048]);
    $certificate = openssl_csr_sign(openssl_csr_new(['commonName' => 'bridge'], $key), null, $key, 1);
    openssl_x509_export($certificate, $pem);
    openssl_pkey_export($key, $keyPem);

    $pemPath = tempnam(sys_get_temp_dir(), 'imap');
    file_put_contents($pemPath, $pem.$keyPem);

    $server = <<<'PHP'
        $context = stream_context_create(['ssl' => ['local_cert' => $argv[1], 'verify_peer' => false]]);
        $server = stream_socket_server('tcp://0.0.0.0:0', $errno, $errstr, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
        echo explode(':', stream_socket_get_name($server, false))[1], "\n";
        $client = stream_socket_accept($server, 10);
        fwrite($client, "* OK ready\r\n");
        echo fgets($client);
        fwrite($client, "a0 {$argv[2]} STARTTLS answer\r\n");
        if ($argv[2] === 'OK' && ! @stream_socket_enable_crypto($client, true, STREAM_CRYPTO_METHOD_TLS_SERVER)) {
            exit;
        }
        while (($line = fgets($client)) !== false) {
            echo $line;
            fwrite($client, explode(' ', $line)[0]." OK\r\n");
        }
        PHP;

    $process = proc_open([PHP_BINARY, '-r', $server, $pemPath, $starttlsAnswer], [1 => ['pipe', 'w']], $pipes);

    try {
        $account = EmailAccount::factory()->make([
            'imap_host' => $host,
            'imap_port' => (int) fgets($pipes[1]),
            'imap_encryption' => 'starttls',
        ]);

        $verdict = app(MailboxTester::class)->testImap($account);

        return [$verdict, (string) stream_get_contents($pipes[1])];
    } finally {
        proc_terminate($process);
        proc_close($process);
        unlink($pemPath);
    }
}

it('logs in over STARTTLS to a local bridge with a self-signed certificate', function () {
    [$verdict, $received] = testAgainstBridge('127.0.0.1');

    expect($verdict)->toBeNull()
        ->and($received)->toContain('a0 STARTTLS')
        ->and($received)->toContain('a1 LOGIN');
});

it('never sends the password when the server refuses STARTTLS', function () {
    [$verdict, $received] = testAgainstBridge('127.0.0.1', 'NO');

    expect($verdict)->toStartWith('IMAP: ')
        ->and($received)->not->toContain('LOGIN');
});

it('never sends the password to a self-signed certificate on any other host', function () {
    // Loopback too, but not a name the exception lists.
    [$verdict, $received] = testAgainstBridge('127.0.0.2');

    expect($verdict)->toStartWith('IMAP: ')
        ->and($received)->not->toContain('LOGIN');
});

it('keeps implicit TLS on port 993 for a mailbox saved with STARTTLS', function () {
    $account = EmailAccount::factory()->make(['imap_port' => 993, 'imap_encryption' => 'starttls']);

    expect(MailboxLogin::imapUsesImplicitTls($account))->toBeTrue()
        ->and(MailboxLogin::imapUsesStartTls($account))->toBeFalse();
});

it('accepts self-signed certificates only from hosts it names', function (string $host, bool $local) {
    expect(MailboxLogin::isLocalHost($host))->toBe($local);
})->with([
    ['127.0.0.1', true],
    ['localhost', true],
    ['host.docker.internal', true],
    ['mail', false],
    ['imap.gmail.com', false],
    ['127.0.0.1.evil.com', false],
]);
