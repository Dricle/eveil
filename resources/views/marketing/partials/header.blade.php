<header class="sticky top-0 z-20 bg-[color:rgb(var(--m-ground-rgb)/.82)] backdrop-blur-[10px] border-b border-[color:rgb(var(--m-ink)/.08)]">
    <div class="max-w-[1180px] mx-auto px-4 sm:px-6 py-4 flex items-center gap-6 lg:gap-[34px]">
        <a href="{{ route('home') }}" class="flex items-center gap-[10px] text-[color:var(--m-text)]">
            <svg viewBox="0 0 64 64" class="w-[26px] h-[26px] block" aria-hidden="true">
                <rect width="64" height="64" rx="14" style="fill: var(--m-accent)"></rect>
                <g style="fill: var(--m-on-accent)">
                    <path d="M17.5 42 A14.5 14.5 0 0 1 46.5 42 Z"></path>
                    <rect x="8" y="45" width="48" height="7" rx="3.5"></rect>
                    <rect x="28.75" y="11" width="6.5" height="11.5" rx="3.25"></rect>
                    <rect x="28.75" y="11" width="6.5" height="11.5" rx="3.25" transform="rotate(-47 32 42)"></rect>
                    <rect x="28.75" y="11" width="6.5" height="11.5" rx="3.25" transform="rotate(47 32 42)"></rect>
                </g>
            </svg>
            <span class="font-[Sora,sans-serif] font-semibold text-[18px] tracking-[-.01em]">eveil<span class="text-[color:rgb(var(--m-ink)/.68)]">.cloud</span></span>
        </a>
        <nav class="hidden lg:flex gap-6 text-[14.5px] ml-auto">
            <a href="{{ route('home') }}#how" class="text-[color:rgb(var(--m-ink)/.72)]">How it works</a>
            <a href="{{ route('home') }}#channels" class="text-[color:rgb(var(--m-ink)/.72)]">Channels</a>
            <a href="{{ route('home') }}#editions" class="text-[color:rgb(var(--m-ink)/.72)]">Self-hosted</a>
            <a href="{{ route('agents') }}" class="text-[color:rgb(var(--m-ink)/.72)]">For AI agents</a>
            <a href="{{ route('pricing') }}" class="text-[color:rgb(var(--m-ink)/.72)]">Pricing</a>
            <a href="{{ route('blog.index') }}" class="text-[color:rgb(var(--m-ink)/.72)]">Blog</a>
            <a href="https://github.com/Dricle/eveil" class="text-[color:rgb(var(--m-ink)/.72)]">GitHub</a>
            <a href="{{ route('contact') }}" class="text-[color:rgb(var(--m-ink)/.72)]">Contact</a>
        </nav>
        <button type="button" data-theme-toggle aria-label="Switch between light and dark" class="ghost-btn ml-auto lg:ml-0 grid size-10 place-items-center rounded-lg border-0 bg-transparent cursor-pointer">
            <svg viewBox="0 0 24 24" class="w-[18px] h-[18px]" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                <circle cx="12" cy="12" r="9"></circle>
                <path d="M12 3v18a9 9 0 0 0 0-18Z" fill="currentColor"></path>
            </svg>
        </button>
        <a href="{{ route('login') }}" class="ghost-btn border border-[color:rgb(var(--m-ink)/.18)] px-[14px] sm:px-[18px] py-[9px] rounded-lg font-[Sora,sans-serif] font-semibold text-[14px]">Log in</a>
    </div>
</header>
