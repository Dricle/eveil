@php
    $rows = [
        ['Entry price', 'Outreach Growth: $47/month billed monthly, $37.60 billed yearly [1]', 'Base: $39/month billed monthly, $32 billed yearly [2]'],
        ['Sends per month at entry', '5,000 [1]', '6,000 [2]'],
        ['Contacts at entry', '1,000 uploaded contacts [1]', '2,000 contacts [2]'],
        ['Top self-serve plan', 'Light Speed: $358/month, 500,000 emails [1]', 'Unlimited Prime: $379/month, 500,000 sends [2]'],
        ['Mailboxes', '"Unlimited Email Accounts" [1]', '"All Smartlead plans include unlimited email accounts" [2]'],
        ['Warm-up', '"Unlimited Email Warmup" [1], through a pool of "over 1,000,000+ real email accounts" [3]', 'Warm-up pool in tiers: Foundation on Base, Growth on Pro, Premium on Unlimited [2], a "private warmup network" of "vetted senders" [4]'],
        ['Lead data', '"Database of 450M+ B2B Leads", sold as a separate credits plan or in bundles [1]', 'Verified prospect emails: $59/month add-on on Base and Pro, included on the Unlimited plans [2]'],
        ['Agency features', 'Agency bundle: $555/month, 500,000 emails [1]', 'Client workspaces: $29/month add-on per client, 3 included on Unlimited Prime [2]'],
        ['Buying mailboxes', 'Not listed on Instantly\'s pricing page [1]', 'SmartSenders add-on, mailboxes bought in-app [2]'],
        ['Free trial', '"No credit card required" [1]', '"All plans come with a free trial and no credit card is required" [2]'],
    ];

    $sources = [
        ['Instantly pricing page', 'https://instantly.ai/pricing'],
        ['Smartlead pricing page, plan table and FAQ', 'https://www.smartlead.ai/pricing'],
        ['Instantly email warm-up page', 'https://instantly.ai/email-warmup'],
        ['Smartlead email warm-up page', 'https://www.smartlead.ai/email-warmup'],
    ];
@endphp
<x-marketing-compare
    title="Instantly vs Smartlead (December 2026): pricing, warm-up and limits compared"
    description="Instantly bundles a 450M+ lead database; Smartlead starts cheaper and is built for agencies. Prices and limits side by side, and a third option."
    heading="Instantly vs Smartlead"
    answer="pick Instantly if you want lead data and sending in one subscription. Pick Smartlead if you send at volume for several clients and want the cheapest entry plan and agency workspaces."
    :products="['Instantly', 'Smartlead']"
    :rows="$rows"
    checked="2026-12-13"
    :sources="$sources"
>
    <h2>Pricing in practice</h2>
    <ul>
        <li><strong>A founder sending 5,000 mails a month:</strong> Smartlead Base at $39, or Instantly Growth at $47. Smartlead is cheaper and allows slightly more [1][2].</li>
        <li><strong>You also need the leads:</strong> Instantly's Starter bundle (outreach and lead credits) is $94/month [1]. On Smartlead, Base plus the $59 verified-emails add-on comes to $98/month [2]. Close in price. Only Instantly's pricing page states the size of its database.</li>
        <li><strong>An agency at 100,000 mails a month or more:</strong> Instantly Hypergrowth is $107/month for 125,000 emails [1]. Smartlead Pro is $94/month for 90,000 sends, and Unlimited Smart is $174 for 150,000 [2]. Add $29 per client workspace on Smartlead.</li>
    </ul>

    <h2>Where Instantly is better</h2>
    <p>If you want lead data in the same place you send from, Instantly is the more complete package: the 450M+ database comes with its credits and bundle plans [1], and the mid-tier outreach plan (Hypergrowth, $107 for 125,000 emails) is cheap for the volume [1].</p>

    <h2>Where Smartlead is better</h2>
    <p>If you run outreach for several clients, Smartlead is built around it: per-client workspaces, mailboxes you can buy in-app, and a cheaper entry plan [2]. Its warm-up pool is private and vetted rather than open to any user [4].</p>

    <h2>What both have in common</h2>
    <p>Both are built for volume: many mailboxes, unlimited warm-up through a shared network of inboxes, and plans that scale to 500,000 mails a month [1][2]. That is the right model if you send tens of thousands of mails across many domains.</p>

    <h2>If neither fits: Eveil</h2>
    <p>Some teams do not want that model at all. Eveil sends a few researched mails a day from the one mailbox you already own, with no warm-up network and no tracking pixel. It finds companies live on the web and on maps instead of in a database, and it is open source (AGPL-3.0), so you can run it on your own server. It is not built for 100,000 mails a month.</p>
    <p>More detail: <a href="{{ route('blog.show', [15, 'eveil-vs-instantly-an-instantly-alternative-you-can-run-yourself']) }}">Eveil vs Instantly</a>.</p>
</x-marketing-compare>
