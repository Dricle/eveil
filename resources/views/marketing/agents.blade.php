@php
    use Illuminate\Support\Facades\Route;

    $signupUrl = Route::has('register') ? route('register') : route('home');
    $mcpUrl = url('/mcp');

    $starterPrompt = "Connect to Eveil, my AI marketing team, through its MCP server at {$mcpUrl} and sign me in when it asks. Then call list-projects. If I have no project yet, ask me for my product's website and create one with create-project, then wait for Eveil to finish reading it. For my project, tell me who we target, the best companies found so far, how my campaigns are doing and what is waiting for my approval. End with the three things you would do next, and ask me before starting a discovery run or deleting anything.";

    $clients = [
        [
            'name' => 'Claude or ChatGPT',
            'text' => 'Settings, Connectors, add a custom connector with this URL. You sign in to Eveil and click Connect.',
            'code' => $mcpUrl,
        ],
        [
            'name' => 'Claude Code',
            'text' => 'Run this, then type /mcp in Claude Code to sign in.',
            'code' => "claude mcp add --transport http eveil {$mcpUrl}",
        ],
        [
            'name' => 'Cursor and others',
            'text' => 'Any client that reads an .mcp.json. It opens Eveil to sign you in on first use.',
            'code' => json_encode(['mcpServers' => ['eveil' => ['type' => 'http', 'url' => $mcpUrl]]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
        ],
    ];

    $asks = [
        ['icon' => 'scan-search', 'text' => 'Find 50 dental clinics in Lyon that fit my product.'],
        ['icon' => 'target', 'text' => 'Which companies scored above 80 this week? Enrol the best ones in my running campaign.'],
        ['icon' => 'mail', 'text' => 'Why is my campaign not sending?'],
        ['icon' => 'linkedin', 'text' => 'Draft a LinkedIn post about the client we just won.'],
        ['icon' => 'file-text', 'text' => 'What should my next SEO article be about? Draft it.'],
        ['icon' => 'trending-up', 'text' => 'How are my ads doing this month, and what would you cut?'],
    ];

    $safeguards = [
        ['icon' => 'hand', 'title' => 'It asks first', 'text' => 'Anything that spends credits or deletes data waits for your yes, in your agent\'s own chat.'],
        ['icon' => 'shield-check', 'title' => 'It acts as you', 'text' => 'It reaches the projects you can open, no more. Leave a team and it loses access on the spot.'],
        ['icon' => 'eye', 'title' => 'Publishing stays with you', 'text' => 'Approving, sending and posting happen in Eveil, where you see exactly what goes out.'],
        ['icon' => 'ban', 'title' => 'Cut it off anytime', 'text' => 'Every connected assistant is listed in your account. Disconnect ends its access immediately.'],
    ];
@endphp
<x-marketing-layout
    :title="'Eveil MCP server: AI marketing for Claude, ChatGPT and Cursor - ' . config('app.name')"
    description="Connect Claude, ChatGPT, Claude Code or Cursor to Eveil's MCP server and let your own agent find clients, run cold email, draft posts and articles, and report on your ads. Copy one prompt to start."
    :canonical="route('agents')"
    social-title="Give your AI agent a marketing team"
>
    {{-- Hero --}}
    <section class="relative overflow-hidden border-b border-[color:rgb(var(--m-ink)/.08)]">
        <div class="hero-glow absolute inset-0 pointer-events-none" aria-hidden="true"></div>
        <div class="hero-grid absolute inset-0 pointer-events-none" aria-hidden="true"></div>

        <div class="relative max-w-[1180px] mx-auto px-6 pt-16 pb-14 sm:pt-20 lg:pt-24 lg:pb-20 text-center">
            <div class="reveal inline-flex items-center gap-[9px] border border-[color:rgb(var(--m-ink)/.14)] bg-[color:rgb(var(--m-ink)/.03)] rounded-full px-[14px] py-[6px] font-[Geist_Mono,monospace] text-[11.5px] tracking-[.06em] uppercase text-[color:rgb(var(--m-ink)/.7)] mb-6">
                <span class="anim-pulse w-[6px] h-[6px] rounded-full bg-[color:var(--m-accent)] block"></span>
                <span>MCP server</span>
            </div>
            <h1 class="reveal font-[Sora,sans-serif] font-semibold text-[38px] sm:text-[50px] lg:text-[64px] leading-[1.04] tracking-[-.035em] mx-auto mb-[22px] max-w-[20ch] [text-wrap:balance]" style="--delay: .08s">
                Already have an AI agent? <span class="bg-[linear-gradient(90deg,var(--m-accent),var(--m-violet))] bg-clip-text text-transparent">Give it a marketing team.</span></h1>
            <p class="reveal text-[17px] sm:text-[19px] leading-[1.6] max-w-[58ch] mx-auto mb-10 text-[color:rgb(var(--m-ink)/.66)] [text-wrap:pretty]" style="--delay: .16s">
                Claude, ChatGPT, Claude Code or Cursor, connected to Eveil in one step. Your agent finds the companies that fit,
                fills your campaigns, drafts your posts and articles and reads your numbers, from the chat you already use.</p>

            {{-- The prompt --}}
            <div class="reveal max-w-[760px] mx-auto text-left rounded-2xl border border-[color:rgb(var(--m-ink)/.12)] bg-[linear-gradient(180deg,rgb(var(--m-ink)/.055),rgb(var(--m-ink)/.02))] shadow-[0_20px_60px_-20px_rgb(var(--m-accent-rgb)/.25)]" style="--delay: .24s">
                <div class="flex items-center justify-between gap-4 border-b border-[color:rgb(var(--m-ink)/.09)] px-5 py-3">
                    <span class="font-[Geist_Mono,monospace] text-[11px] tracking-[.08em] uppercase text-[color:rgb(var(--m-ink)/.68)]">Paste this into your agent</span>
                    <button type="button" data-copy="starter-prompt" class="cta-btn inline-flex items-center gap-2 border-0 rounded-lg font-[Sora,sans-serif] font-semibold text-[13.5px] px-4 py-2 cursor-pointer">
                        <x-marketing.icon name="check" class="w-4 h-4" />
                        <span data-copy-label>Copy prompt</span>
                    </button>
                </div>
                <p id="starter-prompt" class="m-0 px-5 py-5 font-[Geist_Mono,monospace] text-[13.5px] leading-[1.75] text-[color:rgb(var(--m-ink)/.86)]">{{ $starterPrompt }}</p>
            </div>
            <p class="reveal mt-5 text-[13.5px] text-[color:rgb(var(--m-ink)/.6)]" style="--delay: .3s">
                No Eveil account yet? <a href="{{ $signupUrl }}">Create one free</a>, then paste the prompt: your agent sets up your project from your website.</p>
        </div>
    </section>

    {{-- Connect --}}
    <section class="border-b border-[color:rgb(var(--m-ink)/.08)]">
        <div class="max-w-[1180px] mx-auto px-6 py-16 lg:py-20">
            <div class="mb-[14px] font-[Geist_Mono,monospace] text-[11.5px] tracking-[.1em] text-[color:var(--m-accent)] uppercase">Connect</div>
            <h2 class="mb-3 font-[Sora,sans-serif] text-[30px] sm:text-[36px] leading-[1.15] font-semibold tracking-[-.03em]">One URL, every client</h2>
            <p class="mb-10 max-w-[62ch] text-[color:rgb(var(--m-ink)/.66)]">Agents that can add a server themselves, like Claude Code, do it from the prompt above. Everywhere else, connect once by hand. You sign in to Eveil, no key to copy.</p>

            <div class="grid gap-5 lg:grid-cols-3">
                @foreach ($clients as $client)
                    <div class="reveal lift flex flex-col rounded-[14px] border border-[color:rgb(var(--m-ink)/.1)] bg-[color:var(--m-panel)] p-6" style="--delay: {{ $loop->index * .08 }}s">
                        <h3 class="mb-2 font-[Sora,sans-serif] text-[19px] font-semibold tracking-[-.02em]">{{ $client['name'] }}</h3>
                        <p class="mb-4 text-[14.5px] text-[color:rgb(var(--m-ink)/.66)]">{{ $client['text'] }}</p>
                        <div class="relative mt-auto">
                            <pre id="client-{{ $loop->index }}" class="m-0 overflow-x-auto rounded-[9px] border border-[color:rgb(var(--m-ink)/.1)] bg-[color:var(--m-ground)] px-4 py-3 pr-16 font-[Geist_Mono,monospace] text-[12.5px] leading-[1.6] text-[color:var(--m-accent-hover)]">{{ $client['code'] }}</pre>
                            <button type="button" data-copy="client-{{ $loop->index }}" class="ghost-btn absolute top-2 right-2 rounded-md border border-[color:rgb(var(--m-ink)/.14)] bg-[color:var(--m-panel)] px-2 py-1 font-[Geist_Mono,monospace] text-[11px] cursor-pointer"><span data-copy-label>Copy</span></button>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- What to ask --}}
    <section class="border-b border-[color:rgb(var(--m-ink)/.08)] bg-[color:var(--m-band)]">
        <div class="max-w-[1180px] mx-auto px-6 py-16 lg:py-20">
            <div class="mb-[14px] font-[Geist_Mono,monospace] text-[11.5px] tracking-[.1em] text-[color:var(--m-accent)] uppercase">Then just ask</div>
            <h2 class="mb-3 font-[Sora,sans-serif] text-[30px] sm:text-[36px] leading-[1.15] font-semibold tracking-[-.03em]">Every tool Evie has, in your agent</h2>
            <p class="mb-10 max-w-[62ch] text-[color:rgb(var(--m-ink)/.66)]">Discovery, contacts, campaigns, social posts, SEO articles, Reddit replies, launch venues and ads. Your agent moves between your projects on its own, in the same conversation.</p>

            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($asks as $ask)
                    <div class="reveal flex items-start gap-3 rounded-xl border border-[color:rgb(var(--m-ink)/.09)] bg-[color:var(--m-ground)] px-5 py-4" style="--delay: {{ $loop->index * .05 }}s">
                        <x-marketing.icon :name="$ask['icon']" class="mt-1 w-4 h-4 shrink-0 text-[color:var(--m-accent)]" />
                        <span class="text-[15px] text-[color:rgb(var(--m-ink)/.82)]">"{{ $ask['text'] }}"</span>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Safeguards --}}
    <section class="border-b border-[color:rgb(var(--m-ink)/.08)]">
        <div class="max-w-[1180px] mx-auto px-6 py-16 lg:py-20">
            <div class="mb-[14px] font-[Geist_Mono,monospace] text-[11.5px] tracking-[.1em] text-[color:var(--m-accent)] uppercase">Safe by default</div>
            <h2 class="mb-10 font-[Sora,sans-serif] text-[30px] sm:text-[36px] leading-[1.15] font-semibold tracking-[-.03em]">Your agent drives. You keep the keys.</h2>

            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($safeguards as $safeguard)
                    <div class="reveal" style="--delay: {{ $loop->index * .06 }}s">
                        <div class="mb-3 grid size-10 place-items-center rounded-lg border border-[color:rgb(var(--m-accent-rgb)/.3)] bg-[color:rgb(var(--m-accent-rgb)/.08)]">
                            <x-marketing.icon :name="$safeguard['icon']" class="w-[18px] h-[18px] text-[color:var(--m-accent)]" />
                        </div>
                        <h3 class="mb-1.5 font-[Sora,sans-serif] text-[17px] font-semibold tracking-[-.015em]">{{ $safeguard['title'] }}</h3>
                        <p class="text-[14.5px] text-[color:rgb(var(--m-ink)/.66)]">{{ $safeguard['text'] }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- CTA --}}
    <section>
        <div class="max-w-[1180px] mx-auto px-6 py-16 lg:py-20">
            <div class="rounded-[14px] border border-[color:rgb(var(--m-ink)/.12)] bg-gradient-to-b from-[rgb(var(--m-ink)/.055)] to-[rgb(var(--m-ink)/.02)] p-8 sm:p-10">
                <h2 class="mb-2 font-[Sora,sans-serif] text-[26px] font-semibold tracking-[-.025em]">One account, then your agent does the rest</h2>
                <p class="mb-6 max-w-[62ch] text-[color:rgb(var(--m-ink)/.66)]">Give your agent your website: Eveil reads it and works out who buys from you, then your agent takes it from there. Self-hosting? The same server answers at <span class="font-[Geist_Mono,monospace] text-[14px]">/mcp</span> on your own instance.</p>
                <div class="flex flex-wrap gap-3">
                    <a href="{{ $signupUrl }}" class="cta-btn inline-block rounded-lg px-[22px] py-[11px] font-[Sora,sans-serif] text-[15px] font-semibold">Start free</a>
                    <a href="https://docs.eveil.cloud/product/api#mcp" class="ghost-btn inline-block rounded-lg border border-[color:rgb(var(--m-ink)/.18)] px-[22px] py-[11px] font-[Sora,sans-serif] text-[15px] font-semibold">Read the MCP docs</a>
                </div>
            </div>
        </div>
    </section>

    <script>
        document.querySelectorAll('[data-copy]').forEach(button => button.addEventListener('click', async () => {
            const label = button.querySelector('[data-copy-label]');
            const original = label.textContent;
            try {
                await navigator.clipboard.writeText(document.getElementById(button.dataset.copy).textContent.trim());
                label.textContent = 'Copied';
            } catch {
                label.textContent = 'Select and copy';
            }
            setTimeout(() => label.textContent = original, 1800);
        }));
    </script>
</x-marketing-layout>
