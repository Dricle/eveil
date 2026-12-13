{{-- The frame every /compare page shares: short answer, the table, then the
     page's own sections, then the call to action and the sources. A row cell
     cites its source as [n], numbered as the `sources` list is. Prices go
     stale, so `checked` is printed on the page and should move every time
     they are checked again. --}}
@props(['title', 'description', 'heading', 'answer', 'products', 'rows', 'checked', 'sources'])
@php
    $signupUrl = Route::has('register') ? route('register') : route('home');
@endphp
<x-marketing-layout :title="$title" :description="$description" :social-title="$heading">
    <main class="mx-auto max-w-[860px] px-6 pt-[72px] pb-[88px]">
        <div class="mb-[14px] font-[Geist_Mono,monospace] text-[11.5px] tracking-[.1em] text-[color:var(--m-accent)] uppercase">Comparison</div>
        <h1 class="mb-4 font-[Sora,sans-serif] text-[44px] leading-[1.1] font-semibold tracking-[-.035em]">{{ $heading }}</h1>
        <p class="mb-10 max-w-[64ch] text-[17px] text-[color:rgb(var(--m-ink)/.8)]"><strong class="text-[color:var(--m-text)]">Short answer:</strong> {{ $answer }}</p>

        <div class="mb-3 overflow-x-auto rounded-xl border border-[color:rgb(var(--m-ink)/.1)]">
            <table class="w-full min-w-[640px] border-collapse text-left text-[14.5px]">
                <thead>
                    <tr class="bg-[color:rgb(var(--m-ink)/.04)]">
                        <th class="px-4 py-3"><span class="sr-only">Feature</span></th>
                        @foreach ($products as $product)
                            <th class="px-4 py-3 font-[Sora,sans-serif] text-[15px] font-semibold">{{ $product }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as [$label, $first, $second])
                        <tr>
                            <th scope="row" class="w-[26%] border-t border-[color:rgb(var(--m-ink)/.08)] px-4 py-[13px] align-top font-[Geist_Mono,monospace] text-[11px] font-medium tracking-[.06em] text-[color:rgb(var(--m-ink)/.6)] uppercase">{{ $label }}</th>
                            <td class="border-t border-[color:rgb(var(--m-ink)/.08)] px-4 py-[13px] align-top">{{ $first }}</td>
                            <td class="border-t border-[color:rgb(var(--m-ink)/.08)] px-4 py-[13px] align-top">{{ $second }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="mb-12 text-[13px] text-[color:rgb(var(--m-ink)/.55)]">Numbers in brackets point to the <a href="#sources">sources</a> below, each the vendor's own page.</p>

        <article class="prose max-w-none prose-headings:font-[Sora,sans-serif] prose-headings:tracking-[-.02em] prose-a:text-[color:var(--m-accent)]">
            {{ $slot }}
        </article>

        <div class="mt-12 rounded-[14px] border border-[color:rgb(var(--m-ink)/.12)] bg-gradient-to-b from-[rgb(var(--m-ink)/.055)] to-[rgb(var(--m-ink)/.02)] p-7">
            <h2 class="mb-1.5 font-[Sora,sans-serif] text-2xl font-semibold tracking-[-.025em]">Try the third option</h2>
            <p class="mb-5 text-[color:rgb(var(--m-ink)/.66)]">Eveil finds your prospects, writes the emails and sends them from your own mailbox, one at a time, like a person would.</p>
            <div class="flex flex-wrap gap-3">
                <a href="{{ $signupUrl }}" class="cta-btn inline-block rounded-lg px-[22px] py-[11px] font-[Sora,sans-serif] text-[15px] font-semibold">Start free: 5,000 credits, no card</a>
                <a href="https://docs.eveil.cloud/self-hosted/installation" class="ghost-btn inline-block rounded-lg border border-[color:rgb(var(--m-ink)/.18)] px-[22px] py-[11px] font-[Sora,sans-serif] text-[15px] font-semibold">Self-host it (AGPL-3.0)</a>
            </div>
        </div>

        <p class="mt-8 text-[14px] text-[color:rgb(var(--m-ink)/.6)]">Prices checked on {{ \Illuminate\Support\Carbon::parse($checked)->format('j F Y') }}. Spot something out of date? <a href="{{ route('contact') }}">Tell us</a>.</p>

        <h2 id="sources" class="mt-10 mb-3 font-[Sora,sans-serif] text-lg font-semibold tracking-[-.02em]">Sources</h2>
        <ol class="list-decimal space-y-1 pl-5 text-[14px] text-[color:rgb(var(--m-ink)/.66)]">
            @foreach ($sources as [$label, $url])
                <li>{{ $label }}: <a href="{{ $url }}" rel="nofollow noopener">{{ $url }}</a></li>
            @endforeach
        </ol>
    </main>
</x-marketing-layout>
