# Posting to LinkedIn

Eveil can publish to your own LinkedIn profile and, when your instance has the Community Management app set up, to the Company Pages you administer. Both go through LinkedIn's official API. There is no automation of connection requests, messages or comments.

## Connecting an account

From **Settings → LinkedIn**, under the Connections group alongside Mailboxes, connect your profile (LinkedIn's own sign-in screen, then back to Eveil — no password ever touches this app). A connected account belongs to your organization, the same way a mailbox does: grant it to whichever projects should be able to post through it. The project you connect it from is granted straight away. You can also connect it during setup, from the channels step. The posting cadence (off, daily, weekly, every two weeks, or monthly) is set from the **LinkedIn** posts queue instead, right above the queue itself.

A LinkedIn connection lasts 60 days and LinkedIn does not let Eveil renew it on its own. The settings screen shows when each account's connection expires; once it has, the account shows **Expired** and its drafts wait. Click **Reconnect** on the account, sign in to LinkedIn as that same profile, and it picks up where it left off, its project grants kept.

### Company Pages

Company Pages come in through **performance polling** (see below): when you connect it on your profile, Eveil also asks LinkedIn for the pages you can post as (you must be an admin or content admin of the page), and adds each one as its own account on **Settings → LinkedIn**, marked **Company Page**. Grant a page to the projects that should post through it, like any other account. Its published posts are checked for engagement automatically.

A page has no Reconnect button of its own: it shares your connection, so when it expires, click **Reconnect performance polling and pages** on your own profile. That also picks up any page you started administering since.

Tone is separate from cadence: **Settings → AI instructions** has its own "How LinkedIn posts are written" box, next to the one for emails. A public feed post under your name often wants to sound different from a cold email, so it doesn't inherit the email box's tone by default — set it explicitly if you want one.

## Where the content comes from

Every draft has to trace to something real — never a generic "5 tips" post. On each cadence tick, the writer looks at everything currently available and picks the strongest angle:

- **One of your own articles**, published from the [SEO page](/product/seo) in the last month and not shared on LinkedIn yet.
- **A knowledge base fact** — a feature, a proof point, your value proposition — the steady fallback when nothing more timely exists.
- **A client you just won** — when a company's status changes to Won, two versions get drafted: one naming the client, one that doesn't ("a new client in logistics"). You choose which goes out; approving one automatically rejects the other.
- **Relevant industry news** — a recent headline connected to your sector or a named competitor, when there's a genuine angle worth commenting on. Skipped entirely when nothing relevant turns up that cycle.
- **A new release on GitHub**: when a repository linked to the project publishes a release, a draft about what changed is written from its release notes, once per release. It always waits for you.
- **Whatever you tell Evie about** — "we just shipped X, write a LinkedIn post about it" has the same writer draft it from that brief, into the same queue. A post asked for this way always waits for you, whatever the autonomy setting.

The same writer drafts for [X, Bluesky and Instagram](/product/social), each with its own queue, cadence and tone box.

## Approving a draft

By default nothing publishes on its own. Every draft — whatever it came from — lands in **LinkedIn** (its own item in the main navigation, badged with how many are waiting on you, the same way Inbox is), showing why it was written (the evidence) beside the text itself. From there you can edit the body, approve and publish it, reject it, or delete it. LinkedIn has its own [autonomy setting](/product/autonomy), separate from email's: posting to a public feed under your name is a different call from a private, one-to-one email. Set it to Autonomous and posts publish as soon as they're written, except a post naming a client, or any post on a project with several LinkedIn accounts: those still wait here for you. You also get an email whenever a new draft is ready to review, unless it was Evie who wrote it into the same conversation you're already in.

A post that shows a feature in action can come with a short video of your product in 4:5, the shape LinkedIn's feed shows uncropped, published as a native LinkedIn video with it: see [Videos](/product/social#videos) for how it is made and how to change it.

Each draft shows where it will go, your profile or a Company Page, and its preview shows that account. With several LinkedIn accounts granted to the project, pick one right on the draft before approving.

**Reject vs. delete** are two different things. Delete removes the draft with no trace. Reject keeps it, marks it rejected, and optionally asks why ("too many emojis", "wrong tone") — that reason is fed back to the writer on the next cycle so it doesn't repeat the mistake, alongside every other recently rejected draft. Approving one of a client-win pair automatically rejects its sibling this way too.

## Teaching the writer what works

Once a post is published, a **"Mark as successful"** button appears on it. Clicking it only ever helps *this project's* own future drafts — the writer sees your past successful posts from this project the same way it sees rejected ones. It never affects any other project, so there's nothing to moderate.

Separately, if your instance has performance polling configured (see the self-hosted docs), a connected account can opt in from **Settings → LinkedIn** to have its published posts checked daily for real engagement. A post that crosses a like-count threshold is automatically added to an **instance-wide bank** of proven posts — shared across every project on the instance, the same idea as Eveil's proven-email bank. Because that number is measured by LinkedIn itself rather than self-reported, it's trusted the way a click alone isn't. A superadmin can also add examples to that bank by hand, and set the threshold, from **App Settings → Post examples** (LinkedIn tab).
