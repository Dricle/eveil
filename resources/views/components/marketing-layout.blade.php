@props(['title', 'description', 'canonical' => null, 'socialTitle' => null, 'type' => 'website', 'noindex' => false])
@php($url = $canonical ?? url()->current())
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ $title }}</title>
        <meta name="description" content="{{ $description }}">
        <link rel="canonical" href="{{ $url }}">
        @if ($noindex)
            <meta name="robots" content="noindex">
        @endif

        {{-- `socialTitle` because a share card has no room for the " - Eveil"
             the <title> needs, and `canonical` because the blog answers the
             same article at every slug while only one should be indexed. --}}
        <meta property="og:type" content="{{ $type }}">
        <meta property="og:site_name" content="{{ config('app.name') }}">
        <meta property="og:title" content="{{ $socialTitle ?? $title }}">
        <meta property="og:description" content="{{ $description }}">
        <meta property="og:url" content="{{ $url }}">
        <meta property="og:image" content="{{ asset('og.png') }}">

        <meta name="twitter:card" content="summary_large_image">
        <meta name="twitter:title" content="{{ $socialTitle ?? $title }}">
        <meta name="twitter:description" content="{{ $description }}">
        <meta name="twitter:image" content="{{ asset('og.png') }}">

        <link rel="icon" href="/favicon.ico" sizes="96x96">
        <link rel="icon" href="/icon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        @fonts
        @vite('resources/css/app.css')

        <style>
            /* Dark is the base. The light set applies when the system asks for
               it, or when somebody picked it; a picked theme beats the system. */
            :root { color-scheme: dark; --m-ground: #0b0e14; --m-ground-rgb: 11 14 20; --m-band: #0d1119; --m-panel: #101520; --m-ink: 232 236 242; --m-text: #e8ecf2; --m-accent: #6fd3ec; --m-accent-rgb: 111 211 236; --m-accent-hover: #a8e6f6; --m-on-accent: #06222c; --m-danger: #f0a0a0; --m-danger-rgb: 240 160 160; --m-success: #5ee0a0; --m-violet: #a8b8ff; --m-orange: #ff7a45; --m-amber: #f0d48a; --m-blue: #a8c4ff; }
            :root.light { color-scheme: light; --m-ground: #ffffff; --m-ground-rgb: 255 255 255; --m-band: #f4f7f8; --m-panel: #f7fafb; --m-ink: 23 38 43; --m-text: #17262b; --m-accent: #0e6f87; --m-accent-rgb: 14 111 135; --m-accent-hover: #0a5266; --m-on-accent: #ffffff; --m-danger: #a82a2a; --m-danger-rgb: 168 42 42; --m-success: #1d6b3f; --m-violet: #4a55b8; --m-orange: #b8480f; --m-amber: #8a5200; --m-blue: #2f56b0; }
            @media (prefers-color-scheme: light) {
                :root:not(.dark) { color-scheme: light; --m-ground: #ffffff; --m-ground-rgb: 255 255 255; --m-band: #f4f7f8; --m-panel: #f7fafb; --m-ink: 23 38 43; --m-text: #17262b; --m-accent: #0e6f87; --m-accent-rgb: 14 111 135; --m-accent-hover: #0a5266; --m-on-accent: #ffffff; --m-danger: #a82a2a; --m-danger-rgb: 168 42 42; --m-success: #1d6b3f; --m-violet: #4a55b8; --m-orange: #b8480f; --m-amber: #8a5200; --m-blue: #2f56b0; }
            }

            .marketing .prose { --tw-prose-body: rgb(var(--m-ink)/.82); --tw-prose-headings: var(--m-text); --tw-prose-bold: var(--m-text); --tw-prose-lead: rgb(var(--m-ink)/.82); --tw-prose-links: var(--m-accent); --tw-prose-counters: rgb(var(--m-ink)/.68); --tw-prose-bullets: rgb(var(--m-ink)/.5); --tw-prose-hr: rgb(var(--m-ink)/.14); --tw-prose-quotes: var(--m-text); --tw-prose-quote-borders: rgb(var(--m-ink)/.2); --tw-prose-captions: rgb(var(--m-ink)/.68); --tw-prose-code: var(--m-text); --tw-prose-pre-code: var(--m-text); --tw-prose-pre-bg: var(--m-panel); --tw-prose-th-borders: rgb(var(--m-ink)/.2); --tw-prose-td-borders: rgb(var(--m-ink)/.12); }
            body.marketing { margin: 0; background: var(--m-ground); color: var(--m-text); font-size: 15.5px; line-height: 1.7; -webkit-font-smoothing: antialiased; }
            .marketing *, .marketing *::before, .marketing *::after { box-sizing: border-box; }
            .marketing a { color: var(--m-accent); text-decoration: none; text-underline-offset: 3px; }
            .marketing a:hover { color: var(--m-accent-hover); }
            .marketing ::selection { background: rgb(var(--m-accent-rgb)/.28); }
            .marketing :focus { outline: none; }
            .marketing :focus-visible { outline: 2px solid var(--m-accent); outline-offset: 3px; }
            .marketing summary { list-style: none; cursor: pointer; }
            .marketing summary::-webkit-details-marker { display: none; }
            .marketing summary:hover { color: var(--m-accent); }

            .marketing .cta-btn { background: var(--m-accent); color: var(--m-on-accent); }
            .marketing .cta-btn:hover { background: var(--m-accent-hover); color: var(--m-on-accent); }
            .marketing .ghost-btn { color: var(--m-text); }
            .marketing .ghost-btn:hover { background: rgb(var(--m-ink)/.06); color: var(--m-text); }
            .marketing .field { border: 1px solid rgb(var(--m-ink)/.16); background: var(--m-ground); color: var(--m-text); border-radius: 9px; padding: 12px 14px; font-size: 15px; }
            .marketing .field:focus { border-color: var(--m-accent); }

            .marketing .legal-h2 { font-family: 'Sora', sans-serif; font-weight: 600; font-size: 24px; letter-spacing: -.025em; margin: 0 0 12px; }
            .marketing .legal-p { margin: 0 0 32px; color: rgb(var(--m-ink)/.68); }

            .marketing .hero-glow { background: radial-gradient(60% 50% at 50% 0%, rgb(var(--m-accent-rgb)/.16), transparent 70%), radial-gradient(40% 40% at 85% 30%, rgba(111, 140, 236, .08), transparent 70%); }
            .marketing .hero-grid { background-image: radial-gradient(rgb(var(--m-ink)/.09) 1px, transparent 1px); background-size: 26px 26px; mask-image: radial-gradient(70% 60% at 50% 30%, #000 30%, transparent 75%); }
            .marketing .lift { transition: transform .25s ease, border-color .25s ease, background-color .25s ease; }
            .marketing .lift:hover { transform: translateY(-3px); border-color: rgb(var(--m-accent-rgb)/.35); }
            .marketing .mock-line { display: block; height: 7px; border-radius: 4px; background: rgb(var(--m-ink)/.12); }

            .js .reveal { opacity: 0; transform: translateY(18px); transition: opacity .7s ease, transform .7s cubic-bezier(.2, .7, .2, 1); transition-delay: var(--delay, 0s); }
            .js .reveal.is-visible { opacity: 1; transform: none; }

            @keyframes float { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(-6px); } }
            @keyframes blink { 50% { opacity: 0; } }
            @keyframes typing { 0%, 10% { width: 0; } 45%, 85% { width: 16ch; } 100% { width: 0; } }
            @keyframes flow { to { stroke-dashoffset: -20; } }
            @keyframes pulse-ring { 0% { box-shadow: 0 0 0 0 rgb(var(--m-accent-rgb)/.45); } 100% { box-shadow: 0 0 0 10px rgb(var(--m-accent-rgb)/0); } }
            @keyframes shimmer { 0% { background-position: -200% 0; } 100% { background-position: 200% 0; } }
            @keyframes fill { 0% { transform: scaleX(0); } 40%, 100% { transform: scaleX(1); } }
            @keyframes pop { 0%, 30% { opacity: 0; transform: scale(.6); } 45%, 100% { opacity: 1; transform: scale(1); } }

            .marketing .anim-float { animation: float 5s ease-in-out infinite; animation-delay: var(--delay, 0s); }
            .marketing .anim-blink { animation: blink 1s steps(1) infinite; }
            .marketing .anim-typing { overflow: hidden; white-space: nowrap; animation: typing 6s steps(16) infinite; }
            .marketing .anim-flow { stroke-dasharray: 4 6; animation: flow 1.2s linear infinite; }
            .marketing .anim-pulse { animation: pulse-ring 1.8s ease-out infinite; }
            .marketing .anim-shimmer { background: linear-gradient(90deg, rgb(var(--m-ink)/.06) 25%, rgb(var(--m-ink)/.16) 50%, rgb(var(--m-ink)/.06) 75%); background-size: 200% 100%; animation: shimmer 2.4s linear infinite; }
            .marketing .anim-fill { transform-origin: left; animation: fill 4s ease-out infinite; animation-delay: var(--delay, 0s); }
            .marketing .anim-pop { animation: pop 4s ease-out infinite; animation-delay: var(--delay, 0s); }

            @media (prefers-reduced-motion: reduce) {
                .marketing *, .marketing *::before, .marketing *::after { animation: none !important; transition: none !important; }
                .js .reveal { opacity: 1; transform: none; }
                .marketing .anim-typing { width: 16ch; }
            }
        </style>
        <script>
            document.documentElement.classList.add('js');
            (() => {
                let theme = null;
                try { theme = localStorage.getItem('vueuse-color-scheme'); } catch {}
                if (theme === 'light' || theme === 'dark') document.documentElement.classList.add(theme);
            })();
        </script>

        <script
            src="https://rybbit.dricle.be/api/script.js"
            data-site-id="c2bb312ab031"
            defer
        ></script>
    </head>
    <body class="marketing font-sans antialiased">
        @include('marketing.partials.header')

        {{ $slot }}

        @include('marketing.partials.footer')

        <script>
            (() => {
                document.querySelectorAll('[data-theme-toggle]').forEach(button => button.addEventListener('click', () => {
                    const root = document.documentElement;
                    const isLight = root.classList.contains('light') || (!root.classList.contains('dark') && matchMedia('(prefers-color-scheme: light)').matches);
                    const theme = isLight ? 'dark' : 'light';
                    root.classList.remove('light', 'dark');
                    root.classList.add(theme);
                    try { localStorage.setItem('vueuse-color-scheme', theme); } catch {}
                }));

                const elements = document.querySelectorAll('.reveal');
                if (!('IntersectionObserver' in window)) {
                    elements.forEach(element => element.classList.add('is-visible'));
                    return;
                }
                const observer = new IntersectionObserver(entries => entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('is-visible');
                        observer.unobserve(entry.target);
                    }
                }), { rootMargin: '0px 0px -8% 0px' });
                elements.forEach(element => observer.observe(element));
            })();
        </script>
    </body>
</html>
