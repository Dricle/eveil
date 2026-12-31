@php
    use Illuminate\Support\Facades\Route;

    $figures = [
        ['figure' => '5,000', 'caption' => 'credits free at signup. No card, and no clock running down.'],
        ['figure' => '$1', 'caption' => 'buys 1,000 credits. One flat rate, whatever amount you top up.'],
        ['figure' => '$0', 'caption' => 'to verify an address or send a mail. Always, on both editions.'],
    ];

    $free = [
        [
            'icon' => 'shield-check',
            'title' => 'Verifying an address',
            'text' => 'Syntax, disposable domains, MX records, catch-all detection and an SMTP probe that sends nothing. Built in, not resold, so there is no per-address fee and no verification plan to buy.',
        ],
        [
            'icon' => 'send',
            'title' => 'Sending',
            'text' => 'Through your own mailbox, over plain SMTP. No relay, no shared sending domain, no warm-up network to rent. Connect as many mailboxes as you like: we do not count them and we do not charge for them.',
        ],
        [
            'icon' => 'reply',
            'title' => 'Receiving',
            'text' => 'Replies land in the mailbox you already read. Nothing is charged for a reply arriving; only the agent that reads it and decides what happens next costs a credit, and it is one.',
        ],
        [
            'icon' => 'check',
            'title' => 'Seats',
            'text' => 'Invite your whole team. Nobody is counted, and there is no plan that unlocks them.',
        ],
    ];

    $usual = [
        'Four products: a contact database, an enrichment tool, a verification service and a sending platform.',
        'Most of them bill per seat, so the price goes up when a colleague wants to look.',
        'All of them bill every month, whether you ran a campaign or not.',
        'The credits they include reset at the end of the month, so a quiet month is money you simply lose.',
        'Mailboxes are charged one by one, and your prospect data lives on their servers.',
    ];

    $instead = [
        'One product, one balance, one rate.',
        'No seats counted, on either edition.',
        'A month where you run nothing costs nothing.',
        'Credits never reset and never expire. What you bought stays bought.',
        'As many mailboxes as you want, sending from your own SMTP.',
    ];

    $faqs = [
        ['q' => 'Do credits expire?', 'a' => 'No. They sit on your balance until you spend them. There is no monthly reset and no use-it-or-lose-it.'],
        ['q' => 'What happens when I run out?', 'a' => 'The agents stop and tell you. Nothing is deleted, nothing is cancelled, and no card is charged that you did not ask us to charge. Auto top-up is off until you turn it on, and then it only fires at the threshold and the amount you set, under a monthly ceiling you choose.'],
        ['q' => 'Is there a free trial?', 'a' => '5,000 credits at signup, no card. A trial runs one project and stops at 500 leads found. Both limits lift the first time you top up.'],
        ['q' => 'Do you charge per seat or per mailbox?', 'a' => 'Neither. Invite the whole team and connect every mailbox you have; nothing about that changes what you pay.'],
        ['q' => 'Am I going to get a surprise bill?', 'a' => 'There is no bill. There is a balance you topped up on purpose.'],
        ['q' => 'What is the catch with self-hosting?', 'a' => 'There is not one. Same repository, same code, AGPL-3.0, no feature gate. You bring your own AI provider key and pay that provider directly.'],
        ['q' => 'Can I start on cloud and move to my own server later?', 'a' => 'Yes. It is the same codebase: Docker, five minutes, your own key. Nothing is missing.'],
    ];

    $signupUrl = Route::has('register') ? route('register') : route('home');
@endphp
<x-marketing-layout
    :title="config('app.name') . ' - Pricing'"
    description="Eveil runs on prepaid credits that never expire. No seats, no plans, no monthly subscription. Verifying an address and sending a mail cost nothing. Self-hosting is free forever under AGPL-3.0."
>
    <div class="border-b border-[color:rgb(var(--m-ink)/.08)] px-4 py-2.5 flex flex-wrap justify-center items-center gap-3 text-[13px] text-[color:rgb(var(--m-ink)/.72)] text-center">
        <span class="font-[Geist_Mono,monospace] text-[11px] tracking-[.08em] uppercase text-[color:var(--m-accent)] border border-[color:rgb(var(--m-accent-rgb)/.35)] rounded-full px-[9px] py-[2px]">Free trial</span>
        <span>5,000 credits at signup. No card.</span>
    </div>

    {{-- Hero --}}
    <section id="top" class="relative overflow-hidden border-b border-[color:rgb(var(--m-ink)/.08)]">
        <div class="hero-glow absolute inset-0 pointer-events-none" aria-hidden="true"></div>

        <div class="relative max-w-[1180px] mx-auto px-6 pt-16 pb-12 sm:pt-20 sm:pb-16 lg:pt-24 lg:pb-20">
            <div class="reveal font-[Geist_Mono,monospace] text-[11.5px] tracking-[.1em] uppercase text-[color:var(--m-accent)] mb-[14px]">
                Pricing
            </div>
            <h1 class="reveal font-[Sora,sans-serif] font-semibold text-[38px] sm:text-[50px] lg:text-[60px] leading-[1.06] tracking-[-.035em] mb-[22px] max-w-[18ch] [text-wrap:balance]" style="--delay: .08s">
                No seats. No plans. No subscription.</h1>
            <p class="reveal text-[17px] sm:text-[19px] leading-[1.6] max-w-[60ch] mb-10 text-[color:rgb(var(--m-ink)/.66)] [text-wrap:pretty]" style="--delay: .16s">
                You buy credits once, at one flat rate, and they never expire. Every AI step
                is charged only when it actually runs. Everything that is not AI, verifying an address and sending the
                mail included, costs nothing on every edition, forever.</p>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-[14px]">
                @foreach ($figures as $figure)
                    <div class="reveal lift bg-[color:var(--m-panel)] border border-[color:rgb(var(--m-ink)/.09)] rounded-xl px-6 py-7" style="--delay: {{ .24 + $loop->index * .08 }}s">
                        <div class="font-[Sora,sans-serif] font-semibold text-[40px] leading-none tracking-[-.03em] mb-3">{{ $figure['figure'] }}</div>
                        <div class="text-[14px] text-[color:rgb(var(--m-ink)/.68)]">{{ $figure['caption'] }}</div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- What costs nothing --}}
    <section class="border-b border-[color:rgb(var(--m-ink)/.08)]">
        <div class="max-w-[1180px] mx-auto px-6 py-16 lg:py-20">
            <div class="reveal font-[Geist_Mono,monospace] text-[11.5px] tracking-[.1em] uppercase text-[color:var(--m-accent)] mb-[14px]">
                Zero credits
            </div>
            <h2 class="reveal font-[Sora,sans-serif] font-semibold text-[28px] sm:text-[34px] lg:text-[40px] leading-[1.12] tracking-[-.03em] mb-8 lg:mb-10 max-w-[26ch]">
                The parts other tools meter.</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-[14px]">
                @foreach ($free as $item)
                    <div class="reveal lift bg-[color:var(--m-panel)] border border-[color:rgb(var(--m-ink)/.09)] rounded-xl px-6 py-7" style="--delay: {{ $loop->index * .08 }}s">
                        <span class="w-10 h-10 mb-4 rounded-lg border border-[color:rgb(var(--m-accent-rgb)/.25)] bg-[color:rgb(var(--m-accent-rgb)/.06)] text-[color:var(--m-accent)] flex items-center justify-center">
                            <x-marketing.icon :name="$item['icon']" class="w-5 h-5" />
                        </span>
                        <h3 class="font-[Sora,sans-serif] font-semibold text-[19px] tracking-[-.02em] mb-[6px]">{{ $item['title'] }}</h3>
                        <p class="text-[14.5px] text-[color:rgb(var(--m-ink)/.68)]">{{ $item['text'] }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Editions --}}
    <section id="editions" class="border-b border-[color:rgb(var(--m-ink)/.08)] bg-[color:var(--m-band)]">
        <div class="max-w-[1180px] mx-auto px-6 py-16 lg:py-20">
            <div class="reveal font-[Geist_Mono,monospace] text-[11.5px] tracking-[.1em] uppercase text-[color:var(--m-accent)] mb-[14px]">
                Two editions
            </div>
            <h2 class="reveal font-[Sora,sans-serif] font-semibold text-[28px] sm:text-[34px] lg:text-[40px] leading-[1.12] tracking-[-.03em] mb-8 lg:mb-10 max-w-[26ch]">
                Pay us for the hosting, or run it yourself.</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-[14px]">
                <div class="reveal lift border border-[color:rgb(var(--m-accent-rgb)/.35)] bg-[linear-gradient(180deg,rgb(var(--m-accent-rgb)/.07),rgb(var(--m-accent-rgb)/.015))] rounded-xl px-6 py-7 flex flex-col">
                    <div class="flex items-center gap-2 font-[Geist_Mono,monospace] text-[11px] tracking-[.08em] uppercase text-[color:var(--m-accent)] mb-3">
                        <x-marketing.icon name="cloud" class="w-4 h-4" /> Cloud
                    </div>
                    <h3 class="font-[Sora,sans-serif] font-semibold text-[22px] tracking-[-.02em] mb-[10px]">Nothing to run.</h3>
                    <p class="text-[14.5px] text-[color:rgb(var(--m-ink)/.68)] mb-6">Hosted and backed up for you, AI included
                        and metered in credits at the rate above. Starts with a knowledge base that is already big and
                        keeps growing.</p>
                    <a href="{{ $signupUrl }}" class="cta-btn mt-auto self-start py-[11px] px-[22px] rounded-lg font-[Sora,sans-serif] font-semibold text-[15px]">Start free</a>
                </div>
                <div class="reveal lift bg-[color:var(--m-panel)] border border-[color:rgb(var(--m-ink)/.09)] rounded-xl px-6 py-7 flex flex-col" style="--delay: .1s">
                    <div class="flex items-center gap-2 font-[Geist_Mono,monospace] text-[11px] tracking-[.08em] uppercase text-[color:rgb(var(--m-ink)/.68)] mb-3">
                        <x-marketing.icon name="server" class="w-4 h-4" /> Self-hosted
                    </div>
                    <h3 class="font-[Sora,sans-serif] font-semibold text-[22px] tracking-[-.02em] mb-[10px]">Free forever. AGPL-3.0.</h3>
                    <p class="text-[14.5px] text-[color:rgb(var(--m-ink)/.68)] mb-6">Docker, five minutes, your own AI provider
                        key, which you pay that provider directly and nothing to us. The same code with no feature gate:
                        nothing removed, nothing metered, unlimited mailboxes and seats, and your data never leaves your
                        machine.</p>
                    <a href="https://docs.eveil.cloud/self-hosted/installation" class="ghost-btn mt-auto self-start border border-[color:rgb(var(--m-ink)/.18)] py-[11px] px-[22px] rounded-lg font-[Sora,sans-serif] font-semibold text-[15px]">Read the install guide</a>
                </div>
            </div>
        </div>
    </section>

    {{-- One balance vs four subscriptions --}}
    <section class="border-b border-[color:rgb(var(--m-ink)/.08)]">
        <div class="max-w-[1180px] mx-auto px-6 py-16 lg:py-20">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-8 lg:gap-[60px] md:items-end mb-8 lg:mb-11">
                <div class="reveal">
                    <div class="font-[Geist_Mono,monospace] text-[11.5px] tracking-[.1em] uppercase text-[color:var(--m-accent)] mb-[14px]">
                        One balance
                    </div>
                    <h2 class="font-[Sora,sans-serif] font-semibold text-[28px] sm:text-[34px] lg:text-[40px] leading-[1.12] tracking-[-.03em]">
                        The usual way to do outbound is four invoices.</h2>
                </div>
                <p class="reveal text-[color:rgb(var(--m-ink)/.68)] max-w-[48ch]" style="--delay: .1s">We are comparing
                    pricing models here, not naming anyone: their prices change every quarter, and the shape of the
                    deal is what actually costs you money.</p>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-[14px]">
                <div class="reveal bg-[color:var(--m-panel)] border border-[color:rgb(var(--m-ink)/.09)] rounded-xl px-6 py-7">
                    <h3 class="font-[Sora,sans-serif] font-semibold text-[19px] tracking-[-.02em] mb-5">The usual stack</h3>
                    <ul class="flex flex-col gap-[14px]">
                        @foreach ($usual as $line)
                            <li class="flex gap-3 text-[14.5px] text-[color:rgb(var(--m-ink)/.68)]">
                                <x-marketing.icon name="ban" class="w-[18px] h-[18px] shrink-0 mt-[3px] text-[color:var(--m-danger)]" />
                                <span>{{ $line }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
                <div class="reveal lift border border-[color:rgb(var(--m-accent-rgb)/.35)] bg-[linear-gradient(180deg,rgb(var(--m-accent-rgb)/.07),rgb(var(--m-accent-rgb)/.015))] rounded-xl px-6 py-7" style="--delay: .1s">
                    <h3 class="font-[Sora,sans-serif] font-semibold text-[19px] tracking-[-.02em] mb-5">Eveil</h3>
                    <ul class="flex flex-col gap-[14px]">
                        @foreach ($instead as $line)
                            <li class="flex gap-3 text-[14.5px] text-[color:rgb(var(--m-ink)/.72)]">
                                <x-marketing.icon name="check" class="w-[18px] h-[18px] shrink-0 mt-[3px] text-[color:var(--m-accent)]" />
                                <span>{{ $line }}</span>
                            </li>
                        @endforeach
                    </ul>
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
                    Before you top up.</h2>
                <p class="mt-4 text-[color:rgb(var(--m-ink)/.68)] max-w-[36ch]">Not answered here?
                    <a href="{{ route('contact') }}" class="text-[color:var(--m-accent)]">Ask a person</a> on the team.</p>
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
                credits, no card. Spend nothing more until you decide to.</p>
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
