# Connecting a mailbox

Eveil sends only through mailboxes you connect, over your own SMTP, and reads the replies back over IMAP. Microsoft mailboxes go through Microsoft's own mail API instead. There is no shared sending relay. A mailbox belongs to your organization: each project you tick may send through it.

## Gmail and Google Workspace: connect with Google

The fastest way. In **Connect a mailbox**, click the **Google** tile, pick your account and allow Eveil to send and read mail. No password, no app password: the mailbox is created, granted to the project you were in, and ready to test. If you revoke the access from your Google account, the mailbox stops and says so: connect it with Google again to resume.

On a Workspace account, an admin can block apps Google has not verified yet. If Google refuses, use an app password instead (below), or ask your admin to allow Eveil.

This needs a Google app set up on the instance. Without one, the **Google** tile asks for an app password.

## Microsoft 365 and Outlook: connect with Microsoft

In **Connect a mailbox**, click the **Microsoft** tile, pick your account and accept. This is the way to connect a Microsoft mailbox: Microsoft is closing password logins.

On a company account, Microsoft usually asks for an admin's approval before an app may read mail. If you see that screen:

1. Copy the **Microsoft admin approval link** shown under the tiles and send it to your Microsoft 365 admin.
2. They open it, sign in and accept. It is done once, for the whole company.
3. Click the **Microsoft** tile again.

If you are the admin yourself, you can accept directly. A personal Outlook.com or Hotmail account needs no approval.

This needs a Microsoft app set up on the instance. Without one, the **Microsoft** tile asks for a password.

## Step by step

1. Open **Settings → Mailboxes**, under the Connections group, and click **Connect a mailbox**.
2. Pick your provider. Eveil fills in the servers for Google, Microsoft, Infomaniak, OVH, Gandi, Zoho and Fastmail, and on a self-hosted instance for Proton Mail (see [below](#proton-mail-through-bridge)). For any other provider, pick **Other** and copy the SMTP and IMAP settings from its help pages.
3. Enter your name, address and password. If the login is not your address, or if IMAP has its own password, open **Server settings**. Gmail and Workspace need an **app password** instead of your account password: see [below](#gmail-and-google-workspace-creating-an-app-password) for how to create one.
4. Tick the projects allowed to send through this mailbox, and save.
5. Click **Test**. Eveil sends a real message to the address itself, and says exactly what to change if it fails. It also warns you if your domain has a missing or faulty SPF or DMARC record.

## Gmail and Google Workspace: creating an app password

Google refuses your account password over SMTP and IMAP. Eveil needs an **app password**: a 16-character code that only works for mail, and that you can revoke at any time without changing your account password.

1. Turn on **2-Step Verification** at [myaccount.google.com/signinoptions/twosv](https://myaccount.google.com/signinoptions/twosv). App passwords only exist once it is on: before that, the page in the next step says the setting is not available.
2. Open [myaccount.google.com/apppasswords](https://myaccount.google.com/apppasswords), type a name such as "Eveil", and click **Create**.
3. Copy the 16-character code Google shows. It is shown only once.
4. In Eveil, click **Use a Google app password** under the tiles, or the **Google** tile if you do not see it. Enter your full address and paste the code, without its spaces, as the password.

On Google Workspace, an admin can turn app passwords off for the whole organization. If the page in step 2 is missing even with 2-Step Verification on, ask your admin.

## Proton Mail through Bridge

Proton Mail has no SMTP or IMAP server of its own: mail goes through [Proton Mail Bridge](https://proton.me/mail/bridge), which needs a paid Proton plan and runs on a machine you control. That is why the **Proton Mail** tile only appears on a self-hosted instance.

1. Install Bridge, sign in, and keep it running. Eveil sends and reads replies only while it is.
2. In Bridge, open the mailbox's configuration and copy the password it shows. This is the password Eveil needs, not your Proton password.
3. In Eveil, pick **Proton Mail**, enter your address and paste that password. The ports (SMTP 1025, IMAP 1143, both STARTTLS) are filled in.
4. Set the host, under **Server settings**:
   - Eveil and Bridge on the same machine, outside Docker: keep `127.0.0.1`.
   - Bridge in a container of the same Docker stack: the container's name, for example `protonmail-bridge`.
   - Bridge on the machine running Docker: `host.docker.internal`. Bridge only listens on `127.0.0.1`, so forward its two ports to the Docker network, for example with `socat`.

Bridge uses a self-signed certificate. Eveil accepts it only from `127.0.0.1`, `localhost`, `host.docker.internal` and container names (a host name with no dot), never from a server on the internet.

## Deliverability guardrails

These protect your mailbox's reputation. They apply at every [autonomy level](/product/autonomy).

- **Daily limit.** 30 mails a day unless you set another number on the mailbox. The limit is shared by every project that sends through it.
- **Ramp-up.** A newly connected mailbox sends at most 5 mails on its first day, then 5 more each day (10, 15, 20) until it reaches its daily limit. There is no warm-up network.
- **Spacing.** At least 6 minutes pass between two mails from the same mailbox.
- **Sending hours.** Mail leaves between 08:00 and 18:00, in the recipient's time zone when Eveil knows it and in the instance's otherwise. This window applies every day, weekends included.
- **Bounce circuit breaker.** When more than 5% of a mailbox's last 100 mails bounced, the mailbox pauses and the organization's owners get an email. It only counts from 20 mails sent, so one bad address cannot pause a new mailbox. You can set a different rate on each mailbox, written as a fraction (`0.05` is 5%).
- **Check before sending.** A mail with an empty subject or body, a placeholder left unfilled, a link to a site other than yours, or more than 400 words is not sent. That contact is paused with the reason.

Spacing, sending hours and the default bounce rate are set for the whole instance. On a self-hosted instance, an administrator can change them in the app settings, under **Sending**.

For opt-outs, bounces and the suppression list, see [What you are responsible for](/self-hosted/responsibilities).

## If the test fails

- **Gmail and Workspace:** use an app password. A Workspace admin can disable app passwords for the whole organization, which shows up as a refused connection.
- **Microsoft 365:** use **Connect with Microsoft**. With a password, SMTP AUTH is switched off by default on most tenants, and an admin has to turn it on for that mailbox.

## If a mailbox stops sending

A pill appears in the top bar and the Dashboard gives the reason. Too many bounced mails pause a mailbox automatically. Fix the cause, then click **Reactivate**.
