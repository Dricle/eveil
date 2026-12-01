---
name: release
description: "Use when the user asks for a new release of Eveil, in French or English (\"fais une release\", \"nouvelle release\", \"tag a version\", \"release notes\"). Suggests the semver tag from what changed since the last release, writes the release notes, and publishes with gh after the user approves."
---

# Release

Publishing is irreversible in practice: it pushes the tag (which triggers the Docker build) and `app/Actions/AnnounceReleases.php` reads the body once to draft social posts, never rereading it. Get the text right and get an explicit OK before publishing.

## 1. Collect what changed

```bash
git fetch origin main --tags
gh release list --limit 3
git log <last-tag>..origin/main --oneline
gh pr view <number> --json title,body   # for each merged PR
```

Read the PR bodies, not only the titles. For a commit with no PR, read the commit. If nothing changed since the last tag, say so and stop. If the user's current branch has work that is not on `origin/main`, tell them it will not be in the release.

## 2. Suggest the version

Take the highest level that applies:

- **Major**: a self hosted instance or an API/MCP client breaks without manual action (removed or renamed endpoint or tool, new required env var or service, manual data step).
- **Minor**: something new a user can see or do. Migrations that run on their own stay minor.
- **Patch**: only fixes, copy, internal work or dependency bumps.

Give the tag with one sentence saying which change decided it. A version the user names wins.

## 3. Write the notes

In English, saved to the scratchpad directory.

Eveil itself reads them. The brief is: "We just shipped {title}. Write about what changed for the people using the product, not about the code", followed by **only the first 4000 characters** of the body. So:

- Order sections by how much a user would care. The most postable feature comes first.
- One `##` section per feature or fix. The heading states the benefit as a sentence, e.g. "Campaigns say when credits block sending".
- Prose saying what the user can now do, or what was wrong and now works. Concrete numbers and names where the PR gives them. No class, table or job names.
- Never claim anything the PRs do not show: it ends up in public posts.
- No Dependabot bumps, refactors, tests or CI.
- Anything a self hoster must know goes last, under `## Upgrading a self hosted instance`. Omit the section when there is nothing.
- Everything meant to be posted about fits within the first 4000 characters. Check with `wc -m`.
- No dashes used as punctuation.
- End with `**Full Changelog**: https://github.com/Dricle/eveil/compare/<last-tag>...<new-tag>`.

## 4. Approve, then publish

Show the user the suggested tag and the full notes, and wait for their OK. Apply their edits and show again if the changes are large.

```bash
gh release create <new-tag> --target main --title <new-tag> --notes-file <file>
```

Reply with the release URL.
