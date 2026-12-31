# Eveil

> Eveil is an open source AI marketing team for founders and small teams. Paste your product URL: it learns what you sell and who buys it, then finds clients by cold email, posts on social media, writes SEO articles, drafts Reddit replies and runs ads.

- Editions: hosted on eveil.cloud, or self-hosted for free with Docker and your own AI key. Same AGPL-3.0 code, no feature gate.
- Pricing: prepaid credits that never expire. No subscription, no seats. 5,000 free credits at signup, no card.
- Cold email: companies and contacts are found and read live, never taken from a purchased database. Emails go out from the user's own mailbox over SMTP, with no tracking pixels and no warm-up network.
- Control: approve each company and start each campaign, let Eveil email the companies approved, or let it run end to end. At every level, daily limits and opt-outs apply, and a mailbox with too many bounced emails stops sending.

## Product

- [Home]({{ route('home') }}): what Eveil does, channel by channel
- [Pricing]({{ route('pricing') }}): how credits work, cloud and self-hosted compared
- [MCP server]({{ route('agents') }}): connect Claude, ChatGPT, Claude Code or Cursor to Eveil
- [Documentation](https://docs.eveil.cloud): user and self-hosting guides
- [Self-hosted installation](https://docs.eveil.cloud/self-hosted/installation): run Eveil on your own server
- [Source code](https://github.com/Dricle/eveil): GitHub repository

## Free tools

- [SPF and DMARC checker]({{ route('tools.spf-dmarc') }}): see what is missing or wrong in a domain's records
- [Email address checker]({{ route('tools.email-checker') }}): syntax, disposable domain and mail servers
- [Deliverability tester]({{ route('tools.deliverability') }}): send one email, see whether it passes SPF, DKIM and DMARC

## Optional

- [Blog]({{ route('blog.index') }}): notes on organic, automated marketing
- [Contact]({{ route('contact') }}): support and privacy requests
- [Privacy policy]({{ route('privacy') }})
- [Terms of service]({{ route('terms') }})
- [Data retention]({{ route('data-retention') }})
