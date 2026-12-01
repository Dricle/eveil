@props(['heading', 'meta', 'notice' => null])
<div style="max-width:1180px;margin:0 auto;padding:64px 24px 88px;display:grid;grid-template-columns:220px 1fr;gap:56px">
    <aside style="position:sticky;top:32px;align-self:start;display:flex;flex-direction:column;gap:11px">
        <div style="font-family:'Geist Mono',monospace;font-size:10.5px;letter-spacing:.09em;text-transform:uppercase;color:rgb(var(--m-ink)/.38);margin-bottom:4px">On this page</div>
        {{ $toc }}
    </aside>

    <main style="max-width:70ch">
        <div style="font-family:'Geist Mono',monospace;font-size:11.5px;letter-spacing:.1em;text-transform:uppercase;color:var(--m-accent);margin-bottom:14px">Legal</div>
        <h1 style="font-family:'Sora',sans-serif;font-weight:600;font-size:44px;line-height:1.1;letter-spacing:-.035em;margin:0 0 16px">{{ $heading }}</h1>
        <p style="margin:0 0 32px;color:rgb(var(--m-ink)/.55);font-size:14px;font-family:'Geist Mono',monospace">{{ $meta }}</p>

        @if($notice)
            <div style="border:1px solid rgb(var(--m-accent-rgb)/.3);background:rgb(var(--m-accent-rgb)/.06);border-radius:12px;padding:18px 20px;margin-bottom:40px">
                <p style="margin:0;font-size:14.5px;color:rgb(var(--m-ink)/.8)">{{ $notice }}</p>
            </div>
        @endif

        {{ $slot }}

        <div style="border-top:1px solid rgb(var(--m-ink)/.08);padding-top:24px;display:flex;gap:20px;flex-wrap:wrap;font-size:14.5px">
            {{ $links }}
        </div>
    </main>
</div>
