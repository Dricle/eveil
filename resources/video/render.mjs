/*
 * Renders a video page (see page.html) to an MP4, or to still frames.
 *
 *   node render.mjs <page.html> <out.mp4>
 *   node render.mjs <page.html> <out-dir> --stills=1.5,4,7.2
 *   node render.mjs <page.html> - --manifest
 *
 * Drives headless Chromium (see chrome.mjs). Each frame is a seek followed by
 * a screenshot piped into ffmpeg, which performs a broadcast-grade 3-bus audio
 * mix (voice EQ/compression, sidechain-ducked background music, SFX, limiter).
 */
import { spawn } from 'node:child_process'
import { existsSync, mkdirSync, writeFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath, pathToFileURL } from 'node:url'
import { launch } from './chrome.mjs'

const [page, out, ...flags] = process.argv.slice(2)
const stills = flags.find(flag => flag.startsWith('--stills='))?.slice(9).split(',').map(Number).filter(t => t >= 0)
const manifestOnly = flags.includes('--manifest')
const runtime = dirname(fileURLToPath(import.meta.url))
const sounds = resolve(runtime, 'sounds')
const readable = [dirname(resolve(page ?? '.')), runtime].map(dir => pathToFileURL(dir).href + '/')
const chrome = process.env.CHROME_BINARY || 'chromium'
const ffmpeg = process.env.FFMPEG_BINARY || 'ffmpeg'
const timeoutMs = Number(process.env.VIDEO_TIMEOUT_MS || 600_000)

if (!page || !out) {
    console.error('Usage: node render.mjs <page.html> <out.mp4|out-dir|-> [--stills=t1,t2|--manifest]')
    process.exit(2)
}

const { browser, send, once, listeners, evaluate, fail, errors: chromeErrors } = launch(chrome, timeoutMs, ['--allow-file-access-from-files'])

/**
 * Builds an ffmpeg filter_complex graph with separate Voice, Music and SFX
 * buses, voice broadcast compression, automatic sidechain ducking of music
 * whenever the narrator speaks, and a clean master limiter.
 */
function buildAudioFilter (cues, duration) {
    if (!cues.length) {
        return 'anullsrc=r=48000:cl=stereo[a]'
    }

    const fadeAt = Math.max(0, duration - 1.4)
    const filters = []
    const voiceLabels = []
    const musicLabels = []
    const sfxLabels = []

    cues.forEach((cue, i) => {
        const input = `[${i + 1}:a]`
        const norm = 'aformat=sample_fmts=fltp:sample_rates=48000:channel_layouts=stereo'
        if (cue.music) {
            const label = `[m${i}]`
            // Music sits fuller when there is no voiceover, and ducks cleanly under speech.
            filters.push(`${input}${norm},aloop=loop=-1:size=2e+09,atrim=0:${duration},afade=t=in:d=0.45,afade=t=out:st=${fadeAt}:d=1.4,volume=${cue.volume}${label}`)
            musicLabels.push(label)
        } else if (cue.voice) {
            const label = `[v${i}]`
            filters.push(`${input}${norm},adelay=${Math.round(cue.at * 1000)}:all=1,volume=${cue.volume}${label}`)
            voiceLabels.push(label)
        } else {
            const label = `[x${i}]`
            filters.push(`${input}${norm},adelay=${Math.round(cue.at * 1000)}:all=1,volume=${cue.volume}${label}`)
            sfxLabels.push(label)
        }
    })

    const buses = []
    let hasVoice = false

    if (voiceLabels.length) {
        hasVoice = true
        const raw = voiceLabels.length === 1
            ? `${voiceLabels[0]}anull[vraw]`
            : `${voiceLabels.join('')}amix=inputs=${voiceLabels.length}:duration=longest:normalize=0[vraw]`
        filters.push(raw)
        filters.push('[vraw]highpass=f=85,acompressor=threshold=-18dB:ratio=3:attack=8:release=120:makeup=2[vbus]')
        if (musicLabels.length) {
            filters.push('[vbus]asplit=2[vmix][vsc]')
            buses.push('[vmix]')
        } else {
            buses.push('[vbus]')
        }
    }

    if (musicLabels.length) {
        const raw = musicLabels.length === 1
            ? `${musicLabels[0]}anull[mraw]`
            : `${musicLabels.join('')}amix=inputs=${musicLabels.length}:duration=longest:normalize=0[mraw]`
        filters.push(raw)
        if (hasVoice) {
            // Smoothly duck background music while voice is active.
            filters.push('[mraw][vsc]sidechaincompress=threshold=0.025:ratio=6:attack=45:release=340:makeup=1[mbus]')
            buses.push('[mbus]')
        } else {
            buses.push('[mraw]')
        }
    }

    if (sfxLabels.length) {
        const raw = sfxLabels.length === 1
            ? `${sfxLabels[0]}anull[xbus]`
            : `${sfxLabels.join('')}amix=inputs=${sfxLabels.length}:duration=longest:normalize=0[xbus]`
        filters.push(raw)
        buses.push('[xbus]')
    }

    if (buses.length === 1) {
        filters.push(`${buses[0]}alimiter=limit=0.95:level=false,apad[a]`)
    } else {
        filters.push(`${buses.join('')}amix=inputs=${buses.length}:duration=longest:normalize=0,alimiter=limit=0.95:level=false,apad[a]`)
    }

    return filters.join(';')
}

try {
    const { targetId } = await send('Target.createTarget', { url: 'about:blank' })
    const { sessionId } = await send('Target.attachToTarget', { targetId, flatten: true })

    listeners.push((message) => {
        if (message.method === 'Fetch.requestPaused') {
            const url = message.params.request.url
            const local = url.startsWith('data:') || readable.some(dir => url.startsWith(dir))
            send(local ? 'Fetch.continueRequest' : 'Fetch.failRequest', local ? { requestId: message.params.requestId } : { requestId: message.params.requestId, errorReason: 'BlockedByClient' }, sessionId).catch(() => {})
        }
    })
    await send('Fetch.enable', { patterns: [{ urlPattern: '*' }] }, sessionId)

    const errors = []
    listeners.push((message) => {
        if (message.method === 'Runtime.exceptionThrown') {
            errors.push(message.params.exceptionDetails.exception?.description ?? message.params.exceptionDetails.text)
        }
    })
    await send('Runtime.enable', {}, sessionId)
    await send('Page.enable', {}, sessionId)

    const loaded = once('Page.loadEventFired')
    await send('Page.navigate', { url: pathToFileURL(resolve(page)).href }, sessionId)
    await loaded

    const manifest = await evaluate(sessionId, `new Promise((done, fail) => {
        if (window.video) return done(window.video.manifest());
        if (window.videoError) return fail(new Error(window.videoError));
        window.addEventListener('video:ready', (event) => done(event.detail));
        window.addEventListener('video:error', (event) => fail(new Error(event.detail)));
        setTimeout(() => fail(new Error('The composition never finished building.')), 15000);
    })`).catch(error => fail(`${error.message}\n${errors.join('\n')}`))

    const bounded = (value, min, max) => Math.min(max, Math.max(min, Number(value) || 0))
    manifest.duration = bounded(manifest.duration, 0, 180)
    manifest.fps = bounded(manifest.fps, 1, 60)
    manifest.width = bounded(manifest.width, 16, 2160)
    manifest.height = bounded(manifest.height, 16, 3840)
    manifest.sounds = Array.isArray(manifest.sounds) ? manifest.sounds : []

    if (!manifest.duration) {
        fail(`The composition has no scenes.\n${errors.join('\n')}`)
    }

    await send('Emulation.setDeviceMetricsOverride', { width: manifest.width, height: manifest.height, deviceScaleFactor: 1, mobile: false }, sessionId)

    const frameAt = async (t, format = 'jpeg') => {
        await evaluate(sessionId, `video.seek(${t}); new Promise((done) => requestAnimationFrame(() => requestAnimationFrame(done)))`)
        const { data } = await send('Page.captureScreenshot', { format, quality: format === 'jpeg' ? 92 : undefined, optimizeForSpeed: true }, sessionId)

        return Buffer.from(data, 'base64')
    }

    if (manifestOnly) {
        // Manifest-only inspection.
    } else if (stills) {
        mkdirSync(out, { recursive: true })
        for (const t of stills) {
            writeFileSync(resolve(out, `${t.toFixed(2)}.png`), await frameAt(Math.min(t, manifest.duration), 'png'))
        }
    } else {
        const frames = Math.round(manifest.duration * manifest.fps)
        const staged = dirname(resolve(page)) + '/'
        const cues = manifest.sounds.flatMap((cue) => {
            const file = typeof cue.src === 'string' && cue.src.startsWith('file:')
                ? fileURLToPath(cue.src)
                : (/^[a-z]+$/.test(cue.name ?? '') ? resolve(sounds, `${cue.name}.mp3`) : null)
            const inside = file && (resolve(file).startsWith(staged) || resolve(file).startsWith(sounds + '/')) && existsSync(file)
            const at = Number(cue.at)
            const volume = Number(cue.volume)

            return inside && Number.isFinite(at) && Number.isFinite(volume)
                ? [{ file, at: Math.max(0, at), volume: Math.min(2, Math.max(0, volume)), music: cue.music === true, voice: cue.voice === true }]
                : []
        })
        const inputs = cues.flatMap(cue => ['-i', cue.file])
        const mix = buildAudioFilter(cues, manifest.duration)

        const encoder = spawn(ffmpeg, [
            '-y', '-loglevel', 'error',
            '-f', 'image2pipe', '-framerate', String(manifest.fps), '-c:v', 'mjpeg', '-i', '-',
            ...inputs,
            '-filter_complex', mix,
            '-map', '0:v', '-map', '[a]',
            '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '19', '-pix_fmt', 'yuv420p',
            '-c:a', 'aac', '-b:a', '192k', '-ar', '48000',
            '-t', String(frames / manifest.fps),
            '-movflags', '+faststart',
            out
        ], { stdio: ['pipe', 'ignore', 'pipe'] })
        let encoderErrors = ''
        encoder.stderr.on('data', chunk => (encoderErrors += chunk))
        const encoded = new Promise(done => encoder.on('close', done))

        for (let frame = 0; frame < frames; frame++) {
            const jpeg = await frameAt(frame / manifest.fps)
            if (!encoder.stdin.write(jpeg)) {
                await new Promise(done => encoder.stdin.once('drain', done))
            }
        }
        encoder.stdin.end()
        if ((await encoded) !== 0) {
            fail(`ffmpeg failed: ${encoderErrors}`)
        }
    }

    console.log(JSON.stringify(manifest))
    browser.kill()
    process.exit(0)
} catch (error) {
    fail(`${error.message}\n${chromeErrors()}`)
}
