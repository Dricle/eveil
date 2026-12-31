@php
    use Illuminate\Support\Facades\Route;

    $channels = [
        ['icon' => 'mail', 'name' => 'Cold email'],
        ['icon' => 'linkedin', 'name' => 'LinkedIn'],
        ['icon' => 'x', 'name' => 'X'],
        ['icon' => 'bluesky', 'name' => 'Bluesky'],
        ['icon' => 'instagram', 'name' => 'Instagram'],
        ['icon' => 'arrow-big-up', 'name' => 'Reddit'],
        ['icon' => 'file-text', 'name' => 'SEO articles'],
        ['icon' => 'rocket', 'name' => 'Launch'],
        ['icon' => 'megaphone', 'name' => 'Ads'],
    ];

    $steps = [
        ['n' => '01', 'title' => 'Paste your URL', 'text' => 'That is the whole setup. Add a GitHub repo if you want a deeper technical read.'],
        ['n' => '02', 'title' => 'Eveil learns your product', 'text' => 'It reads your site, writes a product portrait and works out who buys it and why. You correct anything it got wrong.'],
        ['n' => '03', 'title' => 'Agents work every channel', 'text' => 'Emails, posts, articles and replies, all written from that same understanding. You approve as much or as little as you want.'],
    ];

    $emailStages = [
        ['icon' => 'scan-search', 'title' => 'Finds the companies', 'text' => 'Real companies that fit, read live and scored with the sentence that justifies it. Never a purchased list.'],
        ['icon' => 'user-round-search', 'title' => 'Finds the people', 'text' => 'The ones who would actually answer, found on the company\'s own pages, with addresses verified for free.'],
        ['icon' => 'send', 'title' => 'Writes and sends', 'text' => 'A sequence in the prospect\'s language, sent from your own mailbox at a human pace.'],
        ['icon' => 'reply', 'title' => 'Handles the replies', 'text' => 'Replies read back into one inbox. It pauses, reschedules, asks for the right contact, or suppresses.'],
    ];

    $contentChannels = [
        [
            'key' => 'social',
            'label' => 'LinkedIn, X, Bluesky & Instagram',
            'title' => 'Posts that sound like you',
            'text' => 'A fact about your product, a client you just won, your latest article or relevant industry news, drafted for each network and queued for approval. Instagram posts come with an image Eveil generates, and a post that shows a feature gets a short video of your product. LinkedIn, Bluesky and Instagram publish for you; X you copy and post yourself.',
        ],
        [
            'key' => 'seo',
            'label' => 'SEO',
            'title' => 'Articles your buyers search for',
            'text' => 'Finds what your buyers search for and your site does not answer yet: a missing feature page, a competitor comparison, a question asked on Reddit. Written in your site\'s language, ready to publish.',
        ],
        [
            'key' => 'reddit',
            'label' => 'Reddit',
            'title' => 'Replies in the right threads',
            'text' => 'Finds live subreddit threads and the "best X" discussions already ranking on Google, then drafts a genuinely useful reply in the thread\'s own tone for you to post.',
        ],
        [
            'key' => 'ads',
            'label' => 'Ads',
            'title' => 'Ads that pay for themselves',
            'text' => 'The same knowledge base and target profiles, driving the campaigns on your ad accounts inside a monthly budget you set. As often as you choose, Eveil reviews the numbers, launches new tests, keeps what brings you users and cuts what does not. It never spends past the budget.',
        ],
    ];

    $videoPoints = [
        ['icon' => 'sparkles', 'text' => 'In your brand: your colours, your fonts and your logo, read from your site.'],
        ['icon' => 'megaphone', 'text' => 'A voice over and music written for the post, with an ElevenLabs key.'],
        ['icon' => 'reply', 'text' => 'Pause where something is off, say what to change, get a new version.'],
    ];

    $autonomyLevels = [
        ['icon' => 'eye', 'name' => 'Supervised', 'text' => 'You approve each company and start each campaign yourself. Posts wait for your yes.', 'default' => false],
        ['icon' => 'sliders-horizontal', 'name' => 'Semi-auto', 'text' => 'You approve the companies. Eveil finds them, writes the campaign you start, and emails the people there.', 'default' => true],
        ['icon' => 'zap', 'name' => 'Autonomous', 'text' => 'End to end without you, safety checks on.', 'default' => false],
    ];

    $safetyChecks = ['Bounce rate', 'Daily limit', 'Opt-outs'];

    $principles = [
        ['icon' => 'ban', 'title' => 'No purchased database', 'text' => 'Every lead was found and read live.'],
        ['icon' => 'eye-off', 'title' => 'No tracking pixels', 'text' => 'No open rates, no rewritten links.'],
        ['icon' => 'bot', 'title' => 'No warm-up bot network', 'text' => 'Your real mailbox, at a human pace.'],
        ['icon' => 'hand', 'title' => 'No LinkedIn automation', 'text' => 'Posts on your profile and your company page, never fake connection requests.'],
    ];

    $faqs = [
        ['q' => 'Is Eveil only for cold email?', 'a' => 'No. Cold email is where it started and still the deepest channel, but the same agents now post on LinkedIn, X, Bluesky and Instagram, write SEO articles for your blog, find Reddit threads worth answering, list the launch platforms and directories worth posting your product to (with the copy for each), and run your paid ads inside a monthly budget you set.'],
        ['q' => 'Whose mailbox does it send from?', 'a' => 'Yours. Plain SMTP, no relay and no shared sending domain, so replies land where you already read mail. Presets cover Infomaniak, OVH, Gandi, Zoho, Gmail and Microsoft 365.'],
        ['q' => 'Where do the leads come from?', 'a' => 'A bundled search engine and the companies\' own pages, read live at qualification time. No purchased database, and no paid data API needed to start.'],
        ['q' => 'Can I see and change what the AI decided?', 'a' => 'At every step. The product portrait comes back for correction before anything is written, target profiles are editable, every draft can be rewritten, and your edits are never overwritten.'],
        ['q' => 'Will I get a surprise AI bill?', 'a' => 'There is no bill, only a balance. Credits are prepaid at one flat rate, never expire, and auto top-up only fires at the threshold you set.'],
        ['q' => 'Can I move to self-hosted later?', 'a' => 'It is the same AGPL-3.0 codebase: Docker, five minutes, your own AI key. Nothing is missing.'],
    ];

    $signupUrl = Route::has('register') ? route('register') : route('home');

    $description = 'Paste your product URL. Eveil finds clients by cold email, posts on LinkedIn, X, Bluesky and Instagram, writes SEO articles, joins the right Reddit threads and runs your ads. Open source, self-hostable.';

    // Has to stay in this block: Blade leaves it alone, but compiles
    // `@context` as a directive anywhere else in a template.
    $structuredData = [
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'Organization',
                '@id' => url('/#organization'),
                'name' => 'Eveil',
                'url' => route('home'),
                'logo' => asset('apple-touch-icon.png'),
                'email' => 'support@eveil.cloud',
                'sameAs' => ['https://github.com/Dricle/eveil'],
            ],
            [
                '@type' => 'WebSite',
                '@id' => url('/#website'),
                'name' => 'Eveil',
                'url' => route('home'),
                'publisher' => ['@id' => url('/#organization')],
            ],
            [
                '@type' => 'SoftwareApplication',
                '@id' => url('/#software'),
                'name' => 'Eveil',
                'description' => $description,
                'url' => route('home'),
                'image' => asset('og.png'),
                'applicationCategory' => 'BusinessApplication',
                'operatingSystem' => 'Web',
                'license' => 'https://github.com/Dricle/eveil/blob/main/LICENSE',
                'offers' => [
                    '@type' => 'Offer',
                    'name' => 'Self-hosted',
                    'price' => '0',
                    'priceCurrency' => 'USD',
                ],
                'publisher' => ['@id' => url('/#organization')],
            ],
        ],
    ];
@endphp
<x-marketing-layout
    :title="config('app.name') . ' - your AI marketing team, from one URL'"
    :description="$description"
>
    <script type="application/ld+json">{!! json_encode($structuredData, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>

    <div class="border-b border-[color:rgb(var(--m-ink)/.08)] px-4 py-2.5 flex flex-wrap justify-center items-center gap-3 text-[13px] text-[color:rgb(var(--m-ink)/.72)] text-center">
        <span class="font-[Geist_Mono,monospace] text-[11px] tracking-[.08em] uppercase text-[color:var(--m-accent)] border border-[color:rgb(var(--m-accent-rgb)/.35)] rounded-full px-[9px] py-[2px]">Free trial</span>
        <span>5,000 credits at signup. No card.</span>
    </div>

    {{-- Hero --}}
    <section id="top" class="relative overflow-hidden border-b border-[color:rgb(var(--m-ink)/.08)]">
        <div class="hero-glow absolute inset-0 pointer-events-none" aria-hidden="true"></div>
        <div class="hero-grid absolute inset-0 pointer-events-none" aria-hidden="true"></div>

        <div class="relative max-w-[1180px] mx-auto px-6 pt-16 pb-12 sm:pt-20 sm:pb-16 lg:pt-24 lg:pb-20 text-center">
            <div class="reveal inline-flex items-center gap-[9px] border border-[color:rgb(var(--m-ink)/.14)] bg-[color:rgb(var(--m-ink)/.03)] rounded-full px-[14px] py-[6px] font-[Geist_Mono,monospace] text-[11.5px] tracking-[.06em] uppercase text-[color:rgb(var(--m-ink)/.7)] mb-6">
                <span class="anim-pulse w-[6px] h-[6px] rounded-full bg-[color:var(--m-accent)] block"></span>
                <span>AI marketing, open source</span>
            </div>
            <h1 class="reveal font-[Sora,sans-serif] font-semibold text-[38px] sm:text-[50px] lg:text-[68px] leading-[1.04] tracking-[-.035em] mx-auto mb-[22px] max-w-[18ch] [text-wrap:balance]" style="--delay: .08s">
                Your marketing team, from a <span class="bg-[linear-gradient(90deg,var(--m-accent),var(--m-violet))] bg-clip-text text-transparent">single URL.</span></h1>
            <p class="reveal text-[17px] sm:text-[19px] leading-[1.6] max-w-[56ch] mx-auto mb-8 sm:mb-10 text-[color:rgb(var(--m-ink)/.66)] [text-wrap:pretty]" style="--delay: .16s">
                Paste your product URL. Eveil learns what you sell and who buys it, then finds you clients by
                email, posts for you on social media, writes your SEO articles and joins the right Reddit threads.</p>

            <form action="{{ $signupUrl }}" method="get" style="--delay: .24s"
                  class="reveal max-w-[600px] mx-auto bg-[linear-gradient(180deg,rgb(var(--m-ink)/.055),rgb(var(--m-ink)/.02))] border border-[color:rgb(var(--m-ink)/.12)] rounded-2xl p-5 text-left shadow-[0_20px_60px_-20px_rgb(var(--m-accent-rgb)/.25)]">
                <label for="url"
                       class="block font-[Geist_Mono,monospace] text-[11px] tracking-[.08em] uppercase text-[color:rgb(var(--m-ink)/.68)] mb-[9px]">Your
                    product URL</label>
                <div class="flex gap-[9px]">
                    <input id="url" name="url" type="text" inputmode="url" autocapitalize="none" autocorrect="off" spellcheck="false" required placeholder="yourproduct.com" class="field flex-1 min-w-0 font-[Geist_Mono,monospace]">
                    <button type="submit" class="cta-btn group inline-flex items-center gap-2 border-0 rounded-lg font-[Sora,sans-serif] font-semibold text-[15px] px-[22px] py-3 cursor-pointer whitespace-nowrap">
                        Start free
                        <x-marketing.icon name="arrow-right" class="w-4 h-4 transition-transform group-hover:translate-x-[3px]" />
                    </button>
                </div>
                <p class="mt-[13px] text-[13.5px] text-[color:rgb(var(--m-ink)/.68)]">No card, no setup wizard. You see
                    what it understood before it writes a word.</p>
            </form>

            <p class="reveal mt-5 text-[14px] text-[color:rgb(var(--m-ink)/.68)]" style="--delay: .28s">
                Rather ask a person first? <a href="{{ route('contact') }}" class="text-[color:var(--m-accent)]">Write to us</a>
                or email <a href="mailto:support@eveil.cloud" class="text-[color:var(--m-accent)]">support@eveil.cloud</a>.</p>

            <div class="mt-10">
                <div class="reveal font-[Geist_Mono,monospace] text-[11px] tracking-[.08em] uppercase text-[color:rgb(var(--m-ink)/.68)] mb-4" style="--delay: .3s">
                    One knowledge base, every channel
                </div>
                <ul class="flex flex-wrap justify-center gap-[10px]">
                    @foreach ($channels as $channel)
                        <li class="reveal" style="--delay: {{ .34 + $loop->index * .06 }}s">
                            <span class="anim-float inline-flex items-center gap-2 border border-[color:rgb(var(--m-ink)/.12)] bg-[color:var(--m-panel)] rounded-full pl-3 pr-4 py-[7px] text-[14px] text-[color:rgb(var(--m-ink)/.82)]" style="--delay: {{ $loop->index * .4 }}s">
                                <x-marketing.icon :name="$channel['icon']" class="w-4 h-4 text-[color:var(--m-accent)]" />
                                {{ $channel['name'] }}
                            </span>
                        </li>
                    @endforeach
                </ul>
            </div>

            <figure class="reveal mt-14 border border-[color:rgb(var(--m-ink)/.12)] rounded-2xl overflow-hidden bg-[color:var(--m-panel)] shadow-[0_40px_120px_-40px_rgb(var(--m-accent-rgb)/.35)]" style="--delay: .2s">
                <div class="flex items-center gap-[7px] px-[14px] py-[11px] border-b border-[color:rgb(var(--m-ink)/.08)]">
                    <span class="w-[9px] h-[9px] rounded-full bg-[color:rgb(var(--m-ink)/.18)] block"></span>
                    <span class="w-[9px] h-[9px] rounded-full bg-[color:rgb(var(--m-ink)/.18)] block"></span>
                    <span class="w-[9px] h-[9px] rounded-full bg-[color:rgb(var(--m-ink)/.18)] block"></span>
                    <span class="font-[Geist_Mono,monospace] text-[11px] text-[color:rgb(var(--m-ink)/.68)] ml-[10px]">project dashboard</span>
                </div>
                <img src="{{ asset('screenshot.png') }}" alt="Eveil project dashboard" class="block w-full h-auto">
            </figure>
        </div>
    </section>

    {{-- How it works --}}
    <section id="how" class="border-b border-[color:rgb(var(--m-ink)/.08)]">
        <div class="max-w-[1180px] mx-auto px-6 py-16 lg:py-20">
            <div class="reveal font-[Geist_Mono,monospace] text-[11.5px] tracking-[.1em] uppercase text-[color:var(--m-accent)] mb-[14px]">
                How it works
            </div>
            <h2 class="reveal font-[Sora,sans-serif] font-semibold text-[28px] sm:text-[34px] lg:text-[40px] leading-[1.12] tracking-[-.03em] mb-8 lg:mb-11 max-w-[24ch]">
                One input. Everything else is drafted for you.</h2>
            <ol class="grid grid-cols-1 md:grid-cols-3 gap-[14px]">
                @foreach ($steps as $step)
                    <li class="reveal lift bg-[color:var(--m-panel)] border border-[color:rgb(var(--m-ink)/.09)] rounded-xl overflow-hidden" style="--delay: {{ $loop->index * .12 }}s">
                        <div class="h-[168px] border-b border-[color:rgb(var(--m-ink)/.07)] bg-[radial-gradient(80%_90%_at_50%_100%,rgb(var(--m-accent-rgb)/.08),transparent)] flex items-center justify-center px-6" aria-hidden="true">
                            @if ($loop->index === 0)
                                {{-- A URL being typed --}}
                                <div class="w-full max-w-[260px]">
                                    <div class="flex items-center gap-2 border border-[color:rgb(var(--m-ink)/.16)] bg-[color:var(--m-ground)] rounded-lg px-3 py-[10px]">
                                        <x-marketing.icon name="globe" class="w-4 h-4 shrink-0 text-[color:rgb(var(--m-ink)/.68)]" />
                                        <span class="anim-typing font-[Geist_Mono,monospace] text-[13px] text-[color:var(--m-text)]">yourproduct.com</span>
                                        <span class="anim-blink w-[2px] h-4 bg-[color:var(--m-accent)] -ml-1"></span>
                                    </div>
                                    <div class="mt-3 ml-auto w-fit inline-flex items-center gap-1 rounded-md bg-[color:var(--m-accent)] text-[color:var(--m-on-accent)] font-[Sora,sans-serif] font-semibold text-[12px] px-3 py-[6px] float-right">
                                        Start <x-marketing.icon name="arrow-right" class="w-3 h-3" />
                                    </div>
                                </div>
                            @elseif ($loop->index === 1)
                                {{-- The product portrait filling in --}}
                                <div class="w-full max-w-[260px] border border-[color:rgb(var(--m-ink)/.12)] bg-[color:var(--m-ground)] rounded-lg p-4">
                                    <div class="flex items-center gap-2 mb-3 text-[12px] font-[Geist_Mono,monospace] uppercase tracking-[.06em] text-[color:rgb(var(--m-ink)/.68)]">
                                        <x-marketing.icon name="sparkles" class="w-4 h-4 text-[color:var(--m-accent)]" /> Product portrait
                                    </div>
                                    @foreach (['Sells', 'Buyers', 'Why they switch'] as $row)
                                        <div class="flex items-center gap-2 mb-[9px] last:mb-0">
                                            <span class="w-[86px] shrink-0 text-[11.5px] text-[color:rgb(var(--m-ink)/.68)]">{{ $row }}</span>
                                            <span class="mock-line anim-fill flex-1 !bg-[color:rgb(var(--m-accent-rgb)/.35)]" style="--delay: {{ $loop->index * .35 }}s"></span>
                                            <x-marketing.icon name="check" class="anim-pop w-[14px] h-[14px] text-[color:var(--m-accent)]" style="--delay: {{ $loop->index * .35 }}s" />
                                        </div>
                                    @endforeach
                                </div>
                            @else
                                {{-- One brain fanning out to every channel --}}
                                @php
                                    $fanHeight = 152;
                                    $fanStep = ($fanHeight - 18) / (count($channels) - 1);
                                @endphp
                                <div class="relative w-full max-w-[260px]" style="height: {{ $fanHeight }}px">
                                    <svg viewBox="0 0 260 {{ $fanHeight }}" class="absolute inset-0 w-full h-full" fill="none">
                                        @foreach ($channels as $channel)
                                            <path d="M58 {{ $fanHeight / 2 }} C 130 {{ $fanHeight / 2 }}, 130 {{ $loop->index * $fanStep + 9 }}, 228 {{ $loop->index * $fanStep + 9 }}" stroke="rgb(var(--m-accent-rgb)/.4)" stroke-width="1.2" class="anim-flow" />
                                        @endforeach
                                    </svg>
                                    <div class="anim-pulse absolute left-[14px] w-11 h-11 rounded-xl bg-[color:var(--m-accent)] text-[color:var(--m-on-accent)] flex items-center justify-center" style="top: {{ $fanHeight / 2 - 22 }}px">
                                        <x-marketing.icon name="brain" class="w-6 h-6" />
                                    </div>
                                    @foreach ($channels as $channel)
                                        <div class="absolute right-[14px] w-[18px] h-[18px] rounded-[5px] border border-[color:rgb(var(--m-ink)/.16)] bg-[color:var(--m-panel)] flex items-center justify-center text-[color:var(--m-accent)]" style="top: {{ $loop->index * $fanStep }}px">
                                            <x-marketing.icon :name="$channel['icon']" class="w-[11px] h-[11px]" />
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                        <div class="px-6 pt-[22px] pb-7">
                            <div class="font-[Geist_Mono,monospace] text-[12px] text-[color:var(--m-accent)] mb-[10px]">{{ $step['n'] }}</div>
                            <h3 class="font-[Sora,sans-serif] font-semibold text-[20px] tracking-[-.02em] mb-[10px]">{{ $step['title'] }}</h3>
                            <p class="text-[15px] text-[color:rgb(var(--m-ink)/.68)]">{{ $step['text'] }}</p>
                        </div>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    {{-- Channels --}}
    <section id="channels" class="border-b border-[color:rgb(var(--m-ink)/.08)] bg-[color:var(--m-band)]">
        <div class="max-w-[1180px] mx-auto px-6 py-16 lg:py-20">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-8 lg:gap-[60px] md:items-end mb-8 lg:mb-11">
                <div class="reveal">
                    <div class="font-[Geist_Mono,monospace] text-[11.5px] tracking-[.1em] uppercase text-[color:var(--m-accent)] mb-[14px]">
                        What it does
                    </div>
                    <h2 class="font-[Sora,sans-serif] font-semibold text-[28px] sm:text-[34px] lg:text-[40px] leading-[1.12] tracking-[-.03em]">
                        Outreach and content, from the same brain.</h2>
                </div>
                <p class="reveal text-[color:rgb(var(--m-ink)/.68)] max-w-[48ch]" style="--delay: .1s">Every agent reads the same understanding of
                    your product and your buyers, so nothing is explained twice and no channel contradicts another.</p>
            </div>

            {{-- Cold email: the core channel gets the wide card --}}
            <div class="reveal border border-[color:rgb(var(--m-accent-rgb)/.35)] bg-[linear-gradient(180deg,rgb(var(--m-accent-rgb)/.07),rgb(var(--m-accent-rgb)/.015))] rounded-2xl p-6 sm:p-8 lg:p-10 mb-[14px]">
                <div class="grid grid-cols-1 lg:grid-cols-[.9fr_1.1fr] gap-8 lg:gap-12">
                    <div>
                        <div class="flex items-center gap-3 mb-4">
                            <span class="w-9 h-9 rounded-lg bg-[color:rgb(var(--m-accent-rgb)/.14)] text-[color:var(--m-accent)] flex items-center justify-center">
                                <x-marketing.icon name="mail" class="w-5 h-5" />
                            </span>
                            <span class="font-[Geist_Mono,monospace] text-[11px] tracking-[.08em] uppercase text-[color:var(--m-accent)]">Cold email</span>
                            <span class="font-[Geist_Mono,monospace] text-[10px] tracking-[.08em] uppercase text-[color:rgb(var(--m-ink)/.68)] border border-[color:rgb(var(--m-ink)/.18)] rounded-full px-2 py-[1px]">Core</span>
                        </div>
                        <h3 class="font-[Sora,sans-serif] font-semibold text-[26px] sm:text-[30px] leading-[1.15] tracking-[-.025em] mb-4">
                            From a URL to replies in your inbox.</h3>
                        <p class="text-[15.5px] text-[color:rgb(var(--m-ink)/.68)] mb-4">Eveil does the research and
                            outreach a person would do by hand, at a scale no person has time for. From the mailbox you
                            already own, with daily caps, gradual ramp-up and a circuit breaker that stops
                            a mailbox when too many emails bounce.</p>
                        <p class="text-[14px] text-[color:rgb(var(--m-ink)/.68)] mb-6">A market that turns out to be forty
                            companies is reported as forty, never padded to fill a quota.</p>

                        {{-- A reply landing in the inbox --}}
                        <div class="anim-float max-w-[380px] border border-[color:rgb(var(--m-ink)/.12)] bg-[color:var(--m-ground)] rounded-xl p-4 shadow-[0_20px_50px_-25px_rgba(0,0,0,.8)]" aria-hidden="true">
                            <div class="flex items-center gap-2 mb-2">
                                <span class="anim-pulse w-2 h-2 rounded-full bg-[color:var(--m-success)] block"></span>
                                <span class="font-[Geist_Mono,monospace] text-[10.5px] tracking-[.08em] uppercase text-[color:var(--m-success)]">New reply</span>
                                <span class="ml-auto font-[Geist_Mono,monospace] text-[10.5px] text-[color:rgb(var(--m-ink)/.68)]">2 min ago</span>
                            </div>
                            <div class="text-[13.5px] font-semibold mb-1">Re: your product for their team</div>
                            <div class="text-[13.5px] text-[color:rgb(var(--m-ink)/.68)]">"Interesting timing, we were just looking at this. Free for a call Thursday?"</div>
                        </div>
                    </div>
                    <ol class="grid grid-cols-1 sm:grid-cols-2 gap-[12px] content-start">
                        @foreach ($emailStages as $stage)
                            <li class="reveal lift bg-[color:var(--m-panel)] border border-[color:rgb(var(--m-ink)/.09)] rounded-xl px-5 py-5" style="--delay: {{ .1 + $loop->index * .08 }}s">
                                <div class="flex items-center justify-between mb-3">
                                    <span class="w-9 h-9 rounded-lg bg-[color:rgb(var(--m-accent-rgb)/.1)] text-[color:var(--m-accent)] flex items-center justify-center">
                                        <x-marketing.icon :name="$stage['icon']" class="w-[18px] h-[18px]" />
                                    </span>
                                    <span class="font-[Geist_Mono,monospace] text-[11.5px] text-[color:rgb(var(--m-ink)/.68)]">0{{ $loop->iteration }}</span>
                                </div>
                                <h4 class="font-[Sora,sans-serif] font-semibold text-[17px] tracking-[-.02em] mb-[6px]">{{ $stage['title'] }}</h4>
                                <p class="text-[14px] text-[color:rgb(var(--m-ink)/.68)]">{{ $stage['text'] }}</p>
                            </li>
                        @endforeach
                    </ol>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-[14px]">
                @foreach ($contentChannels as $channel)
                    <div class="reveal lift bg-[color:var(--m-panel)] border border-[color:rgb(var(--m-ink)/.09)] rounded-xl overflow-hidden" style="--delay: {{ $loop->index * .1 }}s">
                        <div class="h-[150px] border-b border-[color:rgb(var(--m-ink)/.07)] bg-[radial-gradient(80%_90%_at_50%_100%,rgb(var(--m-accent-rgb)/.07),transparent)] flex items-center justify-center px-5" aria-hidden="true">
                            @if ($channel['key'] === 'social')
                                <div class="w-full max-w-[220px] border border-[color:rgb(var(--m-ink)/.12)] bg-[color:var(--m-ground)] rounded-lg p-3">
                                    <div class="flex items-center gap-2 mb-3">
                                        <span class="w-6 h-6 rounded-full bg-[linear-gradient(135deg,var(--m-accent),var(--m-violet))] block"></span>
                                        <span class="mock-line w-16"></span>
                                        <span class="ml-auto flex gap-1 text-[color:rgb(var(--m-ink)/.68)]">
                                            <x-marketing.icon name="linkedin" class="w-3 h-3" />
                                            <x-marketing.icon name="x" class="w-3 h-3" />
                                            <x-marketing.icon name="bluesky" class="w-3 h-3" />
                                        </span>
                                    </div>
                                    <span class="mock-line mb-[6px]"></span>
                                    <span class="mock-line w-4/5 mb-3"></span>
                                    <div class="flex items-center justify-between">
                                        <span class="font-[Geist_Mono,monospace] text-[9.5px] tracking-[.06em] uppercase text-[color:rgb(var(--m-ink)/.68)]">Awaiting approval</span>
                                        <span class="anim-pulse rounded bg-[color:var(--m-accent)] text-[color:var(--m-on-accent)] text-[10.5px] font-semibold px-2 py-[2px]">Approve</span>
                                    </div>
                                </div>
                            @elseif ($channel['key'] === 'seo')
                                <div class="w-full max-w-[220px] border border-[color:rgb(var(--m-ink)/.12)] bg-[color:var(--m-ground)] rounded-lg p-3">
                                    <div class="flex items-center gap-2 mb-2 text-[color:rgb(var(--m-ink)/.68)]">
                                        <x-marketing.icon name="scan-search" class="w-3 h-3" />
                                        <span class="mock-line flex-1 !h-[5px]"></span>
                                    </div>
                                    <div class="font-[Geist_Mono,monospace] text-[9.5px] text-[color:var(--m-success)] mb-1">yourproduct.com/blog</div>
                                    <div class="text-[12px] font-semibold text-[color:var(--m-blue)] leading-tight mb-2">Your product vs. the usual suspects</div>
                                    <span class="mock-line w-full mb-[5px] !h-[5px]"></span>
                                    <div class="flex items-center gap-1 text-[color:var(--m-success)] text-[11px] font-semibold">
                                        <x-marketing.icon name="trending-up" class="w-[14px] h-[14px]" /> Ranking
                                    </div>
                                </div>
                            @elseif ($channel['key'] === 'reddit')
                                <div class="w-full max-w-[220px] border border-[color:rgb(var(--m-ink)/.12)] bg-[color:var(--m-ground)] rounded-lg p-3">
                                    <div class="flex gap-2">
                                        <div class="flex flex-col items-center text-[color:var(--m-orange)]">
                                            <x-marketing.icon name="arrow-big-up" class="w-4 h-4" />
                                            <span class="text-[10.5px] font-semibold">284</span>
                                        </div>
                                        <div class="flex-1">
                                            <div class="text-[11.5px] leading-tight mb-2">What tool do you use for this?</div>
                                            <div class="border-l-2 border-[color:rgb(var(--m-accent-rgb)/.5)] pl-2">
                                                <span class="font-[Geist_Mono,monospace] text-[9px] tracking-[.06em] uppercase text-[color:var(--m-accent)]">Your draft</span>
                                                <span class="mock-line anim-shimmer mt-1 mb-[5px] !h-[5px]"></span>
                                                <span class="mock-line anim-shimmer w-3/4 !h-[5px]"></span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @else
                                <div class="w-full max-w-[220px] border border-[color:rgb(var(--m-ink)/.12)] bg-[color:var(--m-ground)] rounded-lg p-3">
                                    <div class="flex items-center gap-2 mb-3 text-[color:rgb(var(--m-ink)/.68)]">
                                        <x-marketing.icon name="megaphone" class="w-3 h-3" />
                                        <span class="font-[Geist_Mono,monospace] text-[9.5px] tracking-[.06em] uppercase">This month</span>
                                        <span class="ml-auto font-[Geist_Mono,monospace] text-[9.5px] text-[color:rgb(var(--m-ink)/.7)]">$340 / $500</span>
                                    </div>
                                    <span class="block h-[5px] rounded-full bg-[color:rgb(var(--m-ink)/.08)] mb-3 overflow-hidden"><span class="block h-full w-[68%] rounded-full bg-[color:var(--m-accent)]"></span></span>
                                    <div class="flex items-center justify-between">
                                        <span class="font-[Geist_Mono,monospace] text-[9.5px] tracking-[.06em] uppercase text-[color:rgb(var(--m-ink)/.68)]">Test B kept</span>
                                        <span class="flex items-center gap-1 text-[color:var(--m-success)] text-[11px] font-semibold"><x-marketing.icon name="trending-up" class="w-[14px] h-[14px]" /> +18%</span>
                                    </div>
                                </div>
                            @endif
                        </div>
                        <div class="px-6 pt-[22px] pb-7">
                            <div class="font-[Geist_Mono,monospace] text-[11px] tracking-[.08em] uppercase text-[color:var(--m-accent)] mb-3">{{ $channel['label'] }}</div>
                            <h3 class="font-[Sora,sans-serif] font-semibold text-[20px] tracking-[-.02em] mb-[10px]">{{ $channel['title'] }}</h3>
                            <p class="text-[14.5px] text-[color:rgb(var(--m-ink)/.68)]">{{ $channel['text'] }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Videos --}}
    <section id="videos" class="border-b border-[color:rgb(var(--m-ink)/.08)]">
        <div class="max-w-[1180px] mx-auto px-6 py-16 lg:py-20 grid grid-cols-1 lg:grid-cols-[1.1fr_.9fr] gap-10 lg:gap-16 lg:items-center">
            <div class="reveal">
                <div class="font-[Geist_Mono,monospace] text-[11.5px] tracking-[.1em] uppercase text-[color:var(--m-accent)] mb-[14px]">
                    Product videos
                </div>
                <h2 class="font-[Sora,sans-serif] font-semibold text-[28px] sm:text-[34px] lg:text-[40px] leading-[1.12] tracking-[-.03em] mb-[18px]">
                    A video of your product, for the post that needs one.</h2>
                <p class="text-[color:rgb(var(--m-ink)/.68)] mb-6">When a post shows a feature, Eveil directs a short video
                    of it: your own screenshots, filmed by a camera that zooms in, points and clicks, between scenes of
                    animated type. No designer, no editing software, no stock footage.</p>
                <ul class="grid gap-3 mb-6">
                    @foreach ($videoPoints as $point)
                        <li class="flex items-start gap-3 text-[15px] text-[color:rgb(var(--m-ink)/.72)]">
                            <span class="w-8 h-8 shrink-0 rounded-lg bg-[color:rgb(var(--m-accent-rgb)/.1)] text-[color:var(--m-accent)] flex items-center justify-center">
                                <x-marketing.icon :name="$point['icon']" class="w-4 h-4" />
                            </span>
                            <span class="pt-[5px]">{{ $point['text'] }}</span>
                        </li>
                    @endforeach
                </ul>
                <div class="flex flex-wrap gap-2" aria-hidden="true">
                    @foreach (['Instagram Reel 9:16', 'Bluesky 9:16', 'LinkedIn 4:5', 'X 16:9'] as $shape)
                        <span class="font-[Geist_Mono,monospace] text-[11px] tracking-[.06em] uppercase text-[color:rgb(var(--m-ink)/.68)] border border-[color:rgb(var(--m-ink)/.14)] rounded-full px-[10px] py-[3px]">{{ $shape }}</span>
                    @endforeach
                </div>
            </div>
            <figure class="reveal flex flex-col items-center gap-4" style="--delay: .1s">
                <video class="w-full max-w-[320px] aspect-[9/16] rounded-[28px] border border-[color:rgb(var(--m-ink)/.14)] bg-[color:var(--m-ground)] shadow-[0_30px_80px_-30px_rgb(var(--m-accent-rgb)/.35)]"
                    src="/videos/social-video.mp4" poster="/videos/social-video.jpg" autoplay muted loop playsinline controls preload="metadata">
                </video>
                <figcaption class="max-w-[320px] text-center text-[13px] text-[color:rgb(var(--m-ink)/.68)]">
                    Made by Eveil for one of its own Instagram posts, then refined in the editor just by saying what to change. Turn the sound on: the voice and music are generated too.
                </figcaption>
            </figure>
        </div>
    </section>

    {{-- Control --}}
    <section class="border-b border-[color:rgb(var(--m-ink)/.08)]">
        <div class="max-w-[1180px] mx-auto px-6 py-16 lg:py-20 grid grid-cols-1 lg:grid-cols-[1fr_1.1fr] gap-8 lg:gap-16 lg:items-center">
            <div class="reveal">
                <div class="font-[Geist_Mono,monospace] text-[11.5px] tracking-[.1em] uppercase text-[color:var(--m-accent)] mb-[14px]">
                    You stay in charge
                </div>
                <h2 class="font-[Sora,sans-serif] font-semibold text-[28px] sm:text-[34px] lg:text-[40px] leading-[1.12] tracking-[-.03em] mb-[18px]">
                    Choose how much it does on its own.</h2>
                <p class="text-[color:rgb(var(--m-ink)/.68)] mb-3">Set it per channel: let email run by itself while your
                    LinkedIn posts still wait for a yes.</p>
                <p class="text-[color:rgb(var(--m-ink)/.68)] mb-6">The safety checks never switch off. Daily limits
                    and opt-outs apply at every level, and a mailbox with too many bounced emails stops sending.</p>
                <div class="inline-flex flex-wrap items-center gap-2 border border-[color:rgb(var(--m-ink)/.1)] bg-[color:var(--m-panel)] rounded-xl px-4 py-3" aria-hidden="true">
                    <x-marketing.icon name="shield-check" class="w-5 h-5 text-[color:var(--m-success)]" />
                    @foreach ($safetyChecks as $check)
                        <span class="inline-flex items-center gap-[6px] text-[12.5px] text-[color:rgb(var(--m-ink)/.7)] border border-[color:rgb(var(--m-ink)/.1)] rounded-full px-[10px] py-[3px]">
                            <span class="anim-pulse w-[6px] h-[6px] rounded-full bg-[color:var(--m-success)] block" style="animation-delay: {{ $loop->index * .5 }}s"></span>
                            {{ $check }}
                        </span>
                    @endforeach
                </div>
            </div>
            <div class="grid gap-3">
                @foreach ($autonomyLevels as $level)
                    <div @class([
                        'reveal lift rounded-xl px-[22px] py-5 flex items-start gap-4',
                        'border border-[color:rgb(var(--m-accent-rgb)/.4)] bg-[linear-gradient(180deg,rgb(var(--m-accent-rgb)/.09),rgb(var(--m-accent-rgb)/.03))]' => $level['default'],
                        'border border-[color:rgb(var(--m-ink)/.09)] bg-[color:var(--m-panel)]' => ! $level['default'],
                    ]) style="--delay: {{ $loop->index * .1 }}s">
                        <span @class([
                            'w-10 h-10 shrink-0 rounded-lg flex items-center justify-center',
                            'bg-[color:var(--m-accent)] text-[color:var(--m-on-accent)]' => $level['default'],
                            'bg-[color:rgb(var(--m-ink)/.06)] text-[color:rgb(var(--m-ink)/.7)]' => ! $level['default'],
                        ])>
                            <x-marketing.icon :name="$level['icon']" class="w-5 h-5" />
                        </span>
                        <div>
                            <div class="flex items-baseline gap-[10px] mb-[5px]">
                                <span class="font-[Sora,sans-serif] font-semibold text-[19px] tracking-[-.02em]">{{ $level['name'] }}</span>
                                @if ($level['default'])
                                    <span class="font-[Geist_Mono,monospace] text-[10.5px] tracking-[.08em] uppercase text-[color:var(--m-accent)]">default</span>
                                @endif
                            </div>
                            <p class="text-[14px] text-[color:rgb(var(--m-ink)/.68)]">{{ $level['text'] }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Principles --}}
    <section class="border-b border-[color:rgb(var(--m-ink)/.08)] bg-[color:var(--m-band)]">
        <div class="max-w-[1180px] mx-auto px-6 py-16 lg:py-20">
            <div class="reveal font-[Geist_Mono,monospace] text-[11.5px] tracking-[.1em] uppercase text-[color:var(--m-accent)] mb-[14px]">
                Marketing you won't be embarrassed by
            </div>
            <h2 class="reveal font-[Sora,sans-serif] font-semibold text-[28px] sm:text-[34px] lg:text-[40px] leading-[1.12] tracking-[-.03em] mb-8 lg:mb-10 max-w-[26ch]">
                Some things are missing on purpose.</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-[14px]">
                @foreach ($principles as $principle)
                    <div class="reveal border-t border-[color:rgb(var(--m-ink)/.14)] pt-5" style="--delay: {{ $loop->index * .08 }}s">
                        <span class="w-10 h-10 mb-4 rounded-lg border border-[color:rgb(var(--m-danger-rgb)/.25)] bg-[color:rgb(var(--m-danger-rgb)/.06)] text-[color:var(--m-danger)] flex items-center justify-center">
                            <x-marketing.icon :name="$principle['icon']" class="w-5 h-5" />
                        </span>
                        <h3 class="font-[Sora,sans-serif] font-semibold text-[18px] tracking-[-.02em] mb-[6px]">{{ $principle['title'] }}</h3>
                        <p class="text-[14.5px] text-[color:rgb(var(--m-ink)/.68)]">{{ $principle['text'] }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Pricing & editions --}}
    <section id="pricing" class="border-b border-[color:rgb(var(--m-ink)/.08)]">
        <div class="max-w-[1180px] mx-auto px-6 py-16 lg:py-20">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-8 lg:gap-[60px] md:items-end mb-8 lg:mb-11">
                <div class="reveal">
                    <div class="font-[Geist_Mono,monospace] text-[11.5px] tracking-[.1em] uppercase text-[color:var(--m-accent)] mb-[14px]">
                        Pricing
                    </div>
                    <h2 class="font-[Sora,sans-serif] font-semibold text-[28px] sm:text-[34px] lg:text-[40px] leading-[1.12] tracking-[-.03em]">
                        Credits, not subscriptions.</h2>
                </div>
                <div class="reveal max-w-[48ch]" style="--delay: .1s">
                    <p class="text-[color:rgb(var(--m-ink)/.68)]">Top up what you want at one flat rate. Credits
                        never expire, and there are no plans, tiers or per-seat fees.</p>
                    <a href="{{ route('pricing') }}" class="mt-3 inline-flex items-center gap-2 text-[14.5px]">
                        See what every step costs
                        <x-marketing.icon name="arrow-right" class="w-4 h-4" />
                    </a>
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-[14px]">
                @foreach ([['5,000', 'credits free at signup. No card, and no clock running down.'], ['$1', 'buys 1,000 credits. They never expire, and a quiet month costs nothing.'], ['$0', 'for verifying an address and sending the mail. Always.']] as [$figure, $caption])
                    <div class="reveal lift bg-[color:var(--m-panel)] border border-[color:rgb(var(--m-ink)/.09)] rounded-xl px-6 py-7" style="--delay: {{ $loop->index * .08 }}s">
                        <div class="font-[Sora,sans-serif] font-semibold text-[40px] leading-none tracking-[-.03em] mb-3">{{ $figure }}</div>
                        <div class="text-[14px] text-[color:rgb(var(--m-ink)/.68)]">{{ $caption }}</div>
                    </div>
                @endforeach
            </div>

            <div id="editions" class="mt-[14px] grid grid-cols-1 md:grid-cols-2 gap-[14px]">
                <div class="reveal lift border border-[color:rgb(var(--m-accent-rgb)/.35)] bg-[linear-gradient(180deg,rgb(var(--m-accent-rgb)/.07),rgb(var(--m-accent-rgb)/.015))] rounded-xl px-6 py-7 flex flex-col">
                    <div class="flex items-center gap-2 font-[Geist_Mono,monospace] text-[11px] tracking-[.08em] uppercase text-[color:var(--m-accent)] mb-3">
                        <x-marketing.icon name="cloud" class="w-4 h-4" /> Cloud
                    </div>
                    <h3 class="font-[Sora,sans-serif] font-semibold text-[22px] tracking-[-.02em] mb-[10px]">Nothing to run.</h3>
                    <p class="text-[14.5px] text-[color:rgb(var(--m-ink)/.68)] mb-6">Hosted and backed up for you, AI
                        included and metered in credits. Starts with a knowledge base that is already big and keeps
                        growing.</p>
                    <a href="#top" class="cta-btn mt-auto self-start py-[11px] px-[22px] rounded-lg font-[Sora,sans-serif] font-semibold text-[15px]">Start free</a>
                </div>
                <div class="reveal lift bg-[color:var(--m-panel)] border border-[color:rgb(var(--m-ink)/.09)] rounded-xl px-6 py-7 flex flex-col" style="--delay: .1s">
                    <div class="flex items-center gap-2 font-[Geist_Mono,monospace] text-[11px] tracking-[.08em] uppercase text-[color:rgb(var(--m-ink)/.68)] mb-3">
                        <x-marketing.icon name="server" class="w-4 h-4" /> Self-hosted
                    </div>
                    <h3 class="font-[Sora,sans-serif] font-semibold text-[22px] tracking-[-.02em] mb-[10px]">Free forever. AGPL-3.0.</h3>
                    <p class="text-[14.5px] text-[color:rgb(var(--m-ink)/.68)] mb-6">Docker, five minutes, your own AI key.
                        Same code with no feature gate: unlimited mailboxes and seats, and your data never leaves your
                        machine.</p>
                    <a href="https://github.com/Dricle/eveil" class="ghost-btn mt-auto self-start border border-[color:rgb(var(--m-ink)/.18)] py-[11px] px-[22px] rounded-lg font-[Sora,sans-serif] font-semibold text-[15px]">View on GitHub</a>
                </div>
            </div>
        </div>
    </section>

    {{-- FAQ --}}
    <section class="border-b border-[color:rgb(var(--m-ink)/.08)] bg-[color:var(--m-band)]">
        <div class="max-w-[1180px] mx-auto px-6 py-16 lg:py-20 grid grid-cols-1 lg:grid-cols-[.8fr_1.2fr] gap-8 lg:gap-[60px]">
            <div class="reveal">
                <div class="font-[Geist_Mono,monospace] text-[11.5px] tracking-[.1em] uppercase text-[color:var(--m-accent)] mb-[14px]">
                    Questions
                </div>
                <h2 class="font-[Sora,sans-serif] font-semibold text-[28px] sm:text-[34px] lg:text-[40px] leading-[1.12] tracking-[-.03em]">
                    Before you paste a URL.</h2>
            </div>
            <div class="reveal border-t border-[color:rgb(var(--m-ink)/.08)]" style="--delay: .1s">
                @foreach ($faqs as $faq)
                    <details class="group border-b border-[color:rgb(var(--m-ink)/.08)] py-5">
                        <summary class="font-[Sora,sans-serif] font-semibold text-[18px] tracking-[-.02em] flex justify-between gap-4">
                            <span>{{ $faq['q'] }}</span>
                            <x-marketing.icon name="plus" class="w-5 h-5 shrink-0 text-[color:var(--m-accent)] transition-transform duration-300 group-open:rotate-45" />
                        </summary>
                        <p class="mt-3 text-[color:rgb(var(--m-ink)/.68)] max-w-[62ch]">{{ $faq['a'] }}</p>
                    </details>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Final CTA --}}
    <section class="relative overflow-hidden">
        <div class="hero-glow absolute inset-0 pointer-events-none rotate-180" aria-hidden="true"></div>
        <div class="relative max-w-[1180px] mx-auto px-6 py-16 sm:py-20 lg:py-24 text-center">
            <h2 class="reveal font-[Sora,sans-serif] font-semibold text-[34px] sm:text-[42px] lg:text-[52px] leading-[1.06] tracking-[-.035em] mx-auto mb-5 max-w-[20ch]">
                Give it a URL. Get back to building.</h2>
            <p class="reveal mx-auto mb-8 max-w-[50ch] text-[color:rgb(var(--m-ink)/.68)] text-[16px] sm:text-[17px]" style="--delay: .08s">5,000 free
                credits, no card. See what Eveil understood about your product in a few minutes.</p>
            <form action="{{ $signupUrl }}" method="get" style="--delay: .16s"
                  class="reveal flex gap-[9px] justify-center max-w-[520px] mx-auto">
                <input type="text" inputmode="url" autocapitalize="none" autocorrect="off" spellcheck="false" name="url" required aria-label="Your product URL" placeholder="yourproduct.com" class="field flex-1 min-w-0 font-[Geist_Mono,monospace] bg-[color:var(--m-panel)] px-[14px] py-[13px]">
                <button type="submit" class="cta-btn group inline-flex items-center gap-2 border-0 rounded-lg font-[Sora,sans-serif] font-semibold text-[15px] px-6 py-[13px] cursor-pointer">
                    Start free
                    <x-marketing.icon name="arrow-right" class="w-4 h-4 transition-transform group-hover:translate-x-[3px]" />
                </button>
            </form>
        </div>
    </section>
</x-marketing-layout>
