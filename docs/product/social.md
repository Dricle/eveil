# Posting to X, Bluesky and Instagram

Eveil drafts posts for X, Bluesky and Instagram with the same writer as [LinkedIn](/product/linkedin). Each network has its own item in the main navigation, **X**, **Bluesky** and **Instagram**, badged with how many drafts are waiting on you. They publish differently:

- **Bluesky**: Eveil publishes for you, through Bluesky's own free API, once you approve a draft (or straight away, if you set Bluesky to Autonomous).
- **Instagram**: Eveil publishes for you once you approve a draft (or straight away, if you set Instagram to Autonomous), with an image it generates for each post.
- **X**: you post it yourself. X charges for every post made through its API, so Eveil does not use it. Click **Copy & open X**, which copies the draft and opens X with it pre-filled, post it, then click **Mark as posted** and paste the link to your post.

## Connecting Bluesky

From **Settings → Bluesky**, under the Connections group, enter your handle and an **app password**. Create one in Bluesky under Settings, Privacy and security, App passwords. It is not your account password: you can revoke it there at any time, and it cannot change your account. The account belongs to your organization, like a mailbox: grant it to whichever projects should post through it. The project you connect it from is granted straight away.

If Bluesky ever refuses the app password (you revoked it, or your handle moved), the account shows **Reconnect needed** and its drafts wait. Connect it again with a new app password to fix it.

## Connecting Instagram

Instagram connects through your organization's own Composio account: set it up once from **Settings → Composio**, a few minutes and free, following [Connecting services with Composio](/product/integrations). Then, from **Settings → Instagram**, click **Connect an Instagram account** and authorize Eveil on the page that opens. That page is run by Composio, the service that relays posts to Instagram, so you never have to create a Meta app. Only **Business** and **Creator** accounts can publish this way: switch a personal account for free in Instagram under Settings, Account type and tools. As with Bluesky, the account belongs to your organization and the project you connect it from is granted straight away. Disconnecting it also revokes Eveil's access on Composio's side.

If the button is greyed out, your organization has no Composio key yet: the screen links to where you add it.

## Connecting Instagram through your own Meta app

Composio is the quick way in. The other one is **your own Meta app**: more setup, but no third party sits between Eveil and Instagram. You can use either, or both on the same account.

**When an account is connected both ways, your Meta app always takes priority.** Eveil publishes and reads likes through it, and only uses Composio when the Meta app cannot: its token expired, or you stopped using it. The Instagram settings screen shows, for each account, which way it publishes through right now. So you can start on Composio today and add your Meta app later: nothing to disconnect, the account simply moves onto the Meta app.

Setting it up:

1. On [developers.facebook.com/apps](https://developers.facebook.com/apps), click **Create App**. Use case **Other**, app type **Business**, then a name and a contact email.
2. On the app's dashboard, under **Instagram**, click **Set up** and choose **API setup with Instagram login**.
3. Under **Business login settings**, add the **Redirect URI** shown on Eveil's Instagram screen (copy it with the button next to it) to the OAuth redirect URIs.
4. Under **App Roles → Roles**, add your Instagram account as an **Instagram tester**, then accept the invitation in Instagram under Settings, Apps and websites. While the app is in development mode, only testers can connect: enough for your own accounts, no App Review needed.
5. Copy the **Instagram app ID** and **Instagram app secret** (on the Instagram API setup page, not the Facebook app's own id) into **Settings → Instagram → Connect through your own Meta app**, and save.
6. Click **Connect through your Meta app** and authorize your account.

Two things to know about this way in:

- **Meta fetches each image itself**, from a link, where Composio receives it as a file. So Eveil's images must be reachable from the internet: on the cloud edition they are; on a self-hosted instance, see [`FILESYSTEM_DISK`](/self-hosted/configuration#environment-variables-env).
- **The token lasts 60 days and is renewed automatically** every day once it is ten days old. The screen shows until when it is valid. If it ever lapses, the account falls back on Composio when it has it, or asks you to connect again.

Each way in can be dropped on its own: **Stop using it** for the Meta app, **Remove** for Composio. The account stays on the other one. The bin icon disconnects the account entirely. Removing your Meta app from the screen moves every account that used it back onto Composio, and removes the ones that had only the Meta app.

X needs no account in Eveil.

## Cadence and tone

The cadence is set from the top of each network's queue: off, daily, weekly, every two weeks, or monthly. Each network gets its own drafts on its own rhythm. **Write one now** drafts one right away.

Tone lives in **Settings → AI instructions**, one box per network ("How X posts are written", "How Bluesky posts are written", "How Instagram posts are written"), separate from the email and LinkedIn ones. The Instagram box also steers the images, since the writer describes each picture before it is drawn.

## Where the content comes from

Every draft traces to something real. The writer looks at everything available and picks the strongest angle:

- **One of your own articles**, published from the [SEO page](/product/seo) in the last month and not shared on that network yet.
- **A client you just won**: two versions get drafted, one naming the client and one that doesn't ("a new client in logistics"). You choose which goes out; the other is rejected. Autonomous Bluesky only ever publishes the anonymous one.
- **Relevant industry news**, when there is a genuine angle for your product.
- **A knowledge base fact**: a feature, a proof point, your value proposition.
- **A new release on GitHub**: when one of the repositories linked to the project publishes a release, a draft about what changed is written from its release notes, once per release, on every network you post on. It waits for you, and you can ask for a video on it like any other draft. The release that was already out when you linked the repository is not announced. A repository that never publishes releases gets a digest of its merged pull requests instead: one draft once at least three have been merged, or a week after the oldest one, leaving out bot updates like dependency bumps. What was merged before you linked it is not announced either.
- **Whatever you tell Evie about**: "write a Bluesky post about the new pricing" has the writer draft it from that brief. It always waits for you, whatever the autonomy setting.

Every post includes your product's link (or the article's), since a post nobody can click through from does little. Instagram is the exception: links in a caption are not clickable there, so the caption names your product instead. The queue shows a counter against each network's limit: 280 characters on X, where any link counts as 23, 300 on Bluesky, and 2200 for an Instagram caption.

## Instagram images

Instagram has no text-only post, so every Instagram draft comes with a square image, generated from a short description the writer gives alongside the caption. The image shows on the draft before you approve it. By default it has no text in it. Want a headline, a short line or your site's address on your images? Say so in the Instagram box of **Settings → AI instructions**, or in the note when you ask for a new image, and give the exact words: they are drawn as written. The writer and the image model do not invent your brand: give them your own images under **Settings → Project → Visual identity** (see [below](#your-visual-identity)).

Not convinced? Click **New image** on the draft, optionally saying what should change ("brighter", "a close-up"). The new image appears beside the others a moment later: nothing is replaced, every image stays on the draft, and you click the one you want published. The first image is picked until you choose another. Each new image costs credits on the cloud edition.

If an image could not be generated, the draft says why and waits for you; approving it tries the image again before publishing.

## Videos

When moving pictures genuinely help a post (a feature shown in action, a launch, a before and after), the writer also asks for a short video, 12 to 24 seconds, in each network's own shape, and Eveil directs and renders it automatically. On Instagram it goes out as a full screen Reel (9:16), shared to your feed too, **instead of the image**; on Bluesky as a tall native video (9:16); on LinkedIn as a native video in 4:5, the shape its feed shows uncropped. On X it is landscape (16:9): since you post there by hand, click **Download the video** on the draft and attach it to your post. A plain announcement, a client win or a news post stays as it is. Any draft can also get one on demand: click **Make a video** on it. When a draft has both an image and a video, they sit side by side and the ringed one, marked **Publishing**, is what goes out: a new video is picked when it is made, and **Use this** on the image picks it back without losing the video.

Each video is made in one of seven styles, and Eveil rotates them so your videos do not all look alike: **Kinetic typography** (big moving type), **3D product showcase** (your screens in a tilted browser or phone, with a pointer and notes), **Editorial film** (a magazine look with serif titles and slow pictures), **Split-screen & before/after**, **Swiss motion poster** (a strict grid of flat colour and type), **Native chat & story** (messages and notifications as on a phone) and **Data & metrics story** (charts and numbers that draw themselves). When the instance can make images, a video may also get one or two pictures made for it. Before a new video reaches you, Eveil looks at a few of its frames, and when a line is cut off, hard to read or misspelt, it fixes the script and films it again, at no extra cost to you.

When the instance has an ElevenLabs key (the cloud edition does; on a self-hosted one, see [voice and music](/self-hosted/configuration#voice-and-music-for-videos-optional)), the video also gets music, and a narrator when the style tells a story: the type driven styles, Kinetic typography and Swiss motion poster, keep to music and sound effects. The narrator reads in your site's language, and the words show on screen as they are spoken. Most people watch with the sound off, so everything still reads on screen: the voice adds, it never carries. Under **Settings → Project → Brand → Video defaults** you can limit the styles Eveil picks from, choose the audio (Auto, Voiceover + music, or Music & SFX only), turn the spoken captions off, or give the ID of an ElevenLabs voice of your own. That voice has to be one the instance's own ElevenLabs account can use, so a voice made in your personal ElevenLabs account will not work on the cloud edition: when it cannot be used, a narrator from Eveil's own list reads instead.

The video shows on the draft once made, a minute or two after the caption. To change it, click **Edit the video**: it plays beside every version so far, each showing its style and what changed. Pause where something is off, say what should change ("the zoom lands on nothing", "slower here", "end on our pricing page"), and click **Make a new version**, or pick a different visual style / audio mode and click **Generate fresh take** for a completely new direction. You can also ask Evie in the chat ("redo the video of post #12 as a Swiss motion poster with music only"). Each version costs credits on the cloud edition. While a version is being made, the draft cannot be approved, so it never goes out without it. On an Autonomous network, a post that asked for a video waits for it, then publishes.

The videos film the screenshots under **Product screenshots** in your [visual identity](#your-visual-identity). When you have added none, Eveil photographs your homepage itself when it reads your site, on a desktop and on a phone, and also adds your logo and your site's sharing image when those kinds are empty: delete any you would rather not see, and it never replaces an image you added. Screenshots of the product itself, the screens behind the login, still make the best videos. They wear your brand, not Eveil's: colours from your logo, your style examples and your homepage, and the font your site uses when it is one of the fourteen installed, or the closest in feel.


## Your visual identity

Under **Settings → Project → Visual identity**, add the images every generated image should draw from, as the source of truth for how your brand looks. Only images you hold the rights to: you confirm it for each, since they are sent to the image model and end up in images published under your name. PNG, JPEG or WebP, up to 5 MB each; SVG is not supported, export it as PNG.

- **Logo**: placed in the images as it is, never redrawn. To leave it out, or place it a certain way, say so in the Instagram box of **Settings → AI instructions**. A new logo replaces the old one.
- **Official illustrations**: your mascot, your product shots, your illustrations. When one fits a post, the writer picks it and the image reuses it instead of inventing a similar one. Describe each ("the mascot waving", "the dashboard on a laptop"): the description is how the writer knows which fits.
- **Style examples**: visuals you already published. Every image follows their palette and look, without copying them.
- **Product screenshots**: screens of your product itself, filmed in the [videos](#videos), never sent to the image model. Full-size captures read best, since the camera zooms in. Describe what each screen shows: the description is how the video picks the right one. The six latest are used.

Each image is drawn from your logo, up to three style examples, and up to three illustrations picked for that post. Asking for a new image keeps the same picks. Images already drawn do not change when you edit the library.
## Reviewing a draft

Each post is shown the way its network will display it: your text, the picture or video that goes out with it, and the account it goes out from. It is an approximation: the network decides the final layout, and no likes or comments are made up.

Each draft shows why it was written beside the text. You can edit it, publish it (Bluesky, Instagram) or post it and mark it posted (X), reject it, or delete it. **Reject** keeps the draft and optionally asks why; that reason is fed back to the writer next time. **Delete** removes it with no trace. You also get an email when a new draft is waiting, unless Evie wrote it in a conversation you are already in.

Each draft shows the account it will be published as. With several Bluesky or Instagram accounts on the project, pick one right on the draft before approving.

## Teaching the writer what works

A published post has a **Mark as successful** button. Clicking it only ever helps *this project's* own future drafts on that network, so there is nothing to moderate.

Separately, each network has an **instance-wide bank** of proven posts, shared across every project on the instance and sampled into every draft for that network, the same idea as the LinkedIn bank. Bluesky and Instagram posts are checked daily for likes, and one that crosses the threshold joins that network's bank on its own: that number is measured by the network, so it is trusted the way a click is not. X posts are never read, so the X bank only grows by hand. A superadmin manages every network's bank, and the thresholds, from **App Settings → Post examples**.
