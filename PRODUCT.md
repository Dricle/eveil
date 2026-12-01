# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

Two primary audiences. Both want to paste a product URL, watch Eveil work, and approve:

- A technical solo founder with no growth headcount, on the self-hosted or the cloud edition.
- A business marketing person, alone or in a small team, usually on cloud, who needs multi-user access and managed hosting, and distrusts opaque billing and unpredictable AI cost. Do not assume technical knowledge.

Secondary:

- A self-hosted instance superadmin, who wants to set the AI provider and close registration from a screen instead of editing files.

## Product Purpose

Organic, automated AI marketing: "I give the URL and the info about my product, and the app finds me clients", directly or through whoever already touches them. One input, one output.

Eveil reads the product's site (and optionally its repo), works out who buys it, then runs the channels a small team cannot staff by hand. Success is clients found and positive replies, not volume sent or opens counted.

## Positioning

Targeting derived from the product URL, with one shared knowledge base driving cold email, content and ads, so no channel contradicts another. No single competitor covers that combination. Cold email is the core and deepest channel; never pitch Eveil as a cold email tool alone, nor hide that email is where it is strongest.

Every lead is found live and read, never bought. Every mail leaves from the user's own mailbox. AGPL-3.0 and self-hostable, with no artificial limits.

## Operating Context

- Primary path: paste URL, watch, approve. Manual builders (sequence steps and the like) are the escape hatch, not the home screen.
- Hierarchy: User, Organization (billable on cloud), Project (one product to promote). Everything the user works on is inside a project.
- Work follows the pipeline: dashboard, target profiles, companies and contacts, campaigns, inbox, then one queue per content channel, then settings.
- Evie, an in-app chat assistant, does what can be done by hand in the app, with approval before anything costly. The same tools are exposed over MCP, next to a REST API and webhooks.
- Autonomy is set per channel, not per project. Circuit breakers stay on at every autonomy level.
- Two front ends: a public marketing site (cloud edition only) and the authenticated app.

## Capabilities and Constraints

Shipped channels: cold email (discovery, qualification, contact finding, verification, sequences, sending, reply handling), social posts (LinkedIn, X, Bluesky, Instagram, with generated images and short videos), SEO articles, Reddit replies, launch venues, paid ads inside a user-set monthly budget.

- Reddit and X are draft, copy and post by hand.
- Deliberately absent: open or click tracking, mailbox warm-up, outreach mailbox OAuth, unsubscribe links, purchased contact databases, LinkedIn connection or message automation, ESP relay sending.
- Self-hosted: free, bring your own AI key. Cloud: pay as you go credits, no plans or subscription. Same features in both; cloud adds hosting, billing, supplied AI key and support.
- Project data never leaks between projects.

Note: `GUIDELINES.md` still calls ads "roadmap, next". Ads are shipped.

## Brand Commitments

- Name: Eveil. In-app assistant: Evie.
- Existing mark: `public/icon.svg`.
- Voice: plain and honest about trade-offs ("Honest the whole way through"). States what the product deliberately does not do.
- No dash punctuation in prose.
- Prompt and example content stays varied across industries.

## Evidence on Hand

- Product screenshots: `public/screenshot.png`, `public/screenshot-selfhosted.png`.
- Social preview: `public/og.png`.
- A real product video Eveil made for its own Instagram: `public/videos/social-video.mp4` (poster `social-video.jpg`).
- Public docs: https://docs.eveil.cloud. Source: https://github.com/Dricle/eveil.
- Published pricing facts: https://eveil.cloud/pricing.

None found in the repo: testimonials, customer logos, case studies, outcome benchmarks. Do not invent any.

## Product Principles

1. Reduce what the user must supply, or increase clients found. If a feature does neither, it does not ship. Every required field is debt.
2. Automate the work, keep the user in control: show what was understood and why, then let them approve.
3. Organic only for reach: found and read live, sent from the user's own accounts. Ads are a paid channel, said as such.
4. Honest over impressive: no vanity metrics, no hidden limits, trade-offs stated.
5. Self-hosted is a full product, never a crippled tier.

## Accessibility & Inclusion

WCAG 2.2 AA for both the app and the public site. Respect reduced motion.
