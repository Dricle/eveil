# API

Eveil has a JSON API for connecting it to the rest of your stack: read the companies and people it found into your CRM, push contacts you already have, put new people into a running campaign, or ask for a social post when something ships.

The API lives at `/api/v1` on your instance: `https://eveil.cloud/api/v1` on the cloud edition, or your own domain if you self-host.

## Tokens

A token belongs to your **organization** and reaches every one of its projects. Each request names the project it is about, in the URL.

Create one from **Settings → API**, under the Organization group. Only the organization's owners and admins can create or revoke tokens, since a token reaches projects a member may not be able to open. Give it a name that says what uses it ("CRM sync"). The token is shown **once**, right after you create it: copy it then. Eveil keeps only a hash of it and cannot show it again. Lost it? Revoke it and create another.

Tokens start with `eveil_`, so secret scanners (GitHub's included) can spot one committed by mistake. The same screen lists every token with when it was last used. **Revoke** cuts it off immediately.

Send the token as a bearer token on every request:

```bash
curl https://eveil.cloud/api/v1/projects \
  -H "Authorization: Bearer eveil_..." \
  -H "Accept: application/json"
```

## Projects

`GET /projects` lists the projects the token reaches, by name:

```json
{
  "data": [
    { "id": 1, "name": "Acme Analytics", "slug": "acme-analytics", "url": "https://acme.example", "analyzed": true, "organization_id": 1, "organization_name": "Acme" }
  ]
}
```

Every other path in this page sits under one project, by its `slug`: `GET /companies` below means `GET /api/v1/projects/acme-analytics/companies`. A project of another organization answers `404`, exactly like one that does not exist.

## Conventions

- **Lists are paginated**, 50 items per page, oldest first. The items are in `data`; `links.next` is the next page, or `null` on the last one. Add `?page=2` to fetch a page directly.
- **Ids are numbers.** An id that belongs to another project answers `404`, exactly like one that does not exist, even one of the same organization.
- **Errors** are JSON with a `message`. A request that fails validation answers `422` with an `errors` object, keyed by field.
- **Rate limit**: 60 requests a minute per organization, all its tokens together. Past that, `429` with a `Retry-After` header.

| Status | Meaning |
| --- | --- |
| `401` | No token, a wrong one, or a revoked one. |
| `404` | No such project for this token, or nothing with that id in the project. |
| `409` | The action does not apply right now (see enrolling below). |
| `422` | The request body is invalid. |
| `429` | Too many requests. Wait `Retry-After` seconds. |

## Companies

`GET /companies` lists every company in the project, including the ones you set aside (a client, a lost deal, a rejection), so a sync hears about those too. `GET /companies/{id}` returns one.

```json
{
  "id": 42,
  "name": "Example Ltd",
  "domain": "example.com",
  "website": "https://www.example.com",
  "industry": "Logistics software",
  "size": "11-50",
  "location": "Lyon, France",
  "language": "fr",
  "source": "web_search",
  "source_url": "https://...",
  "status": "new",
  "excluded": false,
  "approved": true,
  "contacts_status": "done",
  "contacts_count": 2,
  "discovered_at": "2026-10-01T09:12:00+00:00",
  "fit_score": 82,
  "evaluations": [
    { "profile": "Operations teams in mid-size logistics", "fit_score": 82, "fit_reason": "..." }
  ]
}
```

`status` uses the same values as the app: see [statuses](/product/statuses). `excluded` is true when that status stops outreach. `approved` is whether you gave the go-ahead on the company. `contacts_status` is the search for people there: `queued`, `done`, `failed`, or `null` before one was asked for. `fit_score` is the best score any target profile gave it; `evaluations` holds each profile's own score and the reason behind it.

## Contacts

`GET /contacts` lists the people found or added (`?email=` finds one by address, whatever the case), `GET /contacts/{id}` returns one. Someone who asked to be forgotten is never returned.

```json
{
  "id": 7,
  "name": "Jean Martin",
  "title": "Operations manager",
  "email": "jean@example.com",
  "email_status": "valid",
  "email_source": "scraped",
  "linkedin_url": null,
  "language": "fr",
  "source_url": "https://www.example.com/team",
  "status": "contacted",
  "discovered_at": "2026-10-01T09:15:00+00:00",
  "company": { "id": 42, "name": "Example Ltd", "domain": "example.com", "location": "Lyon, France" }
}
```

`email_source` says where the address came from (found on a page, guessed from a pattern, imported), and `email_status` whether it has been checked. Both mean the same as on the Contacts screen.

### Adding contacts

`POST /contacts` adds up to 500 people at once. It follows the same rules as the CSV import on the Contacts screen, field for field:

```json
{
  "contacts": [
    {
      "email": "jean@example.com",
      "first_name": "Jean",
      "last_name": "Martin",
      "title": "Operations manager",
      "linkedin_url": null,
      "company_name": "Example Ltd",
      "company_domain": "example.com"
    }
  ]
}
```

Every field is optional, but each contact needs an `email` or a `linkedin_url`. Any other field name is refused with a `422`. The company is matched on `company_domain` and created if the project does not have it yet; without a domain, the person is added with no company.

One bad contact does not fail the batch. The answer reports what happened to each one:

```json
{
  "imported": 1,
  "duplicates": 1,
  "rejected": [
    { "line": 3, "value": "", "reason": "Neither an email address nor a LinkedIn URL." }
  ],
  "rejected_count": 1,
  "truncated": false
}
```

`line` is the contact's position in your `contacts` list, starting at 1. A **duplicate** is someone the project already has, matched on the address (or the LinkedIn URL when there is no address): it is left untouched, never updated. A contact is **rejected** when it has neither an address nor a LinkedIn URL, the address is malformed, it appears twice in the same request, the person asked to be forgotten, or the address is on a suppression list.

Added addresses are not checked on the way in: the check before the first send is where an address has to prove itself, as with an import. Added people join a campaign like anyone else: on its next enrolment, or when you enrol below.

### Existing clients

`POST /known-clients` does what **Mark existing clients** does on the Companies screen: it marks people and companies you already work with as `client`, so no campaign ever writes to them. Each entry is an email address (that person) or a website (the whole company, and everyone found there):

```json
{ "entries": ["jean@example.com", "example.org"] }
```

Up to 500 entries. Someone Eveil doesn't have yet is added already marked, so a later search can't add them as new. It answers how many of each it marked:

```json
{ "companies": 1, "leads": 1 }
```

This is how a CRM keeps its customers out of your campaigns: see [Webhooks and CRM sync](/product/webhooks#recipe-your-crm-to-eveil).

### Deal outcomes

`PUT /contacts/{id}/status` and `PUT /companies/{id}/status` do what the status menu does in the app, for a CRM that knows how a conversation ended, even months later:

```json
{ "status": "won" }
```

Any status is accepted (`in_discussion`, `won`, `lost`, `client`, `rejected`...). A person's status travels to their company, a company's to everyone at it. A `won` is dated, and every campaign that person was in counts it among its wins, with the days it took from its first mail. It answers `204`, and sends `status.changed` to your webhooks like any other change.

## Outreach changes

`GET /outreach-decisions` lists what the [campaign review](/product/outreach) changed or wants to change, newest first, with its `reasoning`, its `status` and, for a new email, the `subject` and `body`.

`PATCH /outreach-decisions/{id}` answers one that is `proposed`:

```json
{ "decision": "reject", "reason": "We do not want to open with a question" }
```

`decision` is `approve` or `reject`. It answers the decision with its new status: `applied`, `rejected`, or `blocked` when the numbers no longer allow it.

## Review schedule

`GET /review-schedule` and `PUT /review-schedule` read and set how often the ads and campaign reviews run. Give one field or both:

```json
{ "ads_review_frequency": "weekly", "outreach_review_frequency": "off" }
```

Values are `off`, `daily`, `weekly`, `biweekly` and `monthly`. Campaigns cannot be reviewed daily.

## Campaigns

`GET /campaigns` lists the email campaigns, `GET /campaigns/{id}` returns one with its steps and their variants.

```json
{
  "id": 3,
  "name": "Operations teams",
  "status": "active",
  "target_profile": { "id": 1, "name": "Operations teams in mid-size logistics", "type": "customer" },
  "steps_count": 3,
  "live_leads_count": 18,
  "leads_count": 25,
  "sent_count": 22,
  "replies_count": 4,
  "next_action_at": "2026-10-07T08:30:00+00:00",
  "updated_at": "2026-10-02T14:00:00+00:00"
}
```

`leads_count` is everyone ever enrolled, `live_leads_count` those still in the sequence, `sent_count` and `replies_count` how many got at least one mail from you and wrote at least one back. `next_action_at` is when the next mail is owed, `null` when nothing is. `status` is one of `draft`, `active`, `paused`, `completed`, `archived`.

`GET /campaigns/{id}/leads` lists the people in a campaign and where each one is:

```json
{
  "id": 91,
  "contact_id": 7,
  "name": "Jean Martin",
  "email": "jean@example.com",
  "company": "Example Ltd",
  "status": "running",
  "last_step": 1,
  "next_action_at": "2026-10-07T08:30:00+00:00",
  "pause_reason": null,
  "sent": 1
}
```

`contact_id` is the contact's id in `/contacts`. `last_step` is the position of the last step done, so `0` means enrolled and not written to yet. `status` is one of `pending`, `running`, `paused`, `completed`, `failed`, `stopped`.

### Enrolling

`POST /campaigns/{id}/enrolments` does what **Add the people found since** does on a running campaign: everyone eligible joins it, under the same rules as activating it (the campaign's target profile, your approval on their company unless the project is Autonomous, nobody already in a sequence, nobody suppressed). It answers with how many joined:

```json
{ "enrolled": 4 }
```

`0` is a normal answer: nobody new was eligible, or the project has no mailbox to send from. The campaign must be `active`: on any other status the answer is `409`, since enrolling would start it. Activate it in the app first.

## Social posts

`POST /social-posts` asks Eveil to write one post, like **Write one now** on a network's queue.

```json
{ "platform": "bluesky", "brief": "We just shipped an API." }
```

`platform` is `linkedin`, `x` or `bluesky`. `brief` is optional, up to 2000 characters: with one, the post is about that, and it always waits for your approval in the app whatever the network's autonomy setting, the same as asking [Evie](/product/evie) for a post. Without one, Eveil picks its subject the way it does on the cadence (see [LinkedIn](/product/linkedin)).

The answer is `202` straight away: the post is written in the background and appears in the network's queue in the app a minute or so later.

## Ad conversions

`POST /conversions` reports a goal reached on your site (a sign-up, a purchase, whatever you advertise for) with the ad click id the visitor landed with. Eveil hands it to the network the click came from, so its bidding learns from it. Call it from your backend, never from the page: the token can do everything the API does.

```json
{ "gclid": "Cj0KCQ...", "occurred_at": "2026-11-25T10:42:00Z", "value": 49.90, "currency": "EUR" }
```

Exactly one of `gclid` (Google Ads), `msclkid` (Microsoft Advertising) or `fbclid` (Meta Ads). `occurred_at` defaults to now; `value` is optional, and `currency` defaults to the project's ads budget currency. The answer is `202` with `{ "id": 12, "platform": "google_ads", "duplicate": false }`; the same click reported again answers `200` with `duplicate: true` and is counted once. See [Reporting goals from your backend](/product/ads#reporting-goals-from-your-backend) for how to keep the click id until the goal happens.

## Everything else

The rest of what you can do in the app, and what [Evie](/product/evie) can do for you, has an endpoint too. Bodies and answers use the same fields the app shows; each endpoint below is under the project, as above.

| Endpoint | Does |
| --- | --- |
| `GET /target-profiles`, `GET /target-profiles/{id}` | Who the project is looking for. |
| `POST /target-profiles`, `PUT /target-profiles/{id}` | Write one, whole: `name`, `type` (`customer` or `partner`), the lists (`sectors`, `geography`, `job_titles`, `technologies`, `trigger_signals`, `search_queries`, arrays of strings) and the optional texts. A profile written here is yours: the next suggestion run leaves it alone. |
| `DELETE /target-profiles/{id}` | Delete one. |
| `GET /discovery-runs`, `GET /discovery-runs/{id}` | Searches for new companies, newest first, with their status and what they found. Filter with `?target_profile_id=`. |
| `POST /discovery-runs` | Start one for `target_profile_id`. Optional `guidance` steers this run only ("only around Lyon"), without changing the profile. |
| `POST /discovery-runs/{id}/cancel` | Stop a run that is still going. A finished one is left as it ended. |
| `GET /companies/{id}/notes`, `POST`, `PATCH /companies/{id}/notes/{note}`, `DELETE` | A company's timeline, newest first. `body` is the text. A note written through the API has no author. |
| `GET /contacts/{id}/notes`, `POST`, `PATCH /contacts/{id}/notes/{note}`, `DELETE` | A person's timeline, the same way. |
| `DELETE /companies`, `DELETE /contacts` | Delete every company, or every person, of the project, to start discovery over. Answers how many went. |
| `GET /knowledge-base`, `PUT /knowledge-base` | What Eveil knows about your product, the portrait every email and post starts from. A correction written here survives the next site analysis, as one made in the app does. |
| `GET /recommendations`, `POST /recommendations` | The acquisition and feature ideas on the dashboard. Each has a `key`. A new one takes `idea`, `evidence`, `impact` and `effort` (`high`, `medium`, `low`) and optionally `kind` (`acquisition` or `feature`). |
| `PATCH /recommendations/{key}` | Correct an idea, or decide it: `status` `done` or `archived`. |
| `DELETE /recommendations/{key}` | Remove one for good. Archiving keeps it on record as decided; this does not. |
| `POST /campaigns`, `PUT /campaigns/{id}` | Write a sequence whole: `target_profile_id` and `name` (when creating), and `steps`, each `{ "type": "email", "subject": ..., "body": ..., "intent": ... }` or `{ "type": "wait", "delay_hours": 72 }`. A new campaign is a draft; only a draft can be rewritten (`409` otherwise), and the steps sent replace all of them. Activate it in the app. |
| `DELETE /campaigns/{id}` | Delete a campaign, and where everyone in it stood. Mails already sent stay in the inbox. |
| `GET /social-posts`, `GET /social-posts/{id}`, `PATCH /social-posts/{id}`, `DELETE /social-posts/{id}` | The posts in every network's queue, newest first (`?platform=linkedin`), a draft's `body`, and deleting one. |
| `GET /articles`, `GET /articles/{id}`, `PATCH /articles/{id}`, `DELETE /articles/{id}` | The blog articles of the SEO page, a draft's `title`, `meta_description` or `body`, and deleting one. |
| `POST /articles` | Ask for one, about a `brief` or an open idea (`idea_id`). Answers `202`; the draft appears a few minutes later. |
| `GET /article-ideas`, `DELETE /article-ideas/{id}` | The open article ideas, the most asked first (`mentions` is how many threads asked, `details.threads` lists them), and dismissing one for good. |
| `GET /insights`, `PATCH /insights/{id}` | The open items of the Insights feed, newest first, article ideas only once five threads asked them (`?kind=competitor_mention`, `feature`, `acquisition` or `article`; `?unread=1`), and marking one: `read` `true` or `false`, or `status` `used` or `dismissed`. |
| `GET /reddit-replies`, `GET /reddit-replies/{id}`, `PATCH /reddit-replies/{id}`, `DELETE /reddit-replies/{id}` | The Reddit replies drafted for you, a draft's `body`, and deleting one. Posting stays in the app. |
| `GET /launch-venues`, `PATCH /launch-venues/{id}` | The [launch checklist](/product/launch), one row per place with its `state` (`todo`, `posted`, `dismissed`), copy and posts, and changing one: `dismissed` `true` or `false`, or its `draft`. |
| `POST /launch-venues` | Add a place the list does not have: `name`, `url`, `kind` (`launch_platform`, `community`, `review_site`, `deal_marketplace`, `directory`), and optionally `is_paid`, `price_note`, `cooldown_days`, `rules`. |
| `POST /launch-venues/{id}/submissions` | Record a post made there, by its `url`. |
| `GET /launch-tags`, `PUT /launch-tags` | What the product is, which decides the catalog places on the checklist: `tags`, any of `software`, `ai`, `dev`, `open_source`, `nocode`, `b2b`, `bitcoin`, and `chosen_by_user`, false while they are the website analysis's guess. `PUT` replaces the list. |

Lists of things that grow (runs, posts, articles, replies, insights, launch venues) are paginated like the others; the short ones (profiles, recommendations, ideas) come whole. A post, article or reply that is no longer a draft answers `409` to an edit. Publishing, approving and activating stay in the app, where you see what will go out.

## MCP

Eveil is also an [MCP](https://modelcontextprotocol.io) server, so an AI assistant can work with your projects directly: "which companies scored above 80 this week?", "add these five people and enrol them in the logistics campaign". It lives at `/mcp` on your instance (`https://eveil.cloud/mcp` on the cloud edition), and an assistant connects to it one of two ways. Either way it moves between projects on its own: ask about any of them in the same conversation.

### Signing in

The simplest way, and the only one for the connectors in Claude's or ChatGPT's web and desktop apps: add `https://eveil.cloud/mcp` (or `https://<your instance>/mcp`) as a custom connector. The assistant sends you to Eveil, you sign in if you aren't already, and click **Connect**.

The assistant then acts as you: it reaches every project you can open in Eveil yourself, in every organization you belong to, no more. Lose access to a project, or leave an organization, and the assistant loses it too, on the spot.

Your connected assistants are listed in your account, under **Connected assistants**. **Disconnect** cuts one off immediately.

### With a token

For a client that can send a header, the same tokens as the API work too, reaching every project of the organization that owns the token. Only owners and admins can create one, on **Settings → API**.

In Claude Code, Cursor or any client that reads an `.mcp.json`:

```json
{
  "mcpServers": {
    "eveil": {
      "type": "http",
      "url": "https://eveil.cloud/mcp",
      "headers": { "Authorization": "Bearer eveil_..." }
    }
  }
}
```

Or from a terminal with Claude Code:

```bash
claude mcp add --transport http eveil https://eveil.cloud/mcp \
  --header "Authorization: Bearer eveil_..."
```

### Tools

An assistant gets the same tools [Evie](/product/evie) has, every one of them, plus a few only an integration needs. All but `list-projects` and `create-project` take the project's slug as `project`; the assistant finds it with `list-projects`, and may leave it out when only one project is in reach.

| Tool | Does |
| --- | --- |
| `list-projects` | The projects in reach, with their slugs. |
| `create-project` | A new project from a product's website, read and analysed as if pasted in the app. Spends credits, so the assistant asks first. |
| `list-contacts` | Every person, page by page. |
| `add-contacts` | Add people you already have, up to 500 at a time. |
| `list-campaign-leads` | Who is in a campaign and where. |
| `enrol-campaign-leads` | Add everyone eligible to a running campaign. |

The tools Evie asks you to confirm in chat are marked as such for the assistant too, so it asks you before starting a discovery run or deleting anything.

Lists come 50 at a time: the assistant asks for the next `page` when it needs more. A token shares the API's rate limit, 60 calls a minute per organization for the API and MCP together. A signed-in assistant gets its own 60 a minute, per person.
