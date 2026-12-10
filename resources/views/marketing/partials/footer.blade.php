<footer class="border-t border-[color:rgb(var(--m-ink)/.08)] bg-[color:var(--m-band)]">
    <div class="max-w-[1180px] mx-auto px-6 pt-12 sm:pt-[52px] pb-9 grid grid-cols-2 sm:grid-cols-2 lg:grid-cols-[1.5fr_1fr_1fr_1fr] gap-8 sm:gap-10">
        <div class="col-span-2 lg:col-span-1">
            <div class="flex items-center gap-[10px] mb-3">
                <svg viewBox="0 0 64 64" class="w-[22px] h-[22px] block" aria-hidden="true">
                    <rect width="64" height="64" rx="14" style="fill: var(--m-accent)"></rect>
                    <g style="fill: var(--m-on-accent)">
                        <path d="M17.5 42 A14.5 14.5 0 0 1 46.5 42 Z"></path>
                        <rect x="8" y="45" width="48" height="7" rx="3.5"></rect>
                        <rect x="28.75" y="11" width="6.5" height="11.5" rx="3.25"></rect>
                        <rect x="28.75" y="11" width="6.5" height="11.5" rx="3.25" transform="rotate(-47 32 42)"></rect>
                        <rect x="28.75" y="11" width="6.5" height="11.5" rx="3.25" transform="rotate(47 32 42)"></rect>
                    </g>
                </svg>
                <span class="font-[Sora,sans-serif] font-semibold text-[17px]">eveil.cloud</span>
            </div>
            <p class="text-[13.5px] text-[color:rgb(var(--m-ink)/.68)] max-w-[36ch]">Organic, automated AI marketing. Auto cold email, auto LinkedIn content, and Reddit reply drafts today, no purchased lists, no ad spend required to start.</p>
        </div>
        <div class="flex flex-col gap-[10px] text-[14px]">
            <div class="font-[Geist_Mono,monospace] text-[10.5px] tracking-[.08em] uppercase text-[color:rgb(var(--m-ink)/.68)] mb-[2px]">Product</div>
            <a href="{{ route('home') }}#how" class="text-[color:rgb(var(--m-ink)/.7)]">How it works</a>
            <a href="{{ route('home') }}#channels" class="text-[color:rgb(var(--m-ink)/.7)]">Channels</a>
            <a href="{{ route('agents') }}" class="text-[color:rgb(var(--m-ink)/.7)]">Use it from your AI agent</a>
            <a href="{{ route('pricing') }}" class="text-[color:rgb(var(--m-ink)/.7)]">Pricing</a>
            <a href="{{ route('home') }}#editions" class="text-[color:rgb(var(--m-ink)/.7)]">Cloud vs self-hosted</a>
            <a href="{{ route('blog.index') }}" class="text-[color:rgb(var(--m-ink)/.7)]">Blog</a>
            <a href="{{ route('tools.spf-dmarc') }}" class="text-[color:rgb(var(--m-ink)/.7)]">SPF and DMARC checker</a>
            <a href="{{ route('tools.email-checker') }}" class="text-[color:rgb(var(--m-ink)/.7)]">Email address checker</a>
            <a href="{{ route('tools.deliverability') }}" class="text-[color:rgb(var(--m-ink)/.7)]">Deliverability tester</a>
        </div>
        <div class="flex flex-col gap-[10px] text-[14px]">
            <div class="font-[Geist_Mono,monospace] text-[10.5px] tracking-[.08em] uppercase text-[color:rgb(var(--m-ink)/.68)] mb-[2px]">Open source</div>
            <a href="https://github.com/Dricle/eveil" class="text-[color:rgb(var(--m-ink)/.7)]">GitHub</a>
            <a href="https://docs.eveil.cloud/" class="text-[color:rgb(var(--m-ink)/.7)]">Docs</a>
            <a href="https://docs.eveil.cloud/self-hosted/installation" class="text-[color:rgb(var(--m-ink)/.7)]">Self-host guide</a>
            <a href="https://github.com/Dricle/eveil/blob/main/LICENSE" class="text-[color:rgb(var(--m-ink)/.7)]">AGPL-3.0 licence</a>
        </div>
        <div class="flex flex-col gap-[10px] text-[14px]">
            <div class="font-[Geist_Mono,monospace] text-[10.5px] tracking-[.08em] uppercase text-[color:rgb(var(--m-ink)/.68)] mb-[2px]">Legal</div>
            <a href="{{ route('privacy') }}" class="text-[color:rgb(var(--m-ink)/.7)]">Privacy</a>
            <a href="{{ route('terms') }}" class="text-[color:rgb(var(--m-ink)/.7)]">Terms</a>
            <a href="{{ route('data-retention') }}" class="text-[color:rgb(var(--m-ink)/.7)]">Data retention</a>
            <a href="{{ route('contact') }}" class="text-[color:rgb(var(--m-ink)/.7)]">Contact</a>
        </div>
    </div>
    <div class="max-w-[1180px] mx-auto px-6 pt-[18px] pb-10 flex flex-col sm:flex-row sm:justify-between gap-[10px] sm:gap-5 text-[12.5px] text-[color:rgb(var(--m-ink)/.68)] border-t border-[color:rgb(var(--m-ink)/.07)]">
        <span>© {{ now()->year }} Eveil. Self-hostable under AGPL-3.0.</span>
        <span>No tracking pixels. No purchased lists. No unsubscribe footer.</span>
    </div>
</footer>
