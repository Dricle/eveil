# Commands

Run any of these against the running `app` container:

```bash
docker compose -f compose.deploy.yaml exec app php artisan eveil:...
```

## Runs on its own — nothing to do

The scheduler (part of the `app` container, under supervisord) already runs these on a fixed rhythm: sending, enrolling newly-reachable leads, writing sequences for autonomous projects, fetching replies, discovery, and promoting proven email variants. You never need to run them by hand; they're listed here so a slow first reply or a discovery run that hasn't started isn't a mystery.

| Command | Runs | What it does |
|---|---|---|
| `eveil:send-due` | every 5 min | Queues the outreach mails due right now, one per mailbox per tick — the tick itself is the send-spread. |
| `eveil:enrol-due` | every 5 min | Adds newly reachable people to the sequences already running. |
| `eveil:fetch-replies` | every 5 min | Reads new replies out of every mailbox and acts on them. |
| `eveil:write-missing` | hourly | Writes a sequence for every segment that has none, on autonomous projects. |
| `eveil:discover-due` | every 6 hours | Starts the next discovery run for every target profile ready for one. Skips projects with cold email switched off. A profile whose searches keep finding nothing new waits longer each time, doubling up to a week, until a run finds companies again. |
| `eveil:remind-replies` | daily | Emails a project's users when an inbox reply has been waiting in todo for a day. Each reply triggers one reminder at most. |
| `eveil:promote-proven-emails` | daily | Adds any campaign step that's earned it to the shared examples bank. |
| `eveil:social-generate-due` | daily | Drafts a LinkedIn, X, Bluesky or Instagram post for every project whose cadence on that network is due, with a generated image for Instagram. LinkedIn, Bluesky and Instagram wait until a working account is granted to the project. |
| `eveil:social-fetch-stats` | daily | Reads like counts on posts from the last 30 days (Bluesky through its free public API, Instagram through Composio, LinkedIn only for accounts that connected performance polling) and copies one past that network's threshold into its shared examples bank. X is never read. |
| `eveil:instagram-refresh-tokens` | daily | Renews the 60-day Instagram tokens issued by organizations' own Meta apps once they are ten days old. A lapsed token cannot be renewed: the account then falls back on Composio, or needs connecting again. |
| `eveil:outreach-review` | daily (06:00) | Reviews the campaigns of every project whose review is due, once enough people have been written to: pauses audiences nobody answers, retires and tests first emails, adjusts or proposes audiences. The frequency is set on the Email campaigns page. `--project=<id>` runs one project now. |
| `eveil:feature-gaps` | weekly (Monday 05:00) | Compares every project that names competitors with them: reads a few pages of their sites and the latest Reddit competitor mentions, and lists the features it lacks in the Insights feed. `--project=<id>` runs one project by hand. |
| `eveil:reddit-scan-due` | daily | Scans every project's tracked subreddits and buyer-intent search results for reply opportunities, on the cadence set from the Reddit page. |
| `eveil:reddit-fetch-stats` | daily | Checks the real score on any self-reported-posted Reddit reply, and promotes it to the shared examples bank once it crosses the threshold. Needs the `flaresolverr` compose profile running — see [Configuration](configuration.md). |

## Run by hand

### `eveil:credentials-key`

Sets `CREDENTIALS_KEY`, the key that encrypts every stored SMTP/IMAP password. Refuses to overwrite an existing one unless you pass `--force` — rotating it makes every stored credential unreadable, and they'd all need re-entering.

```bash
php artisan eveil:credentials-key           # write a new key to .env
php artisan eveil:credentials-key --show    # print one without writing it
```

### `eveil:fetch-replies`

```bash
php artisan eveil:fetch-replies --mailbox=3
```

Force a check of one mailbox's IMAP right now, instead of waiting for the next scheduled tick.

### `eveil:rescan-mailbox`

```bash
php artisan eveil:rescan-mailbox 3
```

Rewinds one mailbox and re-reads its IMAP history — useful after a parsing bug is fixed, or after connecting a mailbox that already had a history of replies Eveil never saw. Takes `--force` to skip the confirmation prompt and `--max-batches` to cap how far back it goes.

### `eveil:reparse-reply`

```bash
php artisan eveil:reparse-reply 142
```

Refetches one inbound reply (by its message id) from its mailbox and reparses it with the current parser — for when a single reply was misread and a full mailbox rescan is overkill.

### `eveil:refresh-disposable`

```bash
php artisan eveil:refresh-disposable
```

Refreshes the disposable-email-domain blocklist used during address verification.

### `eveil:group-article-ideas`

```bash
php artisan eveil:group-article-ideas       # every project with open article ideas
php artisan eveil:group-article-ideas 4     # one project
```

Merges the open article ideas that ask the same question into one topic, and drops those an existing article already answers. New ideas are grouped as they come in; run this once after upgrading, to group the ones noted before. Safe to run again.

### `eveil:group-feature-ideas`

```bash
php artisan eveil:group-feature-ideas       # every project with open missing features from Reddit
php artisan eveil:group-feature-ideas 4     # one project
```

Merges the open missing features from Reddit that ask for the same capability into one, each thread counted, and drops those you already marked done or dismissed. Features found on competitor sites stay as they are, and a Reddit thread can join one. New requests are grouped as they come in; run this once after upgrading. Safe to run again.

### `eveil:agent-model`

```bash
php artisan eveil:agent-model                          # show every agent's current model
php artisan eveil:agent-model target-profile-deriver    # show or change one
```

Show or change which model an agent runs on, from the command line rather than the settings screen — the same values a settings screen edits, useful over SSH on a box with no browser open.
