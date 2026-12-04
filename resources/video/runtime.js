/*
 * The Eveil motion-design video runtime: deterministic, style-driven social
 * videos described as plain JavaScript, played back live in any browser and
 * rendered frame by frame by `render.mjs`.
 *
 * Every motion is a paused Web Animation (with real spring physics via CSS
 * `linear()` curves) or a pure `tick(t)` function, so `seek(t)` places the
 * entire frame—including 3D camera drift, film grain, kinetic captions, SVG
 * draws, charts, chat typing and split sliders—at exact frame `t` in any order.
 *
 * Nothing here reaches the network: assets arrive as local URLs staged by the
 * renderer or signed URLs in the sandboxed editor preview.
 */
(() => {
    const SOUNDS = [
        'pop', 'click', 'typing', 'chime', 'reveal',
        'whoosh', 'hit', 'riser', 'swipe', 'notify', 'shutter', 'tick'
    ]

    const DEFAULT_THEME = {
        background: '#121212',
        surface: '#1c1c1c',
        ink: '#f4f4f4',
        muted: 'rgba(244,244,244,.66)',
        accent: '#f4f4f4',
        accent2: '#bdbdbd',
        display: 'Inter',
        body: 'Inter',
        grid: false,
        glow: false,
        grain: null,
        chrome: null,
        camera: null,
        emphasis: 'color'
    }

    /**
     * Visual presets per archetype (`v.style(...)`). Each archetype sets its
     * own surface geometry, default camera motion, chrome, grain and caption
     * treatment so videos genuinely look like distinct productions.
     */
    const STYLE_PROFILES = {
        kinetic: {
            radius: 10,
            borderWidth: 2,
            surfaceStyle: 'solid',
            camera: 'zoom-in',
            grain: true,
            chrome: 'none',
            captionStyle: 'bold-pop',
            defaultTransition: 'whip-left',
            align: 'center'
        },
        product_3d: {
            radius: 24,
            borderWidth: 1,
            surfaceStyle: 'glass',
            camera: 'drift',
            grain: true,
            chrome: 'none',
            captionStyle: 'pill',
            defaultTransition: 'zoom-through',
            align: 'center'
        },
        editorial: {
            radius: 4,
            borderWidth: 1,
            surfaceStyle: 'hairline',
            camera: 'zoom-in',
            grain: true,
            chrome: 'editorial',
            captionStyle: 'editorial-bar',
            defaultTransition: 'curtain',
            align: 'left'
        },
        split_story: {
            radius: 18,
            borderWidth: 1.5,
            surfaceStyle: 'crisp',
            camera: 'static',
            grain: false,
            chrome: 'none',
            captionStyle: 'pill',
            defaultTransition: 'shutter',
            align: 'center'
        },
        swiss_poster: {
            radius: 0,
            borderWidth: 3,
            surfaceStyle: 'brutalist',
            camera: 'static',
            grain: false,
            chrome: 'editorial',
            captionStyle: 'editorial-bar',
            defaultTransition: 'cut',
            align: 'left'
        },
        social_native: {
            radius: 24,
            borderWidth: 1,
            surfaceStyle: 'native',
            camera: 'drift',
            grain: false,
            chrome: 'story-bars',
            captionStyle: 'pill',
            defaultTransition: 'rise',
            align: 'center'
        },
        data_story: {
            radius: 16,
            borderWidth: 1,
            surfaceStyle: 'analytical',
            camera: 'zoom-in',
            grain: false,
            chrome: 'editorial',
            captionStyle: 'pill',
            defaultTransition: 'wipe',
            align: 'left'
        }
    }

    /**
     * Generates a true damped harmonic oscillator spring curve as a native CSS
     * `linear(...)` timing function, giving authentic motion-design bounce and
     * overshoot without per-frame JS work.
     */
    const springCurve = (stiffness = 210, damping = 17, mass = 0.9, samples = 36) => {
        const w0 = Math.sqrt(stiffness / mass)
        const zeta = damping / (2 * Math.sqrt(stiffness * mass))
        const values = []
        const duration = 1.15
        for (let i = 0; i <= samples; i++) {
            const t = (i / samples) * duration
            let v
            if (zeta < 1) {
                const wd = w0 * Math.sqrt(1 - zeta * zeta)
                v = 1 - Math.exp(-zeta * w0 * t) * (Math.cos(wd * t) + (zeta * w0 / wd) * Math.sin(wd * t))
            } else {
                v = 1 - Math.exp(-w0 * t) * (1 + w0 * t)
            }
            values.push(i === 0 ? '0' : i === samples ? '1' : v.toFixed(4))
        }

        return `linear(${values.join(', ')})`
    }

    const ease = 'cubic-bezier(.22,1,.36,1)'
    const easeInOut = 'cubic-bezier(.65,0,.35,1)'
    const easeExpo = 'cubic-bezier(.16,1,.3,1)'
    const easeSnap = 'cubic-bezier(.19,1,.22,1)'
    const springSoft = springCurve(180, 20, 1.0)
    const springPop = springCurve(260, 17, 0.85)
    const springSnappy = springCurve(340, 22, 0.8)

    const el = (tag, style = {}, parent = null, text = null) => {
        const node = document.createElement(tag)
        Object.assign(node.style, style)
        if (text !== null) {
            node.textContent = text
        }
        parent?.appendChild(node)

        return node
    }

    const probe = document.createElement('canvas').getContext('2d')
    const hex = (color) => {
        probe.fillStyle = '#000000'
        probe.fillStyle = String(color)

        return probe.fillStyle
    }
    const luminance = (color) => {
        const h = hex(color)
        if (!h.startsWith('#')) {
            return 0.5
        }
        const [r, g, b] = [1, 3, 5]
            .map(i => parseInt(h.slice(i, i + 2), 16) / 255)
            .map(c => c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4)

        return 0.2126 * r + 0.7152 * g + 0.722 * b
    }
    const contrast = (a, b) => {
        const [light, dark] = [luminance(a), luminance(b)].sort((x, y) => y - x)

        return (light + 0.05) / (dark + 0.05)
    }

    const COVERING = ['push', 'rise', 'wipe', 'iris', 'whip-left', 'whip-up', 'shutter', 'curtain', 'diagonal']
    const ALL_TRANSITIONS = ['blur', 'cut', 'zoom-through', 'flip', ...COVERING]

    const rich = (node, text) => {
        String(text)
            .split(/(\*\*[^*]+\*\*)/)
            .filter(Boolean)
            .forEach((part) => {
                const strong = part.startsWith('**')
                const span = el('span', {}, node, strong ? part.slice(2, -2) : part)
                if (strong) {
                    span.className = 'grad'
                }
            })

        return node
    }

    const fitDrawn = (video) => {
        const hold = el('style', {}, document.head, '.measuring * { transform: none !important; translate: none !important; scale: none !important; rotate: none !important; }')
        video.root.classList.add('measuring')
        const frame = video.root.getBoundingClientRect()
        const k = frame.width / video.width
        const pad = 40 * video.unit
        const blocks = new Set()
        for (const layer of video.root.querySelectorAll('[data-drawn]')) {
            const walker = document.createTreeWalker(layer, NodeFilter.SHOW_TEXT)
            while (walker.nextNode()) {
                let node = walker.currentNode.parentElement
                if (!walker.currentNode.textContent.trim()) {
                    continue
                }
                const svgText = node.closest('svg') ? node.closest('text') : null
                if (node.closest('svg')) {
                    if (svgText) {
                        blocks.add(svgText)
                    }
                    continue
                }
                while (node !== layer && getComputedStyle(node).display.startsWith('inline')) {
                    node = node.parentElement
                }
                if (node !== layer) {
                    blocks.add(node)
                }
            }
        }
        const fixes = [...blocks].map((block) => {
            const range = document.createRange()
            range.selectNodeContents(block)
            const text = range.getBoundingClientRect()
            const left = (text.left - frame.left) / k
            const right = (text.right - frame.left) / k
            if (left >= pad && right <= video.width - pad) {
                return null
            }
            const box = block.getBoundingClientRect()
            const boxLeft = (box.left - frame.left) / k
            const origin = left >= pad ? left : right <= video.width - pad ? right : (boxLeft + (box.right - frame.left) / k) / 2
            const room = left >= pad ? video.width - pad - left : right <= video.width - pad ? right - pad : video.width - 2 * pad
            const scale = Math.min(1, room / Math.max(1, right - left))
            const [l, r] = [origin + (left - origin) * scale, origin + (right - origin) * scale]
            const shift = l < pad ? pad - l : r > video.width - pad ? video.width - pad - r : 0
            const unit = block instanceof SVGElement ? (block.getScreenCTM()?.a || k) / k : 1

            return { block, scale, shift: shift / unit, origin: `${(origin - boxLeft) / unit}px 50%` }
        })
        video.root.classList.remove('measuring')
        hold.remove()
        for (const fix of fixes.filter(Boolean)) {
            if (fix.block instanceof SVGElement) {
                fix.block.style.transformBox = 'fill-box'
            }
            fix.block.style.transformOrigin = fix.origin
            fix.block.style.scale = String(fix.scale)
            fix.block.style.translate = `${fix.shift}px 0`
        }
    }

    /**
     * Lightweight deterministic layout audit run once after building so severe
     * structural bugs (blank scene, massive overflow) are surfaced in the
     * manifest without extra LLM cost.
     */
    const auditLayout = (video) => {
        const issues = []
        if (video.scenes.length === 0) {
            issues.push('No scenes were added to the video.')
            return issues
        }
        video.scenes.forEach((scene, index) => {
            const hasContent = scene.stage.childElementCount > 0 || scene.node.querySelectorAll('[data-drawn], [data-layer], img, svg, [data-split]').length > 0
            if (!hasContent) {
                issues.push(`Scene ${index + 1} has no visible elements.`)
            }
        })
        if (video.duration > 48) {
            issues.push(`Total video duration is ${video.duration.toFixed(1)}s, which exceeds the 45s social ceiling.`)
        }

        return issues
    }

    class Video {
        constructor (options = {}) {
            this.width = options.width ?? 1080
            this.height = options.height ?? 1920
            this.fps = options.fps ?? 30
            this.assets = options.assets ?? {}
            this.duration = 0
            this.sounds = []
            this.voices = []
            this.track = null
            this.audio = options.audio ?? { voices: {}, durations: {}, timings: {}, music: null }
            this.tickers = []
            this.scenes = []
            this.styleName = null
            this.captionConfig = { enabled: options.captions ?? true, style: null }
            this.unit = Math.min(this.width, this.height) / 1080
            this.root = el('div', {
                position: 'fixed',
                inset: '0',
                width: `${this.width}px`,
                height: `${this.height}px`,
                overflow: 'hidden',
                perspective: `${2200 * this.unit}px`
            }, document.body)
            this.theme({})
        }

        get profile () {
            return STYLE_PROFILES[this.styleName] ?? STYLE_PROFILES.product_3d
        }

        /** Activates one of the motion-design archetypes before scenes are added. */
        style (name) {
            if (STYLE_PROFILES[name]) {
                this.styleName = name
                this.root.dataset.style = name
            }

            return this
        }

        /** Controls synced word-by-word captions when the video has voice lines. */
        captions (config = true) {
            if (typeof config === 'boolean') {
                this.captionConfig.enabled = config
            } else if (config && typeof config === 'object') {
                if (typeof config.enabled === 'boolean') {
                    this.captionConfig.enabled = config.enabled
                }
                if (typeof config.style === 'string') {
                    this.captionConfig.style = config.style
                }
            }

            return this
        }

        theme (theme) {
            this.colors = { ...DEFAULT_THEME, ...(this.colors ?? {}), ...theme }
            const c = this.colors
            const accentHex = hex(c.accent)
            const onAccent = [c.background, c.ink, '#111111', '#ffffff'].map(hex).find(col => contrast(col, accentHex) >= 4.5) ?? '#ffffff'
            Object.assign(this.root.style, {
                background: c.background,
                color: c.ink,
                fontFamily: `${c.body}, Inter, sans-serif`
            })
            this.root.style.setProperty('--accent', c.accent)
            this.root.style.setProperty('--accent2', c.accent2)
            this.root.style.setProperty('--accent-soft', `${accentHex}3d`)
            this.root.style.setProperty('--on-accent', onAccent)
            this.root.dataset.emphasis = c.emphasis

            return this
        }

        sound (name, at, volume = 0.5) {
            if (SOUNDS.includes(name)) {
                this.sounds.push({ name, at: Math.max(0, at), volume })
            }

            return this
        }

        narrator (name) {
            this.voiceName = String(name)

            return this
        }

        music (prompt, volume = 0.22) {
            this.track = { prompt: String(prompt), volume }

            return this
        }

        scene (options, build) {
            const opts = typeof options === 'object' ? options : { duration: options }
            const duration = Math.max(0.5, Number(opts.duration) || 3)
            const scene = new Scene(this, this.duration, duration, opts)
            const previous = this.scenes.at(-1)
            this.scenes.push(scene)
            build(scene)
            scene.finish()
            previous?.leave(scene)
            this.duration += scene.duration

            return this
        }

        animate (node, keyframes, at, duration, easing = ease, fill = 'both') {
            return node.animate(keyframes, { delay: at * 1000, duration: Math.max(1, duration * 1000), fill, easing })
        }

        tick (fn) {
            this.tickers.push(fn)
        }

        background () {
            const c = this.colors
            const glow = el('div', {
                position: 'absolute',
                inset: '-25%',
                background: c.glow
                    ? `radial-gradient(46% 36% at 24% 18%, ${hex(c.accent)}36, transparent 70%), radial-gradient(44% 34% at 78% 82%, ${hex(c.accent2)}2c, transparent 70%)`
                    : 'none',
                pointerEvents: 'none'
            }, this.root)
            this.root.prepend(glow)
            if (c.glow) {
                this.animate(glow, [{ transform: 'translate(-4%, -2%) scale(1)' }, { transform: 'translate(4%, 3%) scale(1.06)' }], 0, Math.max(1, this.duration), 'ease-in-out')
            }
            if (c.grid) {
                const size = 64 * this.unit
                const gridColor = `${hex(c.ink)}12`
                const grid = el('div', {
                    position: 'absolute',
                    inset: '0',
                    backgroundImage: this.styleName === 'data_story'
                        ? `radial-gradient(${hex(c.ink)}26 1.5px, transparent 1.5px)`
                        : `linear-gradient(${gridColor} 1px, transparent 1px), linear-gradient(90deg, ${gridColor} 1px, transparent 1px)`,
                    backgroundSize: `${size}px ${size}px`,
                    maskImage: 'radial-gradient(ellipse at center, black 30%, transparent 80%)',
                    pointerEvents: 'none'
                }, this.root)
                glow.after(grid)
                this.animate(grid, [{ backgroundPosition: '0 0' }, { backgroundPosition: `0 ${size * 2}px` }], 0, Math.max(1, this.duration), 'linear')
            }
        }

        /** Film grain, optional story-bars or editorial chrome, and synced kinetic captions. */
        overlays () {
            const u = this.unit
            const grainOn = this.colors.grain !== null ? Boolean(this.colors.grain) : Boolean(this.profile.grain)
            if (grainOn) {
                const svgNoise = encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="220" height="220"><filter id="n"><feTurbulence type="fractalNoise" baseFrequency="0.82" numOctaves="2" stitchTiles="stitch"/></filter><rect width="220" height="220" filter="url(#n)" opacity="0.55"/></svg>')
                const grain = el('div', {
                    position: 'absolute',
                    inset: '-80px',
                    zIndex: '50',
                    pointerEvents: 'none',
                    opacity: '0.045',
                    mixBlendMode: 'overlay',
                    backgroundImage: `url("data:image/svg+xml,${svgNoise}")`,
                    backgroundSize: '220px 220px'
                }, this.root)
                this.tick((t) => {
                    const frame = Math.floor(t * 15)
                    const ox = ((frame * 37) % 70)
                    const oy = ((frame * 53) % 70)
                    grain.style.transform = `translate(${ox}px, ${oy}px)`
                })
            }

            const chrome = this.colors.chrome ?? this.profile.chrome
            if (chrome === 'story-bars' && this.scenes.length > 1) {
                const bar = el('div', {
                    position: 'absolute',
                    top: `${32 * u}px`,
                    left: `${36 * u}px`,
                    right: `${36 * u}px`,
                    display: 'flex',
                    gap: `${10 * u}px`,
                    zIndex: '45',
                    pointerEvents: 'none'
                }, this.root)
                const fills = this.scenes.map((scene) => {
                    const track = el('div', {
                        flex: '1',
                        height: `${5 * u}px`,
                        borderRadius: '99px',
                        background: 'rgba(255,255,255,.26)',
                        overflow: 'hidden',
                        boxShadow: '0 1px 4px rgba(0,0,0,.35)'
                    }, bar)
                    const fill = el('div', {
                        width: '100%',
                        height: '100%',
                        background: '#ffffff',
                        transformOrigin: 'left center',
                        transform: 'scaleX(0)'
                    }, track)

                    return { scene, fill }
                })
                this.tick((t) => {
                    for (const { scene, fill } of fills) {
                        const p = Math.max(0, Math.min(1, (t - scene.start) / Math.max(0.01, scene.duration)))
                        fill.style.transform = `scaleX(${p})`
                    }
                })
            } else if (chrome === 'editorial' && this.scenes.length > 1) {
                const folio = el('div', {
                    position: 'absolute',
                    top: `${42 * u}px`,
                    right: `${56 * u}px`,
                    zIndex: '45',
                    fontFamily: 'JetBrains Mono, monospace',
                    fontSize: `${21 * u}px`,
                    letterSpacing: '.12em',
                    pointerEvents: 'none',
                    opacity: '0.7'
                }, this.root)
                const total = String(this.scenes.length).padStart(2, '0')
                this.tick((t) => {
                    const active = Math.max(0, this.scenes.findIndex(sc => t >= sc.start && t < sc.start + sc.duration))
                    const idx = active === -1 ? this.scenes.length - 1 : active
                    const scene = this.scenes[idx]
                    folio.textContent = `${String(idx + 1).padStart(2, '0')} / ${total}`
                    folio.style.color = scene?.folioInk ?? scene?.colors.ink ?? this.colors.ink
                })
            }

            if (this.captionConfig.enabled && this.voices.length > 0) {
                this.mountCaptions()
            }
        }

        mountCaptions () {
            const u = this.unit
            const accent = hex(this.colors.accent)
            const onAccent = [this.colors.background, '#0b0d12', '#ffffff'].map(hex).find(col => contrast(col, accent) >= 4.5) ?? '#0b0d12'
            const style = this.captionConfig.style ?? this.profile.captionStyle ?? 'pill'
            const durations = this.audio.durations ?? {}
            const timings = this.audio.timings ?? {}

            // Build absolute word-level chunks (3–5 words per card) for crisp readability.
            const chunks = []
            for (const line of this.voices) {
                const rawWords = Array.isArray(timings[line.text]) && timings[line.text].length > 0
                    ? timings[line.text].map(w => ({ word: String(w.word), start: line.at + Number(w.start), end: line.at + Number(w.end) }))
                    : (() => {
                            const dur = Number(durations[line.text] ?? 0)
                            if (dur <= 0) {
                                return []
                            }
                            const parts = String(line.text).trim().split(/\s+/).filter(Boolean)
                            if (!parts.length) {
                                return []
                            }
                            const totalChars = parts.reduce((sum, w) => sum + Math.max(2, w.length), 0)
                            let cursor = line.at
                            return parts.map((w) => {
                                const span = dur * (Math.max(2, w.length) / totalChars)
                                const item = { word: w, start: cursor, end: cursor + span }
                                cursor += span
                                return item
                            })
                        })()

                if (!rawWords.length) {
                    continue
                }
                const maxPerChunk = this.width > this.height ? 6 : 4
                for (let i = 0; i < rawWords.length; i += maxPerChunk) {
                    const slice = rawWords.slice(i, i + maxPerChunk)
                    chunks.push({
                        start: slice[0].start,
                        end: slice[slice.length - 1].end + 0.14,
                        words: slice
                    })
                }
            }

            if (!chunks.length) {
                return
            }

            const wrap = el('div', { display: 'none' }, this.root)
            wrap.className = 'eveil-caption-wrap'
            const box = el('div', {
                fontFamily: `${this.colors.display}, Inter, sans-serif`,
                fontSize: `${(this.width > this.height ? 38 : 44) * u}px`
            }, wrap)
            box.className = 'eveil-caption-box'
            box.dataset.captionStyle = style
            box.style.setProperty('--caption-accent', accent)
            box.style.setProperty('--caption-on-accent', onAccent)

            let renderedChunk = null
            let wordNodes = []

            this.tick((t) => {
                const active = chunks.find(c => t >= c.start && t <= c.end) ?? null
                if (!active) {
                    wrap.style.display = 'none'
                    renderedChunk = null
                    return
                }
                wrap.style.display = 'flex'
                if (renderedChunk !== active) {
                    renderedChunk = active
                    box.textContent = ''
                    wordNodes = active.words.map((w) => {
                        const span = el('span', {}, box, w.word)
                        span.className = 'eveil-caption-word'
                        return { span, w }
                    })
                }
                for (const { span, w } of wordNodes) {
                    const isActive = t >= w.start && t <= w.end + 0.04
                    const isPast = t > w.end + 0.04
                    span.className = isActive
                        ? 'eveil-caption-word is-active'
                        : isPast
                            ? 'eveil-caption-word is-past'
                            : 'eveil-caption-word'
                }
            })
        }

        seek (t) {
            const ms = Math.max(0, Math.min(t, this.duration)) * 1000
            for (const animation of this.root.getAnimations({ subtree: true })) {
                animation.currentTime = ms
            }
            for (const fn of this.tickers) {
                fn(t)
            }
        }

        manifest () {
            const voiced = this.voices
                .filter(line => this.audio.voices?.[line.text])
                .map(line => ({ src: this.audio.voices[line.text], at: line.at, volume: line.volume, voice: true }))
            const music = this.track && this.audio.music
                ? [{ src: this.audio.music, at: 0, volume: this.track.volume, music: true }]
                : []

            return {
                width: this.width,
                height: this.height,
                fps: this.fps,
                duration: this.duration,
                style: this.styleName,
                sounds: [...this.sounds, ...voiced, ...music],
                voices: this.voices.map(line => line.text),
                narrator: this.voiceName ?? null,
                music: this.track?.prompt ?? null,
                issues: this.layoutIssues ?? []
            }
        }
    }

    class Scene {
        constructor (video, start, duration, options) {
            this.video = video
            this.start = start
            this.duration = duration
            this.options = options
            const v = video
            const align = options.align ?? (v.styleName ? v.profile.align : 'center')
            this.align = align
            this.node = el('div', {
                position: 'absolute',
                inset: '0',
                overflow: 'hidden',
                isolation: 'isolate'
            }, v.root)
            // Inner stage carries the flex layout AND optional subtle camera drift,
            // decoupled from `this.node`'s scene transition transforms.
            this.stage = el('div', {
                position: 'absolute',
                inset: '0',
                display: 'flex',
                flexDirection: 'column',
                alignItems: align === 'left' ? 'flex-start' : 'center',
                justifyContent: options.justify ?? 'center',
                gap: `${36 * v.unit}px`,
                padding: `${112 * v.unit}px ${76 * v.unit}px`,
                boxSizing: 'border-box',
                textAlign: align === 'left' ? 'left' : 'center',
                transformStyle: 'preserve-3d'
            }, this.node)

            this.transition = ALL_TRANSITIONS.includes(options.transition)
                ? options.transition
                : (v.styleName ? v.profile.defaultTransition : 'blur')
            this.transitionSound = options.sound !== false

            const field = options.background ?? (COVERING.includes(this.transition) ? 'background' : null)
            if (field) {
                this.paint(field, options.ink)
            }
            this.lines = []
            if (options.label) {
                this.label(options.label)
            }
        }

        finish () {
            const lengths = this.video.audio.durations ?? {}
            let end = 0
            for (const line of this.lines.sort((a, b) => a.at - b.at)) {
                const at = Math.max(line.at, end)
                end = at + (lengths[line.text] ?? 0) + 0.15
                this.video.voices.push({ text: line.text, at: this.at(at), volume: line.volume })
            }
            this.duration = Math.max(this.duration, end + 0.35)

            const v = this.video
            const isFirst = this.start === 0
            const length = Math.min(
                ['whip-left', 'whip-up'].includes(this.transition) ? 0.34 : this.transition === 'blur' ? 0.32 : 0.48,
                this.duration / 3.5
            )

            const arrivals = {
                'blur': [{ opacity: 0, transform: 'scale(1.08)', filter: 'blur(14px)' }, { opacity: 1, transform: 'scale(1)', filter: 'blur(0px)' }],
                'cut': [{ opacity: 1 }, { opacity: 1 }],
                'push': [{ transform: 'translateX(100%)' }, { transform: 'translateX(0)' }],
                'rise': [{ transform: 'translateY(100%)' }, { transform: 'translateY(0)' }],
                'wipe': [{ clipPath: 'inset(0 100% 0 0)' }, { clipPath: 'inset(0 0% 0 0)' }],
                'iris': [{ clipPath: 'circle(0% at 50% 50%)' }, { clipPath: 'circle(80% at 50% 50%)' }],
                'whip-left': [
                    { transform: 'translateX(105%) skewX(-8deg)', filter: 'blur(6px)' },
                    { offset: 0.65, transform: 'translateX(-1.5%) skewX(1deg)', filter: 'blur(0px)' },
                    { transform: 'translateX(0) skewX(0deg)', filter: 'blur(0px)' }
                ],
                'whip-up': [
                    { transform: 'translateY(105%) scaleY(1.06)', filter: 'blur(6px)' },
                    { offset: 0.68, transform: 'translateY(-1.2%) scaleY(0.99)', filter: 'blur(0px)' },
                    { transform: 'translateY(0) scaleY(1)', filter: 'blur(0px)' }
                ],
                'shutter': [
                    { clipPath: 'inset(50% 0 50% 0)' },
                    { clipPath: 'inset(0% 0 0% 0)' }
                ],
                'zoom-through': [
                    { opacity: 0, transform: 'scale(0.84)', filter: 'blur(10px)' },
                    { opacity: 1, transform: 'scale(1)', filter: 'blur(0px)' }
                ],
                'flip': [
                    { opacity: 0, transform: 'perspective(1800px) rotateY(75deg) scale(0.92)' },
                    { opacity: 1, transform: 'perspective(1800px) rotateY(0deg) scale(1)' }
                ],
                'curtain': [
                    { clipPath: 'inset(0 0 0 100%)' },
                    { clipPath: 'inset(0 0 0 0%)' }
                ],
                'diagonal': [
                    { clipPath: 'polygon(100% 0, 100% 0, 100% 100%, 100% 100%)' },
                    { clipPath: 'polygon(0 0, 100% 0, 100% 100%, 0 100%)' }
                ]
            }

            v.animate(this.node, [{ visibility: 'hidden' }, { visibility: 'visible' }], this.start, 0.001, 'linear')
            if (!isFirst || this.transition === 'blur' || this.transition === 'iris') {
                const easing = ['whip-left', 'whip-up', 'zoom-through'].includes(this.transition)
                    ? easeExpo
                    : this.transition === 'blur'
                        ? ease
                        : easeInOut
                v.animate(this.node, arrivals[this.transition] ?? arrivals.blur, this.start, length, easing)
            }

            // Curtain adds a fast brand-accent sweep bar over the edge for motion polish.
            if (!isFirst && this.transition === 'curtain') {
                const sweep = el('div', {
                    position: 'absolute',
                    inset: '0',
                    background: this.colors.accent,
                    zIndex: '25',
                    pointerEvents: 'none'
                }, this.node)
                v.animate(sweep, [
                    { transform: 'translateX(100%)' },
                    { offset: 0.45, transform: 'translateX(0%)' },
                    { transform: 'translateX(-105%)' }
                ], this.start, length * 1.15, easeInOut)
            }

            // Subtle transition SFX (only between scenes, never on frame 0).
            if (!isFirst && this.transitionSound) {
                if (['push', 'whip-left', 'whip-up', 'curtain', 'diagonal'].includes(this.transition)) {
                    v.sound('whoosh', this.start, 0.24)
                } else if (this.transition === 'shutter') {
                    v.sound('shutter', this.start, 0.28)
                } else if (this.transition === 'rise' || this.transition === 'wipe') {
                    v.sound('swipe', this.start, 0.22)
                }
            }

            // Subtle continuous camera motion on the stage so nothing feels frozen.
            const camera = this.options.camera ?? v.colors.camera ?? (v.styleName ? v.profile.camera : 'static')
            if (camera === 'drift') {
                v.animate(this.stage, [
                    { transform: 'scale(1) rotateX(1.2deg) rotateY(-1.4deg)' },
                    { transform: 'scale(1.032) rotateX(-0.8deg) rotateY(1.4deg)' }
                ], this.start, this.duration, 'linear')
            } else if (camera === 'zoom-in') {
                v.animate(this.stage, [
                    { transform: 'scale(1)' },
                    { transform: 'scale(1.04)' }
                ], this.start, this.duration, 'linear')
            } else if (camera === 'zoom-out') {
                v.animate(this.stage, [
                    { transform: 'scale(1.05)' },
                    { transform: 'scale(1)' }
                ], this.start, this.duration, 'linear')
            }
        }

        leave (next) {
            const v = this.video
            const end = this.start + this.duration
            if (next.transition === 'push' || next.transition === 'whip-left') {
                v.animate(this.node, [{ transform: 'translateX(0)' }, { transform: 'translateX(-32%)', opacity: 0.35 }], end, 0.42, easeInOut, 'forwards')
            } else if (next.transition === 'whip-up') {
                v.animate(this.node, [{ transform: 'translateY(0)' }, { transform: 'translateY(-30%)', opacity: 0.35 }], end, 0.36, easeInOut, 'forwards')
            } else if (next.transition === 'zoom-through') {
                v.animate(this.node, [{ opacity: 1, transform: 'scale(1)', filter: 'blur(0px)' }, { opacity: 0, transform: 'scale(1.22)', filter: 'blur(12px)' }], end - 0.16, 0.28, 'ease-in', 'forwards')
                return
            } else if (next.transition === 'flip') {
                v.animate(this.node, [{ opacity: 1, transform: 'perspective(1800px) rotateY(0deg)' }, { opacity: 0, transform: 'perspective(1800px) rotateY(-70deg) scale(0.92)' }], end - 0.12, 0.3, 'ease-in', 'forwards')
                return
            } else if (next.transition === 'cut') {
                v.animate(this.node, [{ opacity: 1 }, { opacity: 0 }], end, 0.001, 'linear', 'forwards')
                return
            } else if (!COVERING.includes(next.transition)) {
                v.animate(this.node, [{ opacity: 1, filter: 'blur(0px)', transform: 'scale(1)' }, { opacity: 0, filter: 'blur(10px)', transform: 'scale(.96)' }], end - 0.25, 0.25, 'ease-in', 'forwards')
                return
            }
            v.animate(this.node, [{ visibility: 'visible' }, { visibility: 'hidden' }], end + 0.55, 0.001, 'linear', 'forwards')
        }

        paint (field, ink) {
            const theme = this.video.colors
            const background = hex(theme[field] ?? field)
            const text = ink ? hex(theme[ink] ?? ink) : [theme.ink, theme.background, '#ffffff', '#111111'].map(hex).find(c => contrast(c, background) >= 4.5) ?? '#ffffff'
            const readable = color => contrast(color, background) >= 2.3 ? hex(color) : text
            const accent = readable(theme.accent)
            const onAccent = [background, text, '#111111', '#ffffff'].map(hex).find(col => contrast(col, accent) >= 4.5) ?? background
            this.palette = {
                background,
                ink: text,
                muted: `${text}bf`,
                surface: `${text}14`,
                accent,
                accent2: accent === text ? text : readable(theme.accent2),
                onAccent
            }
            this.node.style.background = background
            this.node.style.color = text
            this.node.style.setProperty('--accent', this.palette.accent)
            this.node.style.setProperty('--accent2', this.palette.accent2)
            this.node.style.setProperty('--accent-soft', `${this.palette.accent}3d`)
            this.node.style.setProperty('--on-accent', onAccent)
        }

        get unit () {
            return this.video.unit
        }

        get colors () {
            return this.palette ? { ...this.video.colors, ...this.palette } : this.video.colors
        }

        at (t = 0) {
            return this.start + t
        }

        pop (node, at = 0, distance = 36) {
            const u = this.unit
            const style = this.video.styleName
            if (style === 'swiss_poster') {
                this.video.animate(node, [
                    { clipPath: 'inset(0 100% 0 0)', opacity: 0.99 },
                    { clipPath: 'inset(0 0% 0 0)', opacity: 1 }
                ], this.at(at), 0.42, easeExpo)

                return node
            }
            if (style === 'kinetic') {
                this.video.animate(node, [
                    { opacity: 0, transform: `translateX(${-56 * u}px) skewX(-5deg)` },
                    { opacity: 1, transform: 'translateX(0) skewX(0deg)' }
                ], this.at(at), 0.34, easeSnap)

                return node
            }
            if (style === 'editorial') {
                this.video.animate(node, [
                    { opacity: 0, transform: `translateY(${20 * u}px)` },
                    { opacity: 1, transform: 'translateY(0)' }
                ], this.at(at), 0.72, easeExpo)

                return node
            }
            if (style === 'product_3d') {
                this.video.animate(node, [
                    { opacity: 0, transform: `perspective(1400px) rotateX(12deg) translateY(${48 * u}px) scale(.94)` },
                    { opacity: 1, transform: 'perspective(1400px) rotateX(0deg) translateY(0) scale(1)' }
                ], this.at(at), 0.66, springSoft)

                return node
            }
            if (style === 'data_story') {
                this.video.animate(node, [
                    { opacity: 0, transform: `translateY(${18 * u}px)` },
                    { opacity: 1, transform: 'translateY(0)' }
                ], this.at(at), 0.44, easeExpo)

                return node
            }

            this.video.animate(node, [
                { opacity: 0, transform: `translateY(${distance * u}px) scale(.94)` },
                { opacity: 1, transform: 'translateY(0) scale(1)' }
            ], this.at(at), 0.58, springPop)

            return node
        }

        voice (text, { at = 0.2, volume = 1 } = {}) {
            this.lines.push({ text: String(text), at: Math.max(0, at), volume })

            return this
        }

        label (text) {
            const u = this.unit
            const isLeft = this.align === 'left'
            const node = el('div', {
                position: 'absolute',
                top: `${44 * u}px`,
                left: isLeft ? `${76 * u}px` : '0',
                right: isLeft ? `${180 * u}px` : '0',
                textAlign: isLeft ? 'left' : 'center',
                fontFamily: 'JetBrains Mono, monospace',
                fontSize: `${22 * u}px`,
                fontWeight: '600',
                letterSpacing: '.14em',
                textTransform: 'uppercase',
                color: this.colors.accent,
                zIndex: '5'
            }, this.node, text)

            return this.pop(node, 0.08, 12)
        }

        /** Style-aware surface card used by bricks (brutalist, hairline, glass, native, etc.). */
        card (style = {}, parent = this.stage) {
            const u = this.unit
            const prof = this.video.profile
            const c = this.colors
            const base = {
                borderRadius: `${prof.radius * u}px`,
                boxSizing: 'border-box'
            }
            if (prof.surfaceStyle === 'brutalist') {
                Object.assign(base, {
                    background: c.background,
                    border: `${3 * u}px solid ${c.ink}`,
                    boxShadow: `${10 * u}px ${10 * u}px 0 ${c.accent}`
                })
            } else if (prof.surfaceStyle === 'hairline') {
                Object.assign(base, {
                    background: `${hex(c.ink)}06`,
                    border: `1px solid ${hex(c.ink)}26`,
                    boxShadow: 'none'
                })
            } else if (prof.surfaceStyle === 'native') {
                Object.assign(base, {
                    background: `${hex(c.ink)}12`,
                    border: `1px solid ${hex(c.ink)}1a`,
                    backdropFilter: 'blur(18px)',
                    WebkitBackdropFilter: 'blur(18px)',
                    boxShadow: `0 ${18 * u}px ${48 * u}px -${16 * u}px rgba(0,0,0,.32)`
                })
            } else if (prof.surfaceStyle === 'analytical') {
                Object.assign(base, {
                    background: `${hex(c.ink)}0a`,
                    border: `1px solid ${hex(c.ink)}1e`,
                    boxShadow: `0 ${20 * u}px ${60 * u}px -${24 * u}px rgba(0,0,0,.35)`
                })
            } else {
                Object.assign(base, {
                    background: `linear-gradient(180deg, ${hex(c.ink)}12, ${hex(c.ink)}06)`,
                    border: `1px solid ${hex(c.ink)}20`,
                    boxShadow: `0 ${32 * u}px ${90 * u}px -${36 * u}px ${hex(c.accent)}44`
                })
            }

            return el('div', { ...base, ...style }, parent)
        }

        /**
         * Studio kinetic typography: masked line-by-line or word-by-word reveals
         * with mixed sizes, flush-left or centered alignment, and sharp motion
         * physics. Replaces generic stacked slide titles.
         */
        kinetic (lines, { at = 0, every = 0.14, size = 124, reveal = 'mask', align = this.align, gap = 10, sound = false } = {}) {
            const u = this.unit
            const items = (Array.isArray(lines) ? lines : [lines]).map(item =>
                typeof item === 'string' ? { text: item } : item
            )
            const container = el('div', {
                display: 'flex',
                flexDirection: 'column',
                alignItems: align === 'left' ? 'flex-start' : align === 'right' ? 'flex-end' : 'center',
                gap: `${gap * u}px`,
                width: '100%'
            }, this.stage)

            items.forEach((item, idx) => {
                const lineSize = item.size ?? size
                const lineAt = item.at ?? (at + idx * every)
                const lineReveal = item.reveal ?? reveal
                const mask = el('div', {
                    overflow: lineReveal === 'mask' ? 'hidden' : 'visible',
                    padding: `${4 * u}px 0`,
                    maxWidth: '100%'
                }, container)
                const lineEl = rich(el('div', {
                    fontFamily: item.mono ? 'JetBrains Mono, monospace' : `${this.colors.display}, sans-serif`,
                    fontWeight: String(item.weight ?? (item.mono ? 600 : 750)),
                    fontSize: `${lineSize * u}px`,
                    lineHeight: item.mono ? '1.3' : '0.98',
                    letterSpacing: item.mono ? '.12em' : '-.04em',
                    textTransform: item.mono || item.uppercase ? 'uppercase' : 'none',
                    color: item.color ? hex(this.colors[item.color] ?? item.color) : this.colors.ink,
                    textAlign: align,
                    transformOrigin: align === 'left' ? 'left bottom' : 'center bottom',
                    textWrap: 'balance'
                }, mask), item.text)
                lineEl.dataset.fit = this.video.width - 152 * u

                if (lineReveal === 'mask') {
                    this.video.animate(lineEl, [
                        { transform: 'translateY(115%) rotate(1.5deg)', opacity: 0.01 },
                        { transform: 'translateY(0%) rotate(0deg)', opacity: 1 }
                    ], this.at(lineAt), 0.52, easeExpo)
                } else if (lineReveal === 'flip') {
                    this.video.animate(lineEl, [
                        { transform: 'perspective(1200px) rotateX(-85deg) translateY(30%)', opacity: 0 },
                        { transform: 'perspective(1200px) rotateX(0deg) translateY(0)', opacity: 1 }
                    ], this.at(lineAt), 0.56, springSoft)
                } else if (lineReveal === 'snap') {
                    this.video.animate(lineEl, [
                        { transform: 'scale(1.28)', opacity: 0, filter: 'blur(6px)' },
                        { transform: 'scale(1)', opacity: 1, filter: 'blur(0px)' }
                    ], this.at(lineAt), 0.36, easeSnap)
                } else {
                    this.video.animate(lineEl, [
                        { transform: `translateY(${28 * u}px)`, opacity: 0, filter: 'blur(8px)' },
                        { transform: 'translateY(0)', opacity: 1, filter: 'blur(0px)' }
                    ], this.at(lineAt), 0.5, easeExpo)
                }

                if (sound || item.sound) {
                    this.video.sound(item.sound || 'pop', this.at(lineAt), 0.28)
                }
            })

            return this
        }

        /**
         * Full-bleed or framed AI visual / photograph with smooth Ken Burns
         * camera motion, optional cinematic scrim and optional overlaid headline.
         */
        broll (asset, { pan = 'zoom-in', scrim = 'bottom', framed = false, kicker = null, headline = null, at = 0 } = {}) {
            const v = this.video
            const u = this.unit
            const imgAsset = v.assets[asset]
            const holder = el('div', {
                position: framed ? 'relative' : 'absolute',
                inset: framed ? 'auto' : '0',
                width: framed ? '100%' : 'auto',
                height: framed ? `${(v.width > v.height ? 580 : 940) * u}px` : 'auto',
                borderRadius: framed ? `${v.profile.radius * u}px` : '0',
                overflow: 'hidden',
                zIndex: framed ? '1' : '-1',
                background: this.colors.surface
            }, framed ? this.stage : this.node)

            if (imgAsset) {
                const img = el('img', {
                    width: '100%',
                    height: '100%',
                    objectFit: 'cover',
                    display: 'block',
                    transformOrigin: 'center center'
                }, holder)
                img.src = imgAsset.url
                const motions = {
                    'zoom-in': [{ transform: 'scale(1.02)' }, { transform: 'scale(1.14)' }],
                    'zoom-out': [{ transform: 'scale(1.15)' }, { transform: 'scale(1.02)' }],
                    'pan-left': [{ transform: 'scale(1.14) translateX(4%)' }, { transform: 'scale(1.14) translateX(-4%)' }],
                    'pan-right': [{ transform: 'scale(1.14) translateX(-4%)' }, { transform: 'scale(1.14) translateX(4%)' }],
                    'pan-up': [{ transform: 'scale(1.14) translateY(4%)' }, { transform: 'scale(1.14) translateY(-4%)' }]
                }
                v.animate(img, motions[pan] ?? motions['zoom-in'], this.start, this.duration, 'linear')
            } else {
                // Procedural animated light-field backdrop when an AI visual is unavailable,
                // so a missing B-roll asset never degrades into a dead flat box.
                const mesh = el('div', {
                    position: 'absolute',
                    inset: '-18%',
                    background: `radial-gradient(52% 46% at 28% 30%, ${hex(this.colors.accent)}66, transparent 70%), radial-gradient(48% 42% at 76% 68%, ${hex(this.colors.accent2)}52, transparent 72%), linear-gradient(145deg, ${hex(this.colors.background)}, ${hex(this.colors.ink)}22)`
                }, holder)
                v.animate(mesh, [
                    { transform: 'scale(1.02) translate(-2%, -2%)' },
                    { transform: 'scale(1.12) translate(3%, 2%)' }
                ], this.start, this.duration, 'linear')
                const ring = el('div', {
                    position: 'absolute',
                    left: '50%',
                    top: '44%',
                    width: `${680 * u}px`,
                    height: `${680 * u}px`,
                    transform: 'translate(-50%, -50%)',
                    borderRadius: '50%',
                    border: `1.5px solid ${hex(this.colors.accent)}38`
                }, holder)
                v.animate(ring, [
                    { transform: 'translate(-50%, -50%) scale(0.86) rotate(0deg)', opacity: 0.3 },
                    { transform: 'translate(-50%, -50%) scale(1.1) rotate(35deg)', opacity: 0.65 }
                ], this.start, this.duration, 'linear')
            }

            if (scrim && scrim !== 'none') {
                const bg = hex(this.colors.background)
                const scrims = {
                    bottom: `linear-gradient(180deg, rgba(0,0,0,.08) 0%, rgba(0,0,0,.22) 45%, ${bg}e8 92%)`,
                    top: `linear-gradient(0deg, rgba(0,0,0,.08) 0%, rgba(0,0,0,.22) 45%, ${bg}e8 92%)`,
                    vignette: 'radial-gradient(circle at center, rgba(0,0,0,.15) 20%, rgba(0,0,0,.76) 100%)',
                    dark: 'rgba(8, 10, 15, .52)',
                    duotone: `linear-gradient(135deg, ${hex(this.colors.accent)}88, ${bg}cc)`
                }
                el('div', {
                    position: 'absolute',
                    inset: '0',
                    background: scrims[scrim] ?? scrims.bottom,
                    pointerEvents: 'none'
                }, holder)
            }

            if (kicker || headline) {
                const overlay = el('div', {
                    position: 'absolute',
                    left: `${72 * u}px`,
                    right: `${72 * u}px`,
                    bottom: `${(v.height > v.width ? 240 : 120) * u}px`,
                    zIndex: '4',
                    textAlign: this.align
                }, framed ? holder : this.node)
                if (kicker) {
                    const k = el('div', {
                        fontFamily: 'JetBrains Mono, monospace',
                        fontSize: `${22 * u}px`,
                        letterSpacing: '.14em',
                        textTransform: 'uppercase',
                        color: this.colors.accent,
                        marginBottom: `${16 * u}px`
                    }, overlay, kicker)
                    this.pop(k, at + 0.08, 16)
                }
                if (headline) {
                    const h = rich(el('div', {
                        fontFamily: `${this.colors.display}, sans-serif`,
                        fontWeight: '700',
                        fontSize: `${(v.width > v.height ? 76 : 92) * u}px`,
                        lineHeight: '1.03',
                        letterSpacing: '-.035em',
                        color: '#ffffff',
                        textShadow: '0 6px 32px rgba(0,0,0,.45)',
                        textWrap: 'balance'
                    }, overlay), headline)
                    h.dataset.fit = v.width - 144 * u
                    this.pop(h, at + 0.16, 26)
                }
            }

            return this
        }

        /**
         * 3D-framed macOS browser or iPhone product showcase with camera zoom
         * shots, animated pointer + clicks, and floating callout badges.
         */
        device (asset, { frame = 'browser', url = '', tilt = 'left', shots = [], callouts = [], caption = null, move = 0.72, at = 0.05, sound = true } = {}) {
            const v = this.video
            const u = this.unit
            const image = v.assets[asset]
            if (!image) {
                return this
            }

            const isPhone = frame === 'phone'
            const isWide = v.width > v.height
            const shellW = isPhone ? (isWide ? 410 : 620) * u : (isWide ? 1320 : 940) * u
            const shellH = isPhone ? (isWide ? 820 : 1200) * u : (isWide ? 760 : 820) * u
            const tilts = {
                left: 'perspective(1800px) rotateY(-8deg) rotateX(4deg)',
                right: 'perspective(1800px) rotateY(8deg) rotateX(4deg)',
                up: 'perspective(1800px) rotateX(8deg)',
                flat: 'perspective(1800px) rotateX(0deg) rotateY(0deg)'
            }
            const endTilts = {
                left: 'perspective(1800px) rotateY(-3deg) rotateX(1deg)',
                right: 'perspective(1800px) rotateY(3deg) rotateX(1deg)',
                up: 'perspective(1800px) rotateX(2deg)',
                flat: 'perspective(1800px) rotateX(0deg) rotateY(0deg)'
            }

            const wrap = el('div', {
                position: 'relative',
                width: `${shellW}px`,
                height: `${shellH}px`,
                borderRadius: `${(isPhone ? 52 : 24) * u}px`,
                background: '#0e1118',
                border: `${(isPhone ? 10 : 2) * u}px solid ${hex(this.colors.ink)}28`,
                boxShadow: `0 ${50 * u}px ${130 * u}px -${30 * u}px rgba(0,0,0,.65), 0 0 ${70 * u}px -${25 * u}px ${hex(this.colors.accent)}55`,
                overflow: 'hidden',
                display: 'flex',
                flexDirection: 'column',
                flexShrink: '0'
            }, this.stage)

            v.animate(wrap, [
                { opacity: 0, transform: `${tilts[tilt] ?? tilts.left} translateY(${70 * u}px) scale(.92)` },
                { offset: 0.22, opacity: 1, transform: `${tilts[tilt] ?? tilts.left} translateY(0) scale(1)`, easing: 'linear' },
                { opacity: 1, transform: `${endTilts[tilt] ?? endTilts.left} translateY(0) scale(1.015)` }
            ], this.at(at), Math.max(0.8, this.duration - at), easeExpo)

            if (!isPhone) {
                const topbar = el('div', {
                    height: `${44 * u}px`,
                    background: '#161a24',
                    borderBottom: '1px solid rgba(255,255,255,.08)',
                    display: 'flex',
                    alignItems: 'center',
                    padding: `0 ${18 * u}px`,
                    gap: `${9 * u}px`,
                    flexShrink: '0'
                }, wrap)
                ;['#ff5f57', '#febc2e', '#28c840'].forEach((dot) => {
                    el('span', { width: `${12 * u}px`, height: `${12 * u}px`, borderRadius: '99px', background: dot, opacity: '0.88' }, topbar)
                })
                if (url) {
                    el('div', {
                        marginLeft: `${18 * u}px`,
                        padding: `${4 * u}px ${16 * u}px`,
                        borderRadius: `${8 * u}px`,
                        background: 'rgba(255,255,255,.06)',
                        color: 'rgba(255,255,255,.58)',
                        fontFamily: 'JetBrains Mono, monospace',
                        fontSize: `${15 * u}px`
                    }, topbar, String(url).replace(/^https?:\/\//, '').replace(/\/$/, ''))
                }
            } else {
                // Phone dynamic island notch.
                el('div', {
                    position: 'absolute',
                    top: `${16 * u}px`,
                    left: '50%',
                    transform: 'translateX(-50%)',
                    width: `${110 * u}px`,
                    height: `${26 * u}px`,
                    borderRadius: '99px',
                    background: '#000',
                    zIndex: '10'
                }, wrap)
            }

            const viewport = el('div', { position: 'relative', flex: '1', overflow: 'hidden', background: '#0b0e14' }, wrap)
            const vw = shellW - (isPhone ? 20 * u : 4 * u)
            const vh = shellH - (isPhone ? 20 * u : 48 * u)
            const iw = image.width
            const ih = image.height

            const cameraFor = ({ view = [0, 0, 1, 1] }) => {
                const x = Number.isFinite(Number(view?.[0])) ? Number(view[0]) : 0
                const y = Number.isFinite(Number(view?.[1])) ? Number(view[1]) : 0
                const w = Math.max(0.08, Number.isFinite(Number(view?.[2])) ? Number(view[2]) : 1)
                const h = Math.max(0.08, Number.isFinite(Number(view?.[3])) ? Number(view[3]) : 1)
                const scale = Math.min(4, Math.max(vw / (w * iw), vh / (h * ih)))
                return {
                    scale,
                    tx: vw / 2 - (x + w / 2) * iw * scale,
                    ty: vh / 2 - (y + h / 2) * ih * scale
                }
            }

            const img = el('img', {
                position: 'absolute',
                left: '0',
                top: '0',
                width: `${iw}px`,
                height: `${ih}px`,
                transformOrigin: '0 0'
            }, viewport)
            img.src = image.url

            const safeMove = Math.max(0.1, Number.isFinite(Number(move)) ? Number(move) : 0.72)
            const effectiveShots = shots.length ? [...shots].sort((a, b) => (Number(a.at) || 0) - (Number(b.at) || 0)) : [{ at: 0, view: [0, 0, 1, 1] }]
            const cameras = effectiveShots.map(cameraFor)
            const total = Math.max(0.2, this.duration)
            const frames = []
            let lastOffset = 0
            effectiveShots.forEach((shot, i) => {
                const t = Math.max(0, Number(shot.at) || 0)
                const cam = cameras[i]
                const transform = `translate(${cam.tx}px, ${cam.ty}px) scale(${cam.scale})`
                if (i === 0) {
                    frames.push({ offset: 0, transform, easing: easeInOut })
                } else {
                    const startOff = Math.max(lastOffset, Math.min(0.99, t / total))
                    const endOff = Math.max(startOff, Math.min(1, (t + safeMove) / total))
                    frames.push({ offset: startOff, transform: frames[frames.length - 1].transform, easing: easeInOut })
                    frames.push({ offset: endOff, transform, easing: easeInOut })
                    lastOffset = endOff
                }
            })
            frames.push({ offset: 1, transform: frames[frames.length - 1].transform })
            v.animate(img, frames, this.start, total, 'linear')

            // Floating callout pills over the device viewport.
            callouts.forEach((co, idx) => {
                const pill = el('div', {
                    position: 'absolute',
                    left: `${Math.max(8, Math.min(72, (co.x ?? 0.5) * 100))}%`,
                    top: `${Math.max(10, Math.min(82, (co.y ?? 0.5) * 100))}%`,
                    transform: 'translate(-50%, -50%)',
                    padding: `${12 * u}px ${22 * u}px`,
                    borderRadius: '999px',
                    background: this.colors.accent,
                    color: this.colors.onAccent ?? this.colors.background,
                    fontFamily: `${this.colors.display}, sans-serif`,
                    fontWeight: '700',
                    fontSize: `${24 * u}px`,
                    whiteSpace: 'nowrap',
                    boxShadow: `0 ${14 * u}px ${32 * u}px rgba(0,0,0,.45)`,
                    zIndex: '8'
                }, viewport, co.text)
                this.pop(pill, co.at ?? (0.5 + idx * 0.4), 18)
                if (sound) {
                    v.sound('pop', this.at(co.at ?? (0.5 + idx * 0.4)), 0.25)
                }
            })

            // Animated cursor clicks inside the viewport.
            const clicks = effectiveShots.map((shot, i) => ({ shot, cam: cameras[i] })).filter(({ shot }) => shot.cursor)
            if (clicks.length) {
                const cursor = el('div', { position: 'absolute', left: '0', top: '0', zIndex: '9' }, viewport)
                cursor.innerHTML = `<svg width="${44 * u}" height="${44 * u}" viewBox="0 0 24 24" style="filter: drop-shadow(0 4px 10px rgba(0,0,0,.6))"><path d="M3 2l7 19 2.6-8.1L21 10z" fill="#fff" stroke="#0b1018" stroke-width="1.4" stroke-linejoin="round"/></svg>`
                const path = []
                let lastCursorOff = 0
                clicks.forEach(({ shot, cam }, i) => {
                    const x = cam.tx + shot.cursor[0] * iw * cam.scale
                    const y = cam.ty + shot.cursor[1] * ih * cam.scale
                    const arrive = (Number(shot.at) || 0) + safeMove + 0.3
                    const preOff = Math.max(lastCursorOff, Math.min(0.98, Math.max(0, (arrive - 0.5) / total)))
                    const arrOff = Math.max(preOff, Math.min(1, arrive / total))
                    if (i === 0) {
                        path.push({ offset: 0, transform: `translate(${x + 180 * u}px, ${y + 200 * u}px)`, opacity: 0 })
                        path.push({ offset: preOff, transform: `translate(${x + 180 * u}px, ${y + 200 * u}px)`, opacity: 0, easing: ease })
                    } else {
                        path.push({ offset: preOff, transform: path[path.length - 1].transform, opacity: 1, easing: ease })
                    }
                    path.push({ offset: arrOff, transform: `translate(${x}px, ${y}px)`, opacity: 1 })
                    lastCursorOff = arrOff
                    if (shot.click) {
                        const ripple = el('div', { position: 'absolute', left: `${x - 36 * u}px`, top: `${y - 36 * u}px`, width: `${72 * u}px`, height: `${72 * u}px`, borderRadius: '99px', border: `${4 * u}px solid ${this.colors.accent}`, zIndex: '8' }, viewport)
                        v.animate(ripple, [{ opacity: 0, transform: 'scale(.3)' }, { offset: 0.01, opacity: 1, transform: 'scale(.3)' }, { opacity: 0, transform: 'scale(1.4)' }], this.at(arrive + 0.12), 0.48)
                        if (sound) {
                            v.sound('click', this.at(arrive + 0.12), 0.55)
                        }
                    }
                })
                path.push({ offset: 1, transform: path[path.length - 1].transform, opacity: 1 })
                v.animate(cursor, path, this.start, total, 'linear')
            }

            if (caption) {
                const cap = rich(el('div', {
                    fontFamily: `${this.colors.display}, sans-serif`,
                    fontWeight: '650',
                    fontSize: `${(isWide ? 44 : 52) * u}px`,
                    lineHeight: '1.14',
                    letterSpacing: '-.03em',
                    maxWidth: `${920 * u}px`,
                    textWrap: 'balance'
                }, this.stage), caption)
                this.pop(cap, at + 0.25, 22)
            }

            return this
        }

        /**
         * True split-screen canvas (vertical or horizontal). Each half can show
         * a contrasting colour field, bold typography, a giant stat, or a photo.
         */
        split (first, second, { direction = null, ratio = 0.5, at = 0 } = {}) {
            const v = this.video
            const u = this.unit
            const dir = direction ?? (v.width > v.height ? 'horizontal' : 'vertical')
            const isRow = dir === 'horizontal'
            const container = el('div', {
                position: 'absolute',
                inset: '0',
                display: 'flex',
                flexDirection: isRow ? 'row' : 'column',
                zIndex: '2'
            }, this.node)
            container.dataset.split = 'true'

            const renderHalf = (cfg, frac, idx) => {
                const bg = cfg.background ? hex(v.colors[cfg.background] ?? cfg.background) : (idx === 0 ? this.colors.background : this.colors.accent)
                const ink = cfg.ink ? hex(v.colors[cfg.ink] ?? cfg.ink) : [v.colors.ink, v.colors.background, '#ffffff', '#111111'].map(hex).find(col => contrast(col, bg) >= 4.5) ?? '#ffffff'
                // Keep top-right editorial folio readable against whichever half occupies top-right.
                if ((isRow && idx === 1) || (!isRow && idx === 0)) {
                    this.folioInk = ink
                }
                const panel = el('div', {
                    position: 'relative',
                    flex: `0 0 ${frac * 100}%`,
                    background: bg,
                    color: ink,
                    overflow: 'hidden',
                    display: 'flex',
                    flexDirection: 'column',
                    justifyContent: 'center',
                    alignItems: cfg.align === 'center' ? 'center' : 'flex-start',
                    textAlign: cfg.align === 'center' ? 'center' : 'left',
                    padding: `${68 * u}px ${64 * u}px`,
                    gap: `${20 * u}px`
                }, container)

                v.animate(panel, [
                    { transform: isRow ? `translateX(${idx === 0 ? '-100%' : '100%'})` : `translateY(${idx === 0 ? '-100%' : '100%'})` },
                    { transform: 'translate(0, 0)' }
                ], this.at(at + idx * 0.1), 0.52, easeExpo)

                if (cfg.asset && v.assets[cfg.asset]) {
                    const img = el('img', {
                        position: 'absolute',
                        inset: '0',
                        width: '100%',
                        height: '100%',
                        objectFit: 'cover'
                    }, panel)
                    img.src = v.assets[cfg.asset].url
                    v.animate(img, [{ transform: 'scale(1.02)' }, { transform: 'scale(1.12)' }], this.start, this.duration, 'linear')
                    if (cfg.title || cfg.kicker || cfg.stat) {
                        el('div', { position: 'absolute', inset: '0', background: 'linear-gradient(180deg, rgba(0,0,0,.18), rgba(0,0,0,.72))' }, panel)
                    }
                } else if (cfg.asset) {
                    // Procedural architectural light backdrop when a split visual is unavailable.
                    const mesh = el('div', {
                        position: 'absolute',
                        inset: '-15%',
                        background: `radial-gradient(56% 50% at 35% 35%, ${hex(this.colors.accent)}66, transparent 70%), linear-gradient(135deg, ${bg}, ${hex(this.colors.accent2)}44)`
                    }, panel)
                    v.animate(mesh, [{ transform: 'scale(1.02)' }, { transform: 'scale(1.14)' }], this.start, this.duration, 'linear')
                }
                const content = el('div', { position: 'relative', zIndex: '2', width: '100%' }, panel)
                if (cfg.kicker) {
                    el('div', {
                        fontFamily: 'JetBrains Mono, monospace',
                        fontSize: `${21 * u}px`,
                        letterSpacing: '.14em',
                        textTransform: 'uppercase',
                        opacity: '0.78',
                        marginBottom: `${12 * u}px`
                    }, content, cfg.kicker)
                }
                if (cfg.stat) {
                    const st = el('div', {
                        fontFamily: `${this.colors.display}, sans-serif`,
                        fontWeight: '800',
                        fontSize: `${128 * u}px`,
                        lineHeight: '0.96',
                        letterSpacing: '-.04em',
                        marginBottom: `${12 * u}px`
                    }, content, cfg.stat)
                    st.dataset.fit = (isRow ? v.width * frac : v.width) - 128 * u
                }
                if (cfg.title) {
                    const h = rich(el('div', {
                        fontFamily: `${this.colors.display}, sans-serif`,
                        fontWeight: '700',
                        fontSize: `${(cfg.size ?? (isRow ? 68 : 78)) * u}px`,
                        lineHeight: '1.04',
                        letterSpacing: '-.035em',
                        textWrap: 'balance'
                    }, content), cfg.title)
                    h.dataset.fit = (isRow ? v.width * frac : v.width) - 128 * u
                }
                if (cfg.text) {
                    rich(el('div', {
                        fontSize: `${32 * u}px`,
                        lineHeight: '1.4',
                        opacity: '0.82',
                        marginTop: `${14 * u}px`
                    }, content), cfg.text)
                }
            }

            renderHalf(first ?? {}, ratio, 0)
            renderHalf(second ?? {}, 1 - ratio, 1)

            // Crisp animated divider bar.
            const divider = el('div', {
                position: 'absolute',
                left: isRow ? `${ratio * 100}%` : '0',
                top: isRow ? '0' : `${ratio * 100}%`,
                width: isRow ? `${4 * u}px` : '100%',
                height: isRow ? '100%' : `${4 * u}px`,
                background: this.colors.ink,
                zIndex: '4',
                transform: isRow ? 'translateX(-50%)' : 'translateY(-50%)'
            }, container)
            v.animate(divider, [
                { transform: isRow ? 'translateX(-50%) scaleY(0)' : 'translateY(-50%) scaleX(0)' },
                { transform: isRow ? 'translateX(-50%) scaleY(1)' : 'translateY(-50%) scaleX(1)' }
            ], this.at(at + 0.16), 0.42, easeExpo)

            return this
        }

        /**
         * High-converting Before / After comparison: either animated cards with
         * strikethrough + spring winner, or a live sliding reveal curtain.
         */
        compare ({ before = {}, after = {}, at = 0.1, style = 'cards', sound = true } = {}) {
            const v = this.video
            const u = this.unit
            const isWide = v.width > v.height

            if (style === 'slider') {
                const box = el('div', {
                    position: 'relative',
                    width: '100%',
                    height: `${(isWide ? 620 : 880) * u}px`,
                    borderRadius: `${v.profile.radius * u}px`,
                    overflow: 'hidden',
                    border: `2px solid ${hex(this.colors.ink)}22`
                }, this.stage)

                const makeLayer = (cfg, isAfter) => {
                    const bg = isAfter ? hex(this.colors.accent) : hex(this.colors.background)
                    const tint = isAfter ? bg : `linear-gradient(180deg, ${hex(this.colors.ink)}14, ${hex(this.colors.ink)}0a), ${bg}`
                    const ink = isAfter
                        ? ([this.colors.background, this.colors.ink, '#111111', '#ffffff'].map(hex).find(col => contrast(col, bg) >= 4.5) ?? '#ffffff')
                        : this.colors.ink
                    const layer = el('div', {
                        position: 'absolute',
                        inset: '0',
                        background: tint,
                        color: ink,
                        display: 'flex',
                        flexDirection: 'column',
                        justifyContent: 'center',
                        alignItems: 'center',
                        textAlign: 'center',
                        padding: `${60 * u}px`,
                        gap: `${20 * u}px`
                    }, box)
                    if (cfg.label) {
                        el('div', { fontFamily: 'JetBrains Mono, monospace', fontSize: `${24 * u}px`, letterSpacing: '.14em', textTransform: 'uppercase', opacity: '0.78' }, layer, cfg.label)
                    }
                    if (cfg.title) {
                        rich(el('div', { fontFamily: `${this.colors.display}, sans-serif`, fontWeight: '750', fontSize: `${72 * u}px`, lineHeight: '1.05', letterSpacing: '-.035em', textWrap: 'balance' }, layer), cfg.title)
                    }
                    if (cfg.text) {
                        rich(el('div', { fontSize: `${34 * u}px`, lineHeight: '1.4', opacity: '0.84', maxWidth: `${760 * u}px` }, layer), cfg.text)
                    }
                    return layer
                }

                makeLayer(before, false)
                const afterLayer = makeLayer(after, true)
                const sweepStart = this.at(at + 0.75)
                const sweepDur = Math.min(1.1, Math.max(0.65, this.duration * 0.36))
                v.animate(afterLayer, [
                    { clipPath: 'inset(0 100% 0 0)' },
                    { clipPath: 'inset(0 0% 0 0)' }
                ], sweepStart, sweepDur, easeInOut)

                const bar = el('div', {
                    position: 'absolute',
                    top: '0',
                    bottom: '0',
                    left: '0',
                    width: `${6 * u}px`,
                    background: '#ffffff',
                    boxShadow: '0 0 28px rgba(255,255,255,.85)',
                    zIndex: '5'
                }, box)
                v.animate(bar, [{ left: '0%' }, { left: '100%' }], sweepStart, sweepDur, easeInOut)
                if (sound) {
                    v.sound('whoosh', sweepStart, 0.35)
                }

                return this
            }

            const row = el('div', {
                display: 'flex',
                flexDirection: isWide ? 'row' : 'column',
                gap: `${26 * u}px`,
                width: '100%'
            }, this.stage)

            const oldCard = this.card({ flex: '1', padding: `${38 * u}px`, textAlign: 'left', position: 'relative' }, row)
            el('div', { fontFamily: 'JetBrains Mono, monospace', fontSize: `${20 * u}px`, letterSpacing: '.12em', textTransform: 'uppercase', color: this.colors.muted, marginBottom: `${12 * u}px` }, oldCard, before.label ?? 'BEFORE')
            const oldTitle = rich(el('div', { fontFamily: `${this.colors.display}, sans-serif`, fontWeight: '700', fontSize: `${48 * u}px`, lineHeight: '1.12' }, oldCard), before.title ?? '')
            if (before.text) {
                rich(el('div', { fontSize: `${30 * u}px`, lineHeight: '1.4', color: this.colors.muted, marginTop: `${12 * u}px` }, oldCard), before.text)
            }
            this.pop(oldCard, at, 30)

            // Dim the old way gently (keeping it legible) and strike it through clearly.
            const revealAt = at + 0.65
            v.animate(oldCard, [{ opacity: 1 }, { opacity: 0.64 }], this.at(revealAt), 0.35, ease, 'forwards')
            v.animate(oldTitle, [{ textDecorationColor: 'transparent' }, { textDecorationLine: 'line-through', textDecorationThickness: `${4 * u}px`, textDecorationColor: this.colors.accent }], this.at(revealAt), 0.25, ease, 'forwards')

            const newCard = this.card({
                flex: '1',
                padding: `${38 * u}px`,
                textAlign: 'left',
                border: `${2.5 * u}px solid ${this.colors.accent}`,
                background: `${hex(this.colors.accent)}18`
            }, row)
            el('div', { fontFamily: 'JetBrains Mono, monospace', fontSize: `${20 * u}px`, letterSpacing: '.12em', textTransform: 'uppercase', color: this.colors.accent, marginBottom: `${12 * u}px` }, newCard, after.label ?? 'AFTER')
            rich(el('div', { fontFamily: `${this.colors.display}, sans-serif`, fontWeight: '750', fontSize: `${50 * u}px`, lineHeight: '1.12' }, newCard), after.title ?? '')
            if (after.text) {
                rich(el('div', { fontSize: `${30 * u}px`, lineHeight: '1.4', color: this.colors.ink, opacity: '0.88', marginTop: `${12 * u}px` }, newCard), after.text)
            }
            this.pop(newCard, revealAt, 44)
            if (sound) {
                v.sound('hit', this.at(revealAt), 0.32)
            }

            return this
        }

        /** Modern asymmetric Bento grid (2 to 4 tiles, optional wide hero tile). */
        bento (tiles, { at = 0.15, every = 0.14, sound = true } = {}) {
            const u = this.unit
            const grid = el('div', {
                display: 'grid',
                gridTemplateColumns: 'repeat(2, minmax(0, 1fr))',
                gap: `${22 * u}px`,
                width: '100%'
            }, this.stage)

            tiles.forEach((tile, i) => {
                const isAccent = Boolean(tile.accent)
                const bg = isAccent ? hex(this.colors.accent) : null
                const fg = isAccent ? (this.colors.onAccent ?? this.colors.background) : this.colors.ink
                const card = this.card({
                    gridColumn: tile.span === 2 ? '1 / -1' : 'auto',
                    padding: `${32 * u}px`,
                    textAlign: 'left',
                    display: 'flex',
                    flexDirection: 'column',
                    justifyContent: 'space-between',
                    gap: `${12 * u}px`,
                    ...(isAccent ? { background: bg, color: fg, borderColor: bg } : {})
                }, grid)

                if (tile.kicker) {
                    el('div', {
                        fontFamily: 'JetBrains Mono, monospace',
                        fontSize: `${19 * u}px`,
                        letterSpacing: '.12em',
                        textTransform: 'uppercase',
                        color: isAccent ? fg : this.colors.accent,
                        opacity: isAccent ? '0.8' : '1'
                    }, card, tile.kicker)
                }
                if (tile.value) {
                    el('div', {
                        fontFamily: `${this.colors.display}, sans-serif`,
                        fontWeight: '800',
                        fontSize: `${(tile.span === 2 ? 84 : 68) * u}px`,
                        lineHeight: '1',
                        letterSpacing: '-.04em',
                        fontVariantNumeric: 'tabular-nums'
                    }, card, tile.value)
                }
                if (tile.title) {
                    rich(el('div', {
                        fontFamily: `${this.colors.display}, sans-serif`,
                        fontWeight: '700',
                        fontSize: `${36 * u}px`,
                        lineHeight: '1.15'
                    }, card), tile.title)
                }
                if (tile.text) {
                    rich(el('div', {
                        fontSize: `${26 * u}px`,
                        lineHeight: '1.38',
                        color: isAccent ? fg : this.colors.muted,
                        opacity: isAccent ? '0.86' : '1'
                    }, card), tile.text)
                }
                this.pop(card, at + i * every, 34)
                if (sound) {
                    this.video.sound('pop', this.at(at + i * every), 0.2)
                }
            })

            return this
        }

        /** Realistic animated chat thread with typing indicator before replies. */
        chat (messages, { at = 0.15, every = 0.72, sound = true } = {}) {
            const u = this.unit
            const thread = el('div', {
                display: 'flex',
                flexDirection: 'column',
                gap: `${20 * u}px`,
                width: '100%',
                maxWidth: `${880 * u}px`
            }, this.stage)

            messages.forEach((msg, i) => {
                const isMe = msg.from === 'me' || msg.from === 'right'
                const msgAt = msg.at ?? (at + i * every)
                const row = el('div', {
                    display: 'flex',
                    flexDirection: 'column',
                    alignItems: isMe ? 'flex-end' : 'flex-start',
                    gap: `${6 * u}px`
                }, thread)
                if (msg.name) {
                    el('div', {
                        fontFamily: 'JetBrains Mono, monospace',
                        fontSize: `${18 * u}px`,
                        color: this.colors.muted,
                        padding: `0 ${10 * u}px`
                    }, row, msg.name)
                }
                const bubbleBg = isMe ? hex(this.colors.accent) : `${hex(this.colors.ink)}14`
                const bubbleColor = isMe ? (this.colors.onAccent ?? this.colors.background) : this.colors.ink
                const bubble = el('div', {
                    maxWidth: '82%',
                    padding: `${22 * u}px ${28 * u}px`,
                    borderRadius: `${26 * u}px`,
                    borderBottomRightRadius: isMe ? `${8 * u}px` : `${26 * u}px`,
                    borderBottomLeftRadius: isMe ? `${26 * u}px` : `${8 * u}px`,
                    background: bubbleBg,
                    color: bubbleColor,
                    fontSize: `${34 * u}px`,
                    lineHeight: '1.34',
                    textAlign: 'left',
                    border: isMe ? 'none' : `1px solid ${hex(this.colors.ink)}1a`,
                    boxShadow: `0 ${12 * u}px ${30 * u}px -${12 * u}px rgba(0,0,0,.3)`
                }, row)
                rich(bubble, msg.text)
                if (isMe) {
                    bubble.querySelectorAll('.grad').forEach((g) => {
                        Object.assign(g.style, {
                            background: 'transparent',
                            color: bubbleColor,
                            fontWeight: '800',
                            padding: '0',
                            textDecoration: `underline ${bubbleColor} 2px`,
                            textUnderlineOffset: '4px'
                        })
                    })
                }

                this.video.animate(row, [
                    { opacity: 0, transform: `translateY(${24 * u}px) scale(.92)` },
                    { opacity: 1, transform: 'translateY(0) scale(1)' }
                ], this.at(msgAt), 0.45, springPop)
                if (sound) {
                    this.video.sound(isMe ? 'pop' : 'notify', this.at(msgAt), 0.3)
                }
            })

            return this
        }

        /** Stacked modern OS notification banners sliding in with spring bounce. */
        notifications (items, { at = 0.15, every = 0.48, sound = true } = {}) {
            const u = this.unit
            const stack = el('div', {
                display: 'flex',
                flexDirection: 'column',
                gap: `${18 * u}px`,
                width: '100%',
                maxWidth: `${880 * u}px`
            }, this.stage)

            items.forEach((item, i) => {
                const itemAt = item.at ?? (at + i * every)
                const banner = this.card({
                    display: 'flex',
                    alignItems: 'center',
                    gap: `${22 * u}px`,
                    padding: `${24 * u}px ${28 * u}px`,
                    textAlign: 'left'
                }, stack)
                el('div', {
                    width: `${56 * u}px`,
                    height: `${56 * u}px`,
                    borderRadius: `${16 * u}px`,
                    background: this.colors.accent,
                    color: this.colors.onAccent ?? this.colors.background,
                    display: 'flex',
                    alignItems: 'center',
                    justifyContent: 'center',
                    fontFamily: `${this.colors.display}, sans-serif`,
                    fontWeight: '800',
                    fontSize: `${26 * u}px`,
                    flexShrink: '0'
                }, banner, (item.badge ?? item.app ?? '●').slice(0, 2).toUpperCase())

                const body = el('div', { flex: '1', minWidth: '0' }, banner)
                const top = el('div', { display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: `${12 * u}px`, marginBottom: `${4 * u}px` }, body)
                el('div', { fontFamily: `${this.colors.display}, sans-serif`, fontWeight: '700', fontSize: `${30 * u}px` }, top, item.title ?? item.app ?? '')
                if (item.time) {
                    el('span', { fontFamily: 'JetBrains Mono, monospace', fontSize: `${18 * u}px`, color: this.colors.muted }, top, item.time)
                }
                if (item.text) {
                    rich(el('div', { fontSize: `${26 * u}px`, lineHeight: '1.32', color: this.colors.muted }, body), item.text)
                }

                this.video.animate(banner, [
                    { opacity: 0, transform: `translateY(${-42 * u}px) scale(.94)` },
                    { opacity: 1, transform: 'translateY(0) scale(1)' }
                ], this.at(itemAt), 0.52, springPop)
                if (sound) {
                    this.video.sound('notify', this.at(itemAt), 0.32)
                }
            })

            return this
        }

        /** Animated SVG line or bar chart for data storytelling. */
        chart ({ type = 'line', title = '', value = '', delta = '', data = [24, 38, 35, 58, 72, 94], labels = [], at = 0.15, duration = 1.2, sound = true } = {}) {
            const v = this.video
            const u = this.unit
            const card = this.card({ width: '100%', padding: `${36 * u}px`, textAlign: 'left' }, this.stage)
            this.pop(card, at, 30)

            if (title || value || delta) {
                const header = el('div', { display: 'flex', justifyContent: 'space-between', alignItems: 'flex-end', gap: `${20 * u}px`, marginBottom: `${28 * u}px` }, card)
                const left = el('div', {}, header)
                if (title) {
                    el('div', { fontFamily: 'JetBrains Mono, monospace', fontSize: `${21 * u}px`, letterSpacing: '.1em', textTransform: 'uppercase', color: this.colors.muted, marginBottom: `${8 * u}px` }, left, title)
                }
                if (value) {
                    el('div', { fontFamily: `${this.colors.display}, sans-serif`, fontWeight: '800', fontSize: `${72 * u}px`, lineHeight: '1', letterSpacing: '-.04em', fontVariantNumeric: 'tabular-nums' }, left, value)
                }
                if (delta) {
                    el('div', {
                        padding: `${8 * u}px ${18 * u}px`,
                        borderRadius: '999px',
                        background: `${hex(this.colors.accent)}24`,
                        color: this.colors.accent,
                        fontFamily: 'JetBrains Mono, monospace',
                        fontWeight: '700',
                        fontSize: `${24 * u}px`
                    }, header, delta)
                }
            }

            const pts = Array.isArray(data) && data.length >= 2 ? data.map(Number) : [20, 45, 65, 90]
            const max = Math.max(...pts, 1)
            const min = type === 'bar' ? 0 : Math.min(...pts) * 0.85
            const range = Math.max(1, max - min)
            const W = 800
            const H = 300
            const ns = 'http://www.w3.org/2000/svg'
            const svg = document.createElementNS(ns, 'svg')
            svg.setAttribute('viewBox', `0 0 ${W} ${H + 34}`)
            Object.assign(svg.style, { width: '100%', height: `${340 * u}px`, overflow: 'visible', display: 'block' })
            card.appendChild(svg)

            // Faint horizontal gridlines.
            for (let g = 0; g <= 3; g++) {
                const line = document.createElementNS(ns, 'line')
                const y = (H / 3) * g
                line.setAttribute('x1', '0')
                line.setAttribute('x2', String(W))
                line.setAttribute('y1', String(y))
                line.setAttribute('y2', String(y))
                line.setAttribute('stroke', `${hex(this.colors.ink)}16`)
                line.setAttribute('stroke-width', '1.5')
                svg.appendChild(line)
            }

            if (type === 'bar') {
                const gap = 22
                const barW = (W - gap * (pts.length - 1)) / pts.length
                pts.forEach((val, i) => {
                    const h = Math.max(10, ((val - min) / range) * (H - 18))
                    const x = i * (barW + gap)
                    const rect = document.createElementNS(ns, 'rect')
                    rect.setAttribute('x', String(x))
                    rect.setAttribute('y', String(H - h))
                    rect.setAttribute('width', String(barW))
                    rect.setAttribute('height', String(h))
                    rect.setAttribute('rx', String(Math.min(12, v.profile.radius)))
                    rect.setAttribute('fill', i === pts.length - 1 ? hex(this.colors.accent) : `${hex(this.colors.ink)}38`)
                    rect.style.transformOrigin = `${x + barW / 2}px ${H}px`
                    svg.appendChild(rect)
                    v.animate(rect, [{ transform: 'scaleY(0)' }, { transform: 'scaleY(1)' }], this.at(at + 0.15 + i * 0.08), 0.55, springPop)
                    if (labels[i]) {
                        const txt = document.createElementNS(ns, 'text')
                        txt.setAttribute('x', String(x + barW / 2))
                        txt.setAttribute('y', String(H + 26))
                        txt.setAttribute('text-anchor', 'middle')
                        txt.setAttribute('fill', hex(this.colors.muted))
                        txt.setAttribute('font-family', 'JetBrains Mono, monospace')
                        txt.setAttribute('font-size', '18')
                        txt.textContent = String(labels[i])
                        svg.appendChild(txt)
                    }
                })
            } else {
                const coords = pts.map((val, i) => [
                    (i / (pts.length - 1)) * W,
                    H - ((val - min) / range) * (H - 24) - 12
                ])
                const d = coords.map(([x, y], i) => `${i === 0 ? 'M' : 'L'}${x.toFixed(1)},${y.toFixed(1)}`).join(' ')
                const areaD = `${d} L${W},${H} L0,${H} Z`
                const gradId = `cg-${Math.random().toString(36).slice(2, 8)}`
                const defs = document.createElementNS(ns, 'defs')
                defs.innerHTML = `<linearGradient id="${gradId}" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="${hex(this.colors.accent)}" stop-opacity="0.34"/><stop offset="100%" stop-color="${hex(this.colors.accent)}" stop-opacity="0"/></linearGradient>`
                svg.appendChild(defs)

                const area = document.createElementNS(ns, 'path')
                area.setAttribute('d', areaD)
                area.setAttribute('fill', `url(#${gradId})`)
                svg.appendChild(area)
                v.animate(area, [{ clipPath: 'inset(0 100% 0 0)' }, { clipPath: 'inset(0 0% 0 0)' }], this.at(at + 0.15), duration, easeExpo)

                const path = document.createElementNS(ns, 'path')
                path.setAttribute('d', d)
                path.setAttribute('fill', 'none')
                path.setAttribute('stroke', hex(this.colors.accent))
                path.setAttribute('stroke-width', '7')
                path.setAttribute('stroke-linecap', 'round')
                path.setAttribute('stroke-linejoin', 'round')
                path.setAttribute('pathLength', '1')
                path.setAttribute('stroke-dasharray', '1')
                svg.appendChild(path)
                v.animate(path, [{ strokeDashoffset: 1 }, { strokeDashoffset: 0 }], this.at(at + 0.15), duration, easeExpo)

                const last = coords[coords.length - 1]
                const dot = document.createElementNS(ns, 'circle')
                dot.setAttribute('cx', String(last[0]))
                dot.setAttribute('cy', String(last[1]))
                dot.setAttribute('r', '10')
                dot.setAttribute('fill', hex(this.colors.accent))
                dot.setAttribute('stroke', hex(this.colors.background))
                dot.setAttribute('stroke-width', '4')
                svg.appendChild(dot)
                v.animate(dot, [{ opacity: 0, transform: 'scale(0)' }, { opacity: 1, transform: 'scale(1)' }], this.at(at + 0.15 + duration * 0.85), 0.35, springPop)
            }

            if (sound) {
                v.sound('tick', this.at(at + 0.2), 0.25)
            }

            return this
        }

        /** Editorial pull-quote with oversized display quotation mark. */
        quote ({ text = '', author = '', role = '', at = 0.1 } = {}) {
            const u = this.unit
            const box = el('div', {
                width: '100%',
                textAlign: this.align,
                display: 'flex',
                flexDirection: 'column',
                alignItems: this.align === 'left' ? 'flex-start' : 'center',
                gap: `${24 * u}px`
            }, this.stage)

            const mark = el('div', {
                fontFamily: `${this.colors.display}, serif`,
                fontSize: `${150 * u}px`,
                lineHeight: '0.55',
                color: this.colors.accent,
                opacity: '0.85'
            }, box, '“')
            this.pop(mark, at, 20)

            const body = rich(el('blockquote', {
                margin: '0',
                fontFamily: `${this.colors.display}, serif`,
                fontWeight: '600',
                fontSize: `${(this.video.width > this.video.height ? 76 : 66) * u}px`,
                lineHeight: '1.14',
                letterSpacing: '-.025em',
                maxWidth: `${(this.video.width > this.video.height ? 1380 : 900) * u}px`,
                textWrap: 'balance'
            }, box), text)
            this.pop(body, at + 0.12, 28)

            if (author || role) {
                const attr = el('div', {
                    display: 'flex',
                    alignItems: 'center',
                    gap: `${16 * u}px`,
                    marginTop: `${8 * u}px`
                }, box)
                el('span', { width: `${42 * u}px`, height: `${2 * u}px`, background: this.colors.accent }, attr)
                el('div', {
                    fontFamily: 'JetBrains Mono, monospace',
                    fontSize: `${22 * u}px`,
                    letterSpacing: '.06em',
                    color: this.colors.muted
                }, attr, [author, role].filter(Boolean).join(' · '))
                this.pop(attr, at + 0.28, 14)
            }

            return this
        }

        /** Bold rotated stamp / sticker badge that slams down with impact spring. */
        stamp (text, { x = 0.78, y = 0.2, rotate = -8, color = 'accent', size = 34, at = 0.3, sound = true } = {}) {
            const v = this.video
            const u = this.unit
            const fill = hex(v.colors[color] ?? color)
            const ink = [v.colors.background, '#111111', '#ffffff'].map(hex).find(col => contrast(col, fill) >= 4.5) ?? '#111111'
            const node = el('div', {
                position: 'absolute',
                left: `${x * v.width}px`,
                top: `${y * v.height}px`,
                transform: `translate(-50%, -50%) rotate(${rotate}deg)`,
                padding: `${14 * u}px ${28 * u}px`,
                borderRadius: v.profile.surfaceStyle === 'brutalist' ? '0px' : '999px',
                background: fill,
                color: ink,
                border: v.profile.surfaceStyle === 'brutalist' ? `${3 * u}px solid ${this.colors.ink}` : 'none',
                fontFamily: 'JetBrains Mono, monospace',
                fontWeight: '800',
                fontSize: `${size * u}px`,
                letterSpacing: '.1em',
                textTransform: 'uppercase',
                whiteSpace: 'nowrap',
                zIndex: '12',
                boxShadow: `0 ${14 * u}px ${32 * u}px rgba(0,0,0,.35)`
            }, this.node, text)

            v.animate(node, [
                { opacity: 0, transform: `translate(-50%, -50%) rotate(${rotate - 16}deg) scale(2.1)` },
                { opacity: 1, transform: `translate(-50%, -50%) rotate(${rotate}deg) scale(1)` }
            ], this.at(at), 0.42, springSnappy)
            if (sound) {
                v.sound('hit', this.at(at), 0.38)
            }

            return this
        }

        /**
         * 3-row angled kinetic poster wall of huge alternating solid/outlined
         * typographic bands scrolling in opposite directions.
         */
        ticker (rows, { at = 0, speed = 150, tilt = -6, size = 136 } = {}) {
            const v = this.video
            const u = this.unit
            const items = (Array.isArray(rows) ? rows : [rows]).slice(0, 4)
            const wrap = el('div', {
                position: 'absolute',
                inset: '-12%',
                display: 'flex',
                flexDirection: 'column',
                justifyContent: 'center',
                gap: `${18 * u}px`,
                transform: `rotate(${tilt}deg)`,
                zIndex: '1'
            }, this.node)
            wrap.dataset.layer = 'true'

            items.forEach((row, i) => {
                const text = typeof row === 'string' ? row : row.text
                const outline = typeof row === 'object' ? Boolean(row.outline) : i % 2 === 1
                const color = typeof row === 'object' && row.color
                    ? hex(v.colors[row.color] ?? row.color)
                    : (i === 1 ? hex(this.colors.accent) : hex(this.colors.ink))
                const line = el('div', {
                    whiteSpace: 'nowrap',
                    fontFamily: `${this.colors.display}, sans-serif`,
                    fontWeight: '800',
                    fontSize: `${size * u}px`,
                    lineHeight: '0.98',
                    letterSpacing: '-.04em',
                    color: outline ? 'transparent' : color,
                    webkitTextStroke: outline ? `${3 * u}px ${color}` : '0'
                }, wrap, `${text}  ·  `.repeat(8))
                const travel = speed * u * this.duration
                const reverse = i % 2 === 1
                v.animate(line, [
                    { transform: `translateX(${reverse ? -travel : 0}px)` },
                    { transform: `translateX(${reverse ? 0 : -travel}px)` }
                ], this.at(at), this.duration, 'linear')
            })

            return this
        }

        /**
         * Live animated workflow pipeline: a glowing vertical connector draws
         * itself down through each numbered step as nodes illuminate in order.
         */
        timeline (steps, { at = 0.15, every = 0.55, sound = true } = {}) {
            const v = this.video
            const u = this.unit
            const list = el('div', {
                position: 'relative',
                display: 'flex',
                flexDirection: 'column',
                gap: `${34 * u}px`,
                width: '100%',
                maxWidth: `${880 * u}px`,
                paddingLeft: `${72 * u}px`,
                textAlign: 'left'
            }, this.stage)

            const track = el('div', {
                position: 'absolute',
                left: `${24 * u}px`,
                top: `${24 * u}px`,
                bottom: `${24 * u}px`,
                width: `${4 * u}px`,
                background: `${hex(this.colors.ink)}22`,
                borderRadius: '99px',
                overflow: 'hidden'
            }, list)
            const fill = el('div', {
                width: '100%',
                height: '100%',
                background: this.colors.accent,
                transformOrigin: 'top center'
            }, track)
            const drawDur = Math.max(0.5, (steps.length - 1) * every + 0.35)
            v.animate(fill, [{ transform: 'scaleY(0)' }, { transform: 'scaleY(1)' }], this.at(at + 0.1), drawDur, easeExpo)

            steps.forEach((step, i) => {
                const itemAt = at + i * every
                const row = el('div', { position: 'relative' }, list)
                const dot = el('div', {
                    position: 'absolute',
                    left: `${-66 * u}px`,
                    top: `${4 * u}px`,
                    width: `${38 * u}px`,
                    height: `${38 * u}px`,
                    borderRadius: '99px',
                    background: this.colors.accent,
                    color: this.colors.onAccent ?? this.colors.background,
                    fontFamily: 'JetBrains Mono, monospace',
                    fontWeight: '700',
                    fontSize: `${18 * u}px`,
                    display: 'flex',
                    alignItems: 'center',
                    justifyContent: 'center',
                    boxShadow: `0 0 0 ${6 * u}px ${hex(this.colors.background)}`
                }, row, String(i + 1).padStart(2, '0'))
                v.animate(dot, [{ transform: 'scale(0)' }, { transform: 'scale(1)' }], this.at(itemAt), 0.38, springPop)

                if (step.kicker) {
                    el('div', { fontFamily: 'JetBrains Mono, monospace', fontSize: `${19 * u}px`, letterSpacing: '.12em', textTransform: 'uppercase', color: this.colors.accent, marginBottom: `${4 * u}px` }, row, step.kicker)
                }
                rich(el('div', { fontFamily: `${this.colors.display}, sans-serif`, fontWeight: '700', fontSize: `${44 * u}px`, lineHeight: '1.1' }, row), step.title ?? '')
                if (step.text) {
                    rich(el('div', { fontSize: `${28 * u}px`, lineHeight: '1.36', color: this.colors.muted, marginTop: `${6 * u}px` }, row), step.text)
                }
                this.pop(row, itemAt, 22)
                if (sound) {
                    v.sound('tick', this.at(itemAt), 0.28)
                }
            })

            return this
        }

        /**
         * 3D shuffling deck of cards: each card deals forward in 3D perspective
         * while prior cards fan back cleanly behind it.
         */
        cardStack (items, { at = 0.15, every = 0.72, sound = true } = {}) {
            const v = this.video
            const u = this.unit
            const deckW = (v.width > v.height ? 960 : 880) * u
            const deckH = (v.width > v.height ? 440 : 520) * u
            const wrap = el('div', {
                position: 'relative',
                width: `${deckW}px`,
                height: `${deckH}px`,
                perspective: `${1600 * u}px`
            }, this.stage)

            items.forEach((item, i) => {
                const dealAt = at + i * every
                const card = this.card({
                    position: 'absolute',
                    inset: '0',
                    padding: `${46 * u}px`,
                    display: 'flex',
                    flexDirection: 'column',
                    justifyContent: 'center',
                    textAlign: 'left',
                    background: item.accent ? hex(this.colors.accent) : hex(this.colors.surface),
                    color: item.accent ? (this.colors.onAccent ?? this.colors.background) : this.colors.ink,
                    zIndex: String(i + 1)
                }, wrap)
                if (item.kicker) {
                    el('div', {
                        fontFamily: 'JetBrains Mono, monospace',
                        fontSize: `${21 * u}px`,
                        letterSpacing: '.12em',
                        textTransform: 'uppercase',
                        color: item.accent ? (this.colors.onAccent ?? this.colors.background) : this.colors.accent,
                        opacity: item.accent ? '0.82' : '1',
                        marginBottom: `${14 * u}px`
                    }, card, item.kicker)
                }
                if (item.title) {
                    rich(el('div', { fontFamily: `${this.colors.display}, sans-serif`, fontWeight: '750', fontSize: `${56 * u}px`, lineHeight: '1.08', letterSpacing: '-.03em' }, card), item.title)
                }
                if (item.text) {
                    rich(el('div', { fontSize: `${32 * u}px`, lineHeight: '1.38', opacity: '0.82', marginTop: `${16 * u}px` }, card), item.text)
                }
                const rot = ((i % 2 ? 1 : -1) * 1.8)
                v.animate(card, [
                    { opacity: 0, transform: `translateY(${160 * u}px) rotateX(-24deg) rotateZ(${rot * 3}deg) scale(.86)` },
                    { opacity: 1, transform: `translateY(${i * 10 * u}px) rotateX(0deg) rotateZ(${rot}deg) scale(1)` }
                ], this.at(dealAt), 0.56, springPop)
                if (sound) {
                    v.sound('swipe', this.at(dealAt), 0.28)
                }
            })

            return this
        }

        /**
         * Dramatic sweeping spotlight beam illuminating bold typography across
         * a deep stage—ideal for kinetic openings and feature reveals.
         */
        spotlight (headline, { kicker = null, sub = null, at = 0.05 } = {}) {
            const v = this.video
            const u = this.unit
            const beam = el('div', {
                position: 'absolute',
                left: '50%',
                top: '50%',
                width: `${1100 * u}px`,
                height: `${1100 * u}px`,
                borderRadius: '50%',
                background: `radial-gradient(circle, ${hex(this.colors.accent)}4a 0%, transparent 66%)`,
                transform: 'translate(-50%, -50%)',
                zIndex: '-1',
                pointerEvents: 'none'
            }, this.node)
            v.animate(beam, [
                { transform: 'translate(-85%, -55%) scale(0.7)', opacity: 0.2 },
                { offset: 0.5, transform: 'translate(-50%, -50%) scale(1.08)', opacity: 0.95 },
                { transform: 'translate(-20%, -45%) scale(1)', opacity: 0.75 }
            ], this.start, this.duration, easeInOut)

            if (kicker) {
                const k = el('div', { fontFamily: 'JetBrains Mono, monospace', fontSize: `${24 * u}px`, letterSpacing: '.16em', textTransform: 'uppercase', color: this.colors.accent }, this.stage, kicker)
                this.pop(k, at, 14)
            }
            this.kinetic([{ text: headline, size: v.width > v.height ? 116 : 128, reveal: 'snap' }], { at: at + 0.08, align: this.align })
            if (sub) {
                this.text(sub, { at: at + 0.34, size: 42 })
            }

            return this
        }

        /**
         * Massive centerpiece word/URL expanding with concentric geometric
         * pulse rings—strong alternative to repeating `s.outro()` on every video.
         */
        pulseWord (word, { sub = null, at = 0.08, sound = true } = {}) {
            const v = this.video
            const u = this.unit
            ;[420, 680, 940].forEach((d, idx) => {
                const ring = el('div', {
                    position: 'absolute',
                    left: '50%',
                    top: '50%',
                    width: `${d * u}px`,
                    height: `${d * u}px`,
                    borderRadius: '50%',
                    border: `${2 * u}px solid ${hex(this.colors.accent)}${idx === 0 ? '66' : idx === 1 ? '38' : '1f'}`,
                    transform: 'translate(-50%, -50%)',
                    zIndex: '-1',
                    pointerEvents: 'none'
                }, this.node)
                v.animate(ring, [
                    { transform: 'translate(-50%, -50%) scale(0.4)', opacity: 0 },
                    { offset: 0.35, transform: 'translate(-50%, -50%) scale(1)', opacity: 1 },
                    { transform: 'translate(-50%, -50%) scale(1.16)', opacity: 0.55 }
                ], this.at(at + idx * 0.08), Math.max(0.8, this.duration - at), easeExpo)
            })

            const hero = rich(el('div', {
                fontFamily: `${this.colors.display}, sans-serif`,
                fontWeight: '800',
                fontSize: `${156 * u}px`,
                lineHeight: '0.96',
                letterSpacing: '-.045em',
                textAlign: 'center',
                maxWidth: '100%'
            }, this.stage), word)
            hero.dataset.fit = v.width - 140 * u
            v.animate(hero, [
                { opacity: 0, transform: 'scale(1.32)', filter: 'blur(10px)' },
                { opacity: 1, transform: 'scale(1)', filter: 'blur(0px)' }
            ], this.at(at), 0.48, easeExpo)

            if (sub) {
                const caption = rich(el('div', {
                    fontFamily: 'JetBrains Mono, monospace',
                    fontSize: `${30 * u}px`,
                    letterSpacing: '.08em',
                    color: this.colors.muted
                }, this.stage), sub)
                this.pop(caption, at + 0.32, 18)
            }
            if (sound) {
                v.sound('hit', this.at(at), 0.4)
            }

            return this
        }

        /** Trailer-style huge words one at a time. */
        slam (words, { at = 0, every = 0.36, size = 190, sound = true } = {}) {
            const box = el('div', { position: 'absolute', inset: '0', display: 'flex', alignItems: 'center', justifyContent: 'center' }, this.stage)
            words.forEach((word, i) => {
                const node = rich(el('div', {
                    position: 'absolute',
                    fontFamily: `${this.colors.display}, sans-serif`,
                    fontWeight: '800',
                    fontSize: `${size * this.unit}px`,
                    letterSpacing: '-.045em',
                    lineHeight: '0.98',
                    padding: `0 ${60 * this.unit}px`,
                    color: i % 2 ? this.colors.accent : this.colors.ink
                }, box), word)
                node.dataset.fit = this.video.width
                const start = this.at(at + i * every)
                const last = i === words.length - 1
                this.video.animate(node, [
                    { opacity: 0, transform: 'scale(1.36)' },
                    { offset: 0.14, opacity: 1, transform: 'scale(1.04)', easing: 'linear' },
                    { offset: last ? 1 : 0.94, opacity: 1, transform: 'scale(1)' },
                    { opacity: last ? 1 : 0, transform: 'scale(1)' }
                ], start, Math.max(0.05, last ? this.duration - at - i * every : every), 'linear')
                if (sound) {
                    this.video.sound(last ? 'hit' : 'pop', start, last ? 0.42 : 0.3)
                }
            })

            return this
        }

        /** Headline: words arrive with crisp masked slide-up physics. */
        title (text, { at = 0, size = 104 } = {}) {
            const node = el('h1', {
                margin: '0',
                fontFamily: `${this.colors.display}, sans-serif`,
                fontWeight: '700',
                fontSize: `${size * this.unit}px`,
                lineHeight: '1.04',
                letterSpacing: '-.035em',
                textWrap: 'balance',
                maxWidth: '100%'
            }, this.stage)
            node.dataset.fit = this.video.width - 152 * this.unit
            let i = 0
            String(text)
                .split(/(\*\*[^*]+\*\*)/)
                .filter(Boolean)
                .forEach((part) => {
                    const strong = part.startsWith('**');
                    (strong ? part.slice(2, -2) : part).split(/(\s+)/).forEach((word) => {
                        if (/^\s+$/.test(word)) {
                            node.append(word)
                            return
                        }
                        const span = el('span', { display: 'inline-block' }, node, word)
                        if (strong) {
                            span.className = 'grad'
                        }
                        this.video.animate(span, [
                            { opacity: 0, transform: `translateY(${32 * this.unit}px) scale(.94)` },
                            { opacity: 1, transform: 'translateY(0) scale(1)' }
                        ], this.at(at + i++ * 0.055), 0.52, springSoft)
                    })
                })

            return this
        }

        text (text, { at = 0.28, size = 44 } = {}) {
            const node = rich(el('p', {
                margin: '0',
                fontSize: `${size * this.unit}px`,
                lineHeight: '1.42',
                color: this.colors.muted,
                maxWidth: `${860 * this.unit}px`,
                textWrap: 'pretty'
            }, this.stage), text)

            return this.pop(node, at, 22) && this
        }

        field (text, { at = 0.2, label = null, button = null, speed = 20, sound = true } = {}) {
            const u = this.unit
            const box = this.pop(this.card({ width: '100%', padding: `${32 * u}px`, textAlign: 'left' }), at)
            if (label) {
                el('div', { fontFamily: 'JetBrains Mono, monospace', fontSize: `${21 * u}px`, letterSpacing: '.1em', textTransform: 'uppercase', color: this.colors.muted, marginBottom: `${14 * u}px` }, box, label)
            }
            const input = el('div', {
                fontFamily: 'JetBrains Mono, monospace',
                fontSize: `${38 * u}px`,
                padding: `${24 * u}px ${26 * u}px`,
                borderRadius: `${Math.min(16, this.video.profile.radius) * u}px`,
                background: this.colors.background,
                border: `2px solid ${this.colors.accent}`,
                minHeight: `${50 * u}px`,
                whiteSpace: 'pre-wrap'
            }, box)
            const typeStart = this.at(at + 0.35)
            const typeEnd = typeStart + text.length / speed
            this.video.tick((t) => {
                const count = Math.max(0, Math.min(text.length, Math.floor((t - typeStart) * speed)))
                input.textContent = text.slice(0, count) + (t > typeStart && t < typeEnd + 0.3 && Math.floor(t * 3) % 2 === 0 ? '▍' : '')
            })
            if (sound) {
                this.video.sound('typing', typeStart, 0.32)
            }
            if (button) {
                const press = typeEnd + 0.3
                const node = el('div', {
                    marginTop: `${22 * u}px`,
                    padding: `${22 * u}px`,
                    borderRadius: `${Math.min(16, this.video.profile.radius) * u}px`,
                    background: this.colors.accent,
                    color: this.colors.onAccent ?? this.colors.background,
                    fontFamily: `${this.colors.display}, sans-serif`,
                    fontWeight: '700',
                    fontSize: `${36 * u}px`,
                    textAlign: 'center'
                }, box, button)
                this.video.animate(node, [{ transform: 'scale(1)' }, { offset: 0.4, transform: 'scale(.93)' }, { transform: 'scale(1)' }], press, 0.28)
                if (sound) {
                    this.video.sound('click', press, 0.55)
                }
            }

            return this
        }

        list (items, { at = 0.25, every = 0.3, sound = true } = {}) {
            const u = this.unit
            const box = el('div', { display: 'flex', flexDirection: 'column', gap: `${20 * u}px`, width: '100%', textAlign: 'left' }, this.stage)
            items.forEach((item, i) => {
                const row = this.card({ display: 'flex', gap: `${22 * u}px`, alignItems: 'center', padding: `${24 * u}px ${28 * u}px`, fontSize: `${38 * u}px`, lineHeight: '1.3' }, box)
                el('span', { flex: 'none', width: `${48 * u}px`, height: `${48 * u}px`, borderRadius: '99px', background: `${hex(this.colors.accent)}26`, color: this.colors.accent, display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: `${28 * u}px`, fontWeight: '700' }, row, '✓')
                rich(el('span', {}, row), item)
                this.pop(row, at + i * every, 26)
                if (sound) {
                    this.video.sound('pop', this.at(at + i * every), 0.22)
                }
            })

            return this
        }

        cards (items, { at = 0.25, every = 0.16, sound = true } = {}) {
            const u = this.unit
            const box = el('div', { display: 'flex', flexDirection: this.video.width > this.video.height ? 'row' : 'column', gap: `${24 * u}px`, width: '100%' }, this.stage)
            items.forEach((item, i) => {
                const node = this.card({ flex: '1', padding: `${32 * u}px ${34 * u}px`, textAlign: 'left' }, box)
                if (item.kicker) {
                    el('div', { fontFamily: 'JetBrains Mono, monospace', fontSize: `${21 * u}px`, letterSpacing: '.1em', textTransform: 'uppercase', color: this.colors.accent, marginBottom: `${10 * u}px` }, node, item.kicker)
                }
                if (item.title) {
                    rich(el('div', { fontFamily: `${this.colors.display}, sans-serif`, fontWeight: '700', fontSize: `${40 * u}px`, lineHeight: '1.15', marginBottom: item.text ? `${10 * u}px` : '0' }, node), item.title)
                }
                if (item.text) {
                    rich(el('div', { fontSize: `${30 * u}px`, lineHeight: '1.4', color: this.colors.muted }, node), item.text)
                }
                const tilt = this.video.profile.surfaceStyle === 'brutalist' ? 0 : (i - (items.length - 1) / 2) * 2
                this.video.animate(node, [
                    { opacity: 0, transform: `translateY(${100 * u}px) rotate(${tilt * 2.5}deg) scale(.92)` },
                    { opacity: 1, transform: `translateY(0) rotate(${tilt}deg) scale(1)` }
                ], this.at(at + i * every), 0.65, springPop)
                if (sound) {
                    this.video.sound('pop', this.at(at + i * every), 0.22)
                }
            })

            return this
        }

        counter ({ to, from = 0, prefix = '', suffix = '', label = '', at = 0.15, duration = 1.3, decimals = 0, sound = true } = {}) {
            const u = this.unit
            const box = this.pop(el('div', {}, this.stage), at)
            const longest = `${prefix}${to.toLocaleString('en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals })}${suffix}`.length
            const number = el('div', {
                fontFamily: `${this.colors.display}, sans-serif`,
                fontWeight: '800',
                fontSize: `${210 * u * Math.min(1, 6 / Math.max(1, longest))}px`,
                letterSpacing: '-.05em',
                lineHeight: '0.98',
                whiteSpace: 'nowrap',
                fontVariantNumeric: 'tabular-nums'
            }, box)
            number.className = 'grad'
            if (label) {
                rich(el('div', { fontSize: `${42 * u}px`, color: this.colors.muted, marginTop: `${16 * u}px`, fontWeight: '500' }, box), label)
            }
            const start = this.at(at)
            this.video.tick((t) => {
                const p = Math.max(0, Math.min(1, (t - start) / duration))
                const value = from + (to - from) * (1 - (1 - p) ** 3)
                number.textContent = `${prefix}${value.toLocaleString('en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals })}${suffix}`
            })
            if (sound) {
                this.video.sound('tick', start + 0.15, 0.25)
            }

            return this
        }

        image (asset, { at = 0, height = 900, radius = null } = {}) {
            const u = this.unit
            const r = radius ?? this.video.profile.radius
            const node = el('img', {
                height: `${height * u}px`,
                maxWidth: '100%',
                objectFit: 'cover',
                borderRadius: `${r * u}px`,
                boxShadow: `0 ${36 * u}px ${100 * u}px -${36 * u}px rgba(0,0,0,.55)`
            }, this.stage)
            node.src = this.video.assets[asset]?.url ?? ''
            this.pop(node, at)

            return this
        }

        screen (asset, { shots = [], move = 0.7, sound = true } = {}) {
            const v = this.video
            const u = this.unit
            const image = v.assets[asset]
            if (!image || !shots.length) {
                return this
            }
            const iw = image.width
            const ih = image.height
            const stage = { width: v.width, height: v.height * 0.74, cx: v.width / 2, cy: v.height * 0.42 }
            const cameraFor = ({ view = [0, 0, 1, 1] }) => {
                const x = Number.isFinite(Number(view?.[0])) ? Number(view[0]) : 0
                const y = Number.isFinite(Number(view?.[1])) ? Number(view[1]) : 0
                const w = Math.max(0.08, Number.isFinite(Number(view?.[2])) ? Number(view[2]) : 1)
                const h = Math.max(0.08, Number.isFinite(Number(view?.[3])) ? Number(view[3]) : 1)
                const scale = Math.min(3, (stage.width * 0.92) / (w * iw), (stage.height * 0.9) / (h * ih))

                return { scale, tx: stage.cx - (x + w / 2) * iw * scale, ty: stage.cy - (y + h / 2) * ih * scale }
            }
            const toScreen = (camera, fx, fy) => [camera.tx + fx * iw * camera.scale, camera.ty + fy * ih * camera.scale]

            const holder = el('div', { position: 'absolute', inset: '0', overflow: 'hidden' }, this.stage)
            const img = el('img', {
                position: 'absolute',
                left: '0',
                top: '0',
                width: `${iw}px`,
                height: `${ih}px`,
                transformOrigin: '0 0',
                borderRadius: `${14 / u}px`,
                boxShadow: `0 0 0 2px ${hex(this.colors.ink)}24, 0 56px 150px -36px ${hex(this.colors.accent)}66`
            }, holder)
            img.src = image.url

            const safeMove = Math.max(0.1, Number.isFinite(Number(move)) ? Number(move) : 0.7)
            const sorted = [...shots].sort((a, b) => (Number(a.at) || 0) - (Number(b.at) || 0))
            const cameras = sorted.map(cameraFor)
            const total = Math.max(0.2, this.duration)
            const frames = []
            let lastScreenOff = 0
            sorted.forEach((shot, i) => {
                const t = Math.max(0, Number(shot.at) || 0)
                const camera = cameras[i]
                const transform = `translate(${camera.tx}px, ${camera.ty}px) scale(${camera.scale})`
                if (i === 0) {
                    frames.push({ offset: 0, transform, easing: easeInOut })
                } else {
                    const startOff = Math.max(lastScreenOff, Math.min(0.99, t / total))
                    const endOff = Math.max(startOff, Math.min(1, (t + safeMove) / total))
                    frames.push({ offset: startOff, transform: frames[frames.length - 1].transform, easing: easeInOut })
                    frames.push({ offset: endOff, transform, easing: easeInOut })
                    lastScreenOff = endOff
                }
            })
            frames.push({ offset: 1, transform: frames[frames.length - 1].transform })
            v.animate(img, frames, this.start, total, 'linear')

            const shade = el('div', { position: 'absolute', inset: '0', background: `linear-gradient(transparent 62%, ${hex(this.colors.background)}f5 82%)`, pointerEvents: 'none' }, holder)
            void shade

            sorted.forEach((shot, i) => {
                const begin = (i ? (shot.at ?? 0) + move : 0) + 0.1
                const end = sorted[i + 1]?.at ?? total
                const length = Math.max(0.2, end - begin)
                const camera = cameras[i]
                const fade = node => v.animate(node, [
                    { opacity: 0 },
                    { offset: Math.min(0.5, 0.25 / length), opacity: 1 },
                    { offset: Math.max(0.5, 1 - 0.15 / length), opacity: 1 },
                    { opacity: 0 }
                ], this.at(begin), length, 'linear')
                if (shot.spot) {
                    const [sx, sy] = toScreen(camera, shot.spot[0], shot.spot[1])
                    const pad = 12 * u
                    fade(el('div', {
                        position: 'absolute',
                        left: `${sx - pad}px`,
                        top: `${sy - pad}px`,
                        width: `${shot.spot[2] * iw * camera.scale + pad * 2}px`,
                        height: `${shot.spot[3] * ih * camera.scale + pad * 2}px`,
                        borderRadius: `${18 * u}px`,
                        border: `${4 * u}px solid ${this.colors.accent}`,
                        boxShadow: `0 0 0 9999px rgba(4,7,11,.6), 0 0 ${50 * u}px ${hex(this.colors.accent)}88`
                    }, holder))
                }
                if (shot.caption) {
                    const caption = rich(el('div', {
                        position: 'absolute',
                        left: `${70 * u}px`,
                        right: `${70 * u}px`,
                        bottom: `${v.height * 0.08}px`,
                        textAlign: 'center',
                        fontFamily: `${this.colors.display}, sans-serif`,
                        fontWeight: '700',
                        fontSize: `${(v.width > v.height ? 58 : 68) * u}px`,
                        lineHeight: '1.1',
                        letterSpacing: '-.03em',
                        textWrap: 'balance'
                    }, holder), shot.caption)
                    fade(caption)
                }
            })

            const clicks = sorted.map((shot, i) => ({ shot, camera: cameras[i] })).filter(({ shot }) => shot.cursor)
            if (clicks.length) {
                const cursor = el('div', { position: 'absolute', left: '0', top: '0' }, holder)
                cursor.innerHTML = `<svg width="${56 * u}" height="${56 * u}" viewBox="0 0 24 24" style="filter: drop-shadow(0 4px 10px rgba(0,0,0,.6))"><path d="M3 2l7 19 2.6-8.1L21 10z" fill="#fff" stroke="#0b1018" stroke-width="1.4" stroke-linejoin="round"/></svg>`
                const path = []
                clicks.forEach(({ shot, camera }, i) => {
                    const [x, y] = toScreen(camera, shot.cursor[0], shot.cursor[1])
                    const arrive = (shot.at ?? 0) + move + 0.35
                    if (i === 0) {
                        path.push({ offset: 0, transform: `translate(${x + 260 * u}px, ${y + 300 * u}px)`, opacity: 0 })
                        path.push({ offset: Math.max(0, (arrive - 0.6) / total), transform: `translate(${x + 260 * u}px, ${y + 300 * u}px)`, opacity: 0, easing: ease })
                    } else {
                        path.push({ offset: Math.max(path[path.length - 1].offset, (arrive - 0.6) / total), transform: path[path.length - 1].transform, opacity: 1, easing: ease })
                    }
                    path.push({ offset: Math.min(1, arrive / total), transform: `translate(${x}px, ${y}px)`, opacity: 1 })
                    if (shot.click) {
                        const ripple = el('div', { position: 'absolute', left: `${x - 45 * u}px`, top: `${y - 45 * u}px`, width: `${90 * u}px`, height: `${90 * u}px`, borderRadius: '99px', border: `${4 * u}px solid ${this.colors.accent}` }, holder)
                        v.animate(ripple, [{ opacity: 0, transform: 'scale(.3)' }, { offset: 0.01, opacity: 1, transform: 'scale(.3)' }, { opacity: 0, transform: 'scale(1.3)' }], this.at(arrive + 0.15), 0.5)
                        if (sound) {
                            v.sound('click', this.at(arrive + 0.15), 0.6)
                        }
                    }
                })
                path.push({ offset: 1, transform: path[path.length - 1].transform, opacity: 1 })
                v.animate(cursor, path, this.start, total, 'linear')
            }

            return this
        }

        shape (kind, { x = 0.5, y = 0.5, size = 520, color = 'accent', at = 0, spin = 0, drift = 0, opacity = 1 } = {}) {
            const v = this.video
            const u = this.unit
            const fill = hex(v.colors[color] ?? color)
            const box = size * u
            const band = kind === 'band'
            const node = el('div', {
                position: 'absolute',
                zIndex: '-1',
                left: band ? '-10%' : `${x * v.width - box / 2}px`,
                top: `${y * v.height - (band ? box / 4 : box / 2)}px`,
                width: band ? '120%' : `${box}px`,
                height: band ? `${box / 2}px` : `${box}px`,
                borderRadius: { circle: '50%', ring: '50%', blob: '42% 58% 63% 37% / 41% 44% 56% 59%', square: `${box * 0.12}px` }[kind] ?? '0',
                background: kind === 'ring' ? 'transparent' : fill,
                border: kind === 'ring' ? `${Math.max(6, box * 0.07)}px solid ${fill}` : 'none',
                boxSizing: 'border-box',
                opacity: String(opacity)
            }, this.node)
            v.animate(node, [{ transform: band ? 'scaleX(0)' : 'scale(0) rotate(-20deg)' }, { transform: band ? 'scaleX(1)' : 'scale(1) rotate(0deg)' }], this.at(at), 0.6, springPop, 'backwards')
            if (spin || drift) {
                const rest = Math.max(0.1, this.duration - at - 0.6)
                node.animate([{ translate: '0 0', rotate: '0deg' }, { translate: `0 ${-drift * u}px`, rotate: `${spin}deg` }], { delay: this.at(at + 0.6) * 1000, duration: rest * 1000, fill: 'both', easing: 'linear' })
            }

            return this
        }

        marquee (text, { y = 0.5, size = 220, color = 'ink', speed = 160, reverse = false, outline = false, opacity = 1, front = false } = {}) {
            const v = this.video
            const u = this.unit
            const ink = hex(this.colors[color] ?? color)
            const node = el('div', {
                position: 'absolute',
                zIndex: front ? '2' : '-1',
                left: '0',
                top: `${y * v.height - size * u * 0.6}px`,
                whiteSpace: 'nowrap',
                fontFamily: `${this.colors.display}, sans-serif`,
                fontWeight: '800',
                fontSize: `${size * u}px`,
                lineHeight: '1.2',
                letterSpacing: '-.03em',
                color: outline ? 'transparent' : ink,
                webkitTextStroke: outline ? `${3 * u}px ${ink}` : '0',
                opacity: String(opacity)
            }, this.node, `${text}  ·  `.repeat(8))
            const travel = speed * u * this.duration
            v.animate(node, [{ transform: `translateX(${reverse ? -travel : 0}px)` }, { transform: `translateX(${reverse ? 0 : -travel}px)` }], this.start, this.duration, 'linear')

            return this
        }

        draw (markup, { front = true, style = {} } = {}) {
            const layer = el('div', { position: 'absolute', inset: '0', zIndex: front ? '3' : '-1', pointerEvents: 'none', ...style }, this.node)
            layer.dataset.drawn = ''
            layer.innerHTML = String(markup)

            return layer
        }

        animate (target, keyframes, { at = 0, duration = 0.6, easing = ease, stagger = 0, iterations = 1, direction = 'normal', fill = 'both' } = {}) {
            const nodes = typeof target === 'string' ? [...this.node.querySelectorAll(target)] : [target].filter(Boolean)
            nodes.forEach((node, i) => node.animate(keyframes, {
                delay: this.at(at + i * stagger) * 1000,
                duration: Math.max(1, duration * 1000),
                iterations,
                direction,
                fill,
                easing
            }))

            return nodes.length === 1 ? nodes[0] : nodes
        }

        /** Style-aware closing card. */
        outro ({ tagline = '', cta = '', at = 0.1, sound = true } = {}) {
            const u = this.unit
            const prof = this.video.profile
            const logo = this.video.assets.logo
            if (logo) {
                const img = this.pop(el('img', {
                    height: `${150 * u}px`,
                    maxWidth: `${640 * u}px`,
                    objectFit: 'contain',
                    borderRadius: `${Math.min(28, prof.radius) * u}px`
                }, this.stage), at)
                img.src = logo.url
            }
            if (tagline) {
                this.kinetic([{ text: tagline, size: 86 }], { at: at + 0.25, reveal: 'mask', align: this.align })
            }
            if (cta) {
                const isBrutalist = prof.surfaceStyle === 'brutalist'
                const btn = el('div', {
                    padding: `${24 * u}px ${52 * u}px`,
                    borderRadius: isBrutalist ? '0px' : '999px',
                    background: this.colors.accent,
                    color: this.colors.onAccent ?? this.colors.background,
                    border: isBrutalist ? `${3 * u}px solid ${this.colors.ink}` : 'none',
                    boxShadow: isBrutalist ? `${8 * u}px ${8 * u}px 0 ${this.colors.ink}` : `0 ${20 * u}px ${50 * u}px -${12 * u}px ${hex(this.colors.accent)}88`,
                    fontFamily: `${this.colors.display}, sans-serif`,
                    fontWeight: '750',
                    fontSize: `${42 * u}px`,
                    letterSpacing: '-.02em'
                }, this.stage, cta)
                this.pop(btn, at + 0.62, 26)
            }
            if (sound) {
                this.video.sound('reveal', this.at(at), 0.45)
            }

            return this
        }
    }

    window.Video = {
        async compose (build, options = window.VIDEO_OPTIONS ?? {}) {
            const assets = {}
            await Promise.all(Object.entries(options.assets ?? {}).map(async ([name, url]) => {
                const img = new Image()
                img.src = url
                try {
                    await img.decode()
                    assets[name] = { url, width: img.naturalWidth, height: img.naturalHeight }
                } catch {
                    // A missing image leaves its brick empty rather than failing the video.
                }
            }))
            const video = new Video({ ...options, assets })
            build(video)
            await Promise.all([video.colors.display, video.colors.body, 'JetBrains Mono'].map(font => document.fonts.load(`700 40px "${font}"`)))
            await document.fonts.ready
            for (const node of video.root.querySelectorAll('[data-fit]')) {
                for (let i = 0; i < 12 && Math.max(node.scrollWidth, node.clientWidth) > Number(node.dataset.fit); i++) {
                    node.style.fontSize = `${parseFloat(node.style.fontSize) * 0.9}px`
                }
            }
            fitDrawn(video)
            video.background()
            video.overlays()
            video.layoutIssues = auditLayout(video)
            for (const animation of video.root.getAnimations({ subtree: true })) {
                animation.pause()
            }
            video.seek(0)
            window.video = video
            window.dispatchEvent(new CustomEvent('video:ready', { detail: video.manifest() }))
            if (window.parent !== window) {
                player(video)
            }

            return video
        }
    }

    function player (video) {
        const post = message => window.parent.postMessage({ source: 'eveil-video', ...message }, '*')
        const fit = () => {
            const scale = Math.min(window.innerWidth / video.width, window.innerHeight / video.height)
            Object.assign(video.root.style, {
                transformOrigin: '0 0',
                transform: `translate(${(window.innerWidth - video.width * scale) / 2}px, ${(window.innerHeight - video.height * scale) / 2}px) scale(${scale})`
            })
        }
        fit()
        window.addEventListener('resize', fit)

        let time = 0
        let playing = null
        const sounds = video.manifest().sounds.map((cue) => {
            const sound = new Audio(cue.src ?? `sounds/${cue.name}.mp3`)
            sound.preload = 'auto'
            sound.volume = Math.min(1, cue.volume)

            return { cue, sound }
        })
        const timers = []
        const blocked = error => console.warn('A sound of the preview could not play:', error.message)
        const pause = () => {
            playing = null
            timers.splice(0).forEach(clearTimeout)
            sounds.forEach(({ sound }) => sound.pause())
            post({ type: 'pause', time })
        }
        const play = () => {
            if (playing !== null) {
                return
            }
            if (time >= video.duration - 0.05) {
                time = 0
            }
            const startedAt = performance.now() - time * 1000
            const from = time
            const token = {}
            playing = token
            sounds.forEach(({ cue, sound }) => {
                if (cue.at < from) {
                    if (cue.src) {
                        sound.currentTime = from - cue.at
                        sound.play().catch(blocked)
                    }

                    return
                }
                sound.currentTime = 0
                timers.push(setTimeout(() => playing === token && sound.play().catch(blocked), (cue.at - from) * 1000))
            })
            const frame = () => {
                if (playing !== token) {
                    return
                }
                time = Math.min(video.duration, (performance.now() - startedAt) / 1000)
                video.seek(time)
                post({ type: 'time', time })
                if (time >= video.duration) {
                    pause()

                    return
                }
                requestAnimationFrame(frame)
            }
            post({ type: 'play', time })
            requestAnimationFrame(frame)
        }

        window.addEventListener('message', (event) => {
            const message = event.data ?? {}
            if (message.type === 'play') {
                play()
            } else if (message.type === 'pause') {
                pause()
            } else if (message.type === 'seek') {
                const resume = playing !== null
                pause()
                time = Math.max(0, Math.min(video.duration, Number(message.time) || 0))
                video.seek(time)
                post({ type: 'time', time })
                if (resume) {
                    play()
                }
            }
        })
        window.addEventListener('error', event => post({ type: 'error', message: String(event.message) }))
        post({ type: 'ready', manifest: video.manifest() })
    }
})()
