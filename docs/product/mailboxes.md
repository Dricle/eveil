# Connecting a mailbox

Eveil sends only through mailboxes you connect, over your own SMTP, and reads the replies back over IMAP. There is no shared sending relay and no OAuth. A mailbox belongs to your organization: each project you tick may send through it.

## Step by step

1. Open **Settings → Mailboxes**, under the Connections group, and click **Connect a mailbox**.
2. Pick your provider. Presets fill in the server and port for Infomaniak, OVH, Gandi, Zoho, Gmail and Google Workspace, and Microsoft 365. For any other provider, copy the SMTP and IMAP settings from its help pages.
3. Enter your address and password. Gmail and Workspace need an **app password** instead of your account password.
4. Tick the projects allowed to send through this mailbox, and save.
5. Click **Test**. Eveil sends a real message to the address itself, and says exactly what to change if it fails.

## If the test fails

- **Gmail and Workspace:** use an app password. A Workspace admin can disable app passwords for the whole organization, which shows up as a refused connection.
- **Microsoft 365:** SMTP AUTH is switched off by default on most tenants. An admin has to turn it on for that mailbox.

## If a mailbox stops sending

A pill appears in the top bar and the Dashboard gives the reason. Too many bounced mails pause a mailbox automatically. Fix the cause, then click **Reactivate**.
