<x-marketing-layout
    :title="config('app.name') . ' - Privacy policy'"
    description="How Eveil's hosted edition handles account data, prospect data, mailbox credentials and AI processing."
>
    <x-marketing-legal
        heading="Privacy policy"
        meta="Last updated: 17/12/2026 · Controller: DRICLE LLP (OC453390), 5 Brayford Square, London E1 0SG, United Kingdom"
    >
        <x-slot:toc>
            <a href="#collect" style="color:rgb(var(--m-ink)/.7);font-size:14px">1. What we collect</a>
            <a href="#prospects" style="color:rgb(var(--m-ink)/.7);font-size:14px">2. Prospect data</a>
            <a href="#mailboxes" style="color:rgb(var(--m-ink)/.7);font-size:14px">3. Mailbox credentials</a>
            <a href="#google" style="color:rgb(var(--m-ink)/.7);font-size:14px">4. Google user data</a>
            <a href="#microsoft" style="color:rgb(var(--m-ink)/.7);font-size:14px">5. Microsoft user data</a>
            <a href="#ai" style="color:rgb(var(--m-ink)/.7);font-size:14px">6. AI processing</a>
            <a href="#subprocessors" style="color:rgb(var(--m-ink)/.7);font-size:14px">7. Subprocessors</a>
            <a href="#rights" style="color:rgb(var(--m-ink)/.7);font-size:14px">8. Your rights</a>
            <a href="#selfhost" style="color:rgb(var(--m-ink)/.7);font-size:14px">9. Self-hosted instances</a>
        </x-slot:toc>

        <h2 id="collect" class="legal-h2">1. What we collect</h2>
        <p class="legal-p" style="margin-bottom:14px">At signup we collect your name, email address, a hashed password, the organization name you give, and the projects and role you hold inside it. This is what an account is: nothing here is optional, and it exists to let you log in and to attribute actions to a person.</p>
        <p class="legal-p">Using the product creates operational records tied to your organization: sending logs, credit ledger entries, and the input and output of each AI agent run (site analysis, target profile derivation, company qualification, contact extraction, sequence writing, LinkedIn, X and Bluesky post drafting, Reddit opportunity triage and reply drafting, reply handling). Agent run payloads, which can contain prospect names and email addresses, are treated as short lived: Eveil's policy is to clear them 90 days after the run. Agent run metrics (which model ran, how long, how many tokens, whether it succeeded) hold no personal data and are kept indefinitely, since they feed billing history. See <a href="{{ route('data-retention') }}">Data retention</a> for the full table and its current enforcement status.</p>

        <h2 id="prospects" class="legal-h2">2. Prospect data</h2>
        <p class="legal-p" style="margin-bottom:14px">Companies and contacts are found and read live at qualification time, over a bundled search engine and the company's own public pages. Nothing here is a purchased or scraped contact database. For the prospects you choose to contact, you (or your organization) are the data controller; Eveil processes that data on your instructions, as a processor, and the disclosure obligation toward the person contacted (for example under GDPR Article 14) sits with you.</p>
        <p class="legal-p">A reply of "STOP", or any equivalent opt-out, is recorded permanently in a suppression list and checked before every future send. When someone asks to be forgotten, or you erase a lead yourself, their name, email address, and any other identifying fields are cleared from the record, and the subject and body of every message tied to them are blanked. What survives is a one-way hash of the email address, kept specifically so that person can never be re-added and re-contacted, even by a later import or discovery run. The hash cannot be reversed into an address. Details of how this is scoped and enforced are in <a href="{{ route('data-retention') }}">Data retention</a>.</p>

        <h2 id="mailboxes" class="legal-h2">3. Mailbox credentials</h2>
        <p class="legal-p">SMTP and IMAP credentials for the mailbox you connect are encrypted at rest with a dedicated encryption key, held separately from the key that protects sessions and cookies, so that rotating one never touches the other. Nobody at Eveil reads these credentials in the course of normal operation; they exist only for the application to send and read mail on your behalf. Message bodies fetched over IMAP are stored, not just their metadata, for the threads a campaign actually touches, so replies can be threaded and shown to you; they are cleared when the lead they belong to is erased.</p>

        <h2 id="google" class="legal-h2">4. Google user data</h2>
        <p class="legal-p" style="margin-bottom:14px">When you sign up or log in with "Continue with Google", Google gives Eveil your name, your email address and an account identifier, used only to create your account and log you in. This gives no access to your mail.</p>
        <p class="legal-p" style="margin-bottom:14px">The rest of this section applies when you connect a Gmail or Google Workspace mailbox with "Connect with Google". Google then gives Eveil your name, your email address, and access to send and read mail in that mailbox. We never see your Google password. The access tokens Google issues are encrypted at rest the same way as mailbox credentials.</p>
        <p class="legal-p" style="margin-bottom:14px"><strong>What we do with it.</strong> Eveil sends the outreach emails and answers you set up, from your own address. It reads new mail in your inbox to find replies and delivery failures for emails it sent. A reply to one of those emails is stored and shown to you, and pauses the follow-ups to that person. Any other mail is discarded as soon as it is checked: it is not stored and not sent to an AI provider. Eveil does not delete or change the mail in your mailbox.</p>
        <p class="legal-p" style="margin-bottom:14px"><strong>Who it is shared with.</strong> The text of those replies is sent to Anthropic, our AI provider, to work out what the reply means, to help you answer it, and to suggest improvements to your own campaigns. It is stored on the infrastructure of our hosting provider. We do not sell Google user data, use it for advertising, or use it to train generalized AI models. Nobody at Eveil reads it unless you ask us to for support, or it is needed for security or to comply with the law.</p>
        <p class="legal-p" style="margin-bottom:14px"><strong>Keeping and removing it.</strong> Deleting the mailbox in Eveil deletes its tokens. You can also withdraw access at any time from <a href="https://myaccount.google.com/connections" rel="noopener">your Google account</a>. Replies already stored are cleared when the lead they belong to is erased, as described in <a href="{{ route('data-retention') }}">Data retention</a>.</p>
        <p class="legal-p">Eveil's use and transfer to any other app of information received from Google APIs will adhere to the <a href="https://developers.google.com/terms/api-services-user-data-policy" rel="noopener">Google API Services User Data Policy</a>, including the Limited Use requirements.</p>

        <h2 id="microsoft" class="legal-h2">5. Microsoft user data</h2>
        <p class="legal-p" style="margin-bottom:14px">This section applies when you connect a Microsoft 365, Outlook.com or Hotmail mailbox with "Connect with Microsoft". Microsoft then gives Eveil your name, your email address, and access to send, read and write mail in that mailbox. We never see your Microsoft password. The access tokens Microsoft issues are encrypted at rest the same way as mailbox credentials.</p>
        <p class="legal-p" style="margin-bottom:14px"><strong>What we do with it.</strong> Eveil sends the outreach emails and answers you set up, from your own address. Each one is created as a draft in your mailbox, then sent, which is why we ask for write access; a draft that could not be sent is removed. Eveil reads new mail in your inbox to find replies and delivery failures for emails it sent. A reply to one of those emails is stored and shown to you, and pauses the follow-ups to that person. Any other mail is discarded as soon as it is checked: it is not stored and not sent to an AI provider. Eveil does not delete or change any other mail in your mailbox.</p>
        <p class="legal-p" style="margin-bottom:14px"><strong>Who it is shared with.</strong> The text of those replies is sent to Anthropic, our AI provider, to work out what the reply means, to help you answer it, and to suggest improvements to your own campaigns. It is stored on the infrastructure of our hosting provider. We do not sell Microsoft user data, use it for advertising, or use it to train generalized AI models. Nobody at Eveil reads it unless you ask us to for support, or it is needed for security or to comply with the law.</p>
        <p class="legal-p"><strong>Keeping and removing it.</strong> Deleting the mailbox in Eveil deletes its tokens. You can also withdraw access at any time from <a href="https://account.microsoft.com/privacy/app-access" rel="noopener">your Microsoft account</a> or, for a work or school account, from <a href="https://myapps.microsoft.com" rel="noopener">My Apps</a>; if your administrator approved Eveil for the whole organization, they are the one who can withdraw it. Replies already stored are cleared when the lead they belong to is erased, as described in <a href="{{ route('data-retention') }}">Data retention</a>.</p>

        <h2 id="ai" class="legal-h2">6. AI processing</h2>
        <p class="legal-p" style="margin-bottom:14px">The hosted edition's agents currently run on Anthropic's Claude models. Site content, target profile drafts, company and contact information, message drafts, replies to your outreach emails, LinkedIn, X and Bluesky post drafts, and public Reddit thread text are sent to Anthropic's API to be processed and are subject to Anthropic's own commercial API terms, under which API inputs are not used to train their models by default. If that changes, or if we add or switch providers, this section will say so before it takes effect.</p>
        <p class="legal-p">On a self-hosted instance, the operator supplies their own AI provider key and chooses the provider and model for each agent; nothing is sent to Eveil or to any provider we choose on the operator's behalf. Provider keys are encrypted at rest the same way mailbox credentials are.</p>

        <h2 id="subprocessors" class="legal-h2">7. Subprocessors</h2>
        <div style="border:1px solid rgb(var(--m-ink)/.1);border-radius:12px;overflow:hidden;margin-bottom:16px">
            <table style="width:100%;border-collapse:collapse;font-size:14.5px;text-align:left">
                <thead>
                    <tr style="background:rgb(var(--m-ink)/.04)">
                        <th style="padding:12px 16px;font-family:'Geist Mono',monospace;font-size:10.5px;letter-spacing:.08em;text-transform:uppercase;color:rgb(var(--m-ink)/.45);font-weight:500">Subprocessor</th>
                        <th style="padding:12px 16px;font-family:'Geist Mono',monospace;font-size:10.5px;letter-spacing:.08em;text-transform:uppercase;color:rgb(var(--m-ink)/.45);font-weight:500">Purpose</th>
                        <th style="padding:12px 16px;font-family:'Geist Mono',monospace;font-size:10.5px;letter-spacing:.08em;text-transform:uppercase;color:rgb(var(--m-ink)/.45);font-weight:500">Region</th>
                    </tr>
                </thead>
                <tbody>
                    <tr><td style="padding:13px 16px;border-top:1px solid rgb(var(--m-ink)/.08)">Hetzner</td><td style="padding:13px 16px;border-top:1px solid rgb(var(--m-ink)/.08);color:rgb(var(--m-ink)/.62)">Application hosting and backups</td><td style="padding:13px 16px;border-top:1px solid rgb(var(--m-ink)/.08);color:rgb(var(--m-ink)/.62)">Germany (EU)</td></tr>
                    <tr><td style="padding:13px 16px;border-top:1px solid rgb(var(--m-ink)/.08)">Stripe</td><td style="padding:13px 16px;border-top:1px solid rgb(var(--m-ink)/.08);color:rgb(var(--m-ink)/.62)">Payments, invoices, and saved payment methods. Card details are held by Stripe; Eveil stores only a customer and payment method reference</td><td style="padding:13px 16px;border-top:1px solid rgb(var(--m-ink)/.08);color:rgb(var(--m-ink)/.62)">EU / US</td></tr>
                    <tr><td style="padding:13px 16px;border-top:1px solid rgb(var(--m-ink)/.08)">Anthropic</td><td style="padding:13px 16px;border-top:1px solid rgb(var(--m-ink)/.08);color:rgb(var(--m-ink)/.62)">AI agent inference (site analysis, targeting, writing, LinkedIn, X and Bluesky post drafting, Reddit reply drafting, reply handling)</td><td style="padding:13px 16px;border-top:1px solid rgb(var(--m-ink)/.08);color:rgb(var(--m-ink)/.62)">US</td></tr>
                </tbody>
            </table>
        </div>
        <p class="legal-p">Not listed because they are not third parties: the bundled search engine and page cache run as part of the Eveil infrastructure itself, not an outside vendor. Outreach mail is sent and read over the mailbox you connect, directly over SMTP and IMAP or through Microsoft's own mail API, with no relay in between.</p>

        <h2 id="rights" class="legal-h2">8. Your rights</h2>
        <p class="legal-p">Where applicable law grants them, you have the right to access, rectify, erase, or port your personal data, and to object to how it is processed. Send a request to <a href="mailto:privacy@eveil.cloud">privacy@eveil.cloud</a>; we respond within the deadline your law sets (for example, one month under the GDPR, extendable once for complex requests). If you are not satisfied with our response, you may complain to your local data protection supervisory authority; for a request concerning us as controller, that is the UK Information Commissioner's Office.</p>

        <h2 id="selfhost" class="legal-h2">9. Self-hosted instances</h2>
        <p class="legal-p" style="margin-bottom:40px">This policy covers the eveil.cloud hosted service only. If you run the AGPL-3.0 source on your own infrastructure instead, none of your instance's data passes through us: you are the controller for everything it stores, and this policy does not apply to it.</p>

        <x-slot:links>
            <a href="{{ route('terms') }}">Terms of service</a>
            <a href="{{ route('data-retention') }}">Data retention</a>
            <a href="{{ route('contact') }}">Contact us</a>
        </x-slot:links>
    </x-marketing-legal>
</x-marketing-layout>
