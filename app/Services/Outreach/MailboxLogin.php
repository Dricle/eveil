<?php

namespace App\Services\Outreach;

use App\Models\EmailAccount;
use Symfony\Component\Mailer\Transport\Smtp\Auth\XOAuth2Authenticator;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;

/**
 * How a mailbox logs in to its SMTP and IMAP servers, in one place: with its
 * password, or with a Google access token over XOAUTH2. Everything that talks
 * to a mailbox (sending, reading replies, the connection test) goes through
 * here, so a mailbox connected with Google behaves like any other.
 */
class MailboxLogin
{
    public function __construct(private GoogleMail $google) {}

    public function smtpTransport(EmailAccount $account): EsmtpTransport
    {
        $transport = new EsmtpTransport(
            $account->smtp_host,
            $account->smtp_port,
            $account->smtp_encryption === 'tls' || $account->smtp_port === 465,
        );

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
