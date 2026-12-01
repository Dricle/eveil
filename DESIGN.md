---
name: Eveil
description: "First Light: calm, plain, exact. One cool accent showing what woke up or wants you."
colors:
  dawn-cyan: "oklch(78.9% 0.154 211.53)"
  dawn-cyan-day: "oklch(52% 0.105 223.128)"
  dawn-cyan-site: "#6fd3ec"
  dawn-cyan-site-hover: "#a8e6f6"
  dawn-cyan-ink: "#06222c"
  dawn-violet: "#a8b8ff"
  predawn-ink: "oklch(16.5% 0.006 228)"
  predawn-muted: "oklch(19.5% 0.007 224)"
  predawn-raised: "oklch(22.5% 0.007 224)"
  predawn-accented: "oklch(28% 0.011 219)"
  predawn-border: "oklch(24% 0.009 219)"
  predawn-border-accented: "oklch(32% 0.012 217)"
  daylight: "#ffffff"
  daylight-muted: "oklch(98.7% 0.002 197.1)"
  daylight-raised: "oklch(96.3% 0.002 197.1)"
  daylight-border: "oklch(92.5% 0.005 214.3)"
  daylight-text: "oklch(37.8% 0.015 216)"
  site-ground: "#0b0e14"
  site-band: "#0d1119"
  site-panel: "#101520"
  site-text: "#e8ecf2"
  site-success: "#5ee0a0"
  site-danger: "#f0a0a0"
typography:
  display:
    fontFamily: "Sora, sans-serif"
    fontSize: "68px"
    fontWeight: 600
    lineHeight: 1.04
    letterSpacing: "-0.035em"
  headline:
    fontFamily: "Sora, sans-serif"
    fontSize: "40px"
    fontWeight: 600
    lineHeight: 1.12
    letterSpacing: "-0.03em"
  title:
    fontFamily: "Geist, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.5rem"
    fontWeight: 600
    lineHeight: 1.33
  body:
    fontFamily: "Geist, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 400
    lineHeight: 1.43
  body-site:
    fontFamily: "Geist, ui-sans-serif, system-ui, sans-serif"
    fontSize: "15.5px"
    fontWeight: 400
    lineHeight: 1.7
  label:
    fontFamily: "Geist Mono, monospace"
    fontSize: "11px"
    fontWeight: 400
    letterSpacing: "0.08em"
rounded:
  md: "6px"
  lg: "8px"
  field: "9px"
  xl: "12px"
  2xl: "16px"
  full: "9999px"
spacing:
  xs: "6px"
  sm: "8px"
  md: "12px"
  lg: "16px"
  xl: "24px"
components:
  button-primary:
    backgroundColor: "{colors.dawn-cyan}"
    textColor: "{colors.predawn-ink}"
    rounded: "{rounded.md}"
    padding: "6px 10px"
  button-site-cta:
    backgroundColor: "{colors.dawn-cyan-site}"
    textColor: "{colors.dawn-cyan-ink}"
    rounded: "{rounded.lg}"
    padding: "12px 22px"
  button-site-cta-hover:
    backgroundColor: "{colors.dawn-cyan-site-hover}"
  field-site:
    backgroundColor: "{colors.site-ground}"
    textColor: "{colors.site-text}"
    rounded: "{rounded.field}"
    padding: "12px 14px"
  card-app:
    backgroundColor: "{colors.predawn-raised}"
    rounded: "{rounded.lg}"
    padding: "16px"
  card-site:
    backgroundColor: "{colors.site-panel}"
    textColor: "{colors.site-text}"
    rounded: "{rounded.xl}"
---

# Design System: Eveil

## Overview

**Creative North Star: "First Light"**

The mark is a sun rising over a horizon. The interface behaves the same way: a quiet ground, and one cool light on whatever woke up or wants the person looking. Calm, plain, exact.

Two surfaces share the system. The app (Inertia, Vue, Nuxt UI) is an operating console: dense, flat, full width, small text, tabular figures. The marketing site (Blade) may glow and move. The app does not.

Two audiences are equally important: technical solo founders and business marketing people. Both themes therefore matter. Every surface offers light and dark and follows the system preference. Today the app does (Nuxt UI color mode). The marketing site does too, through `--m-*` variables in `marketing-layout.blade.php`, with a header toggle that shares the app's stored choice.

**Key Characteristics:**
- One accent, Dawn Cyan, spent on action and attention.
- Tonal layers and 1px borders carry depth in the app.
- Mono type for figures, addresses and eyebrow labels.
- Status is said in words, with color as support.
- Light and dark, chosen by the system.

## Colors

One cool accent over a faintly blue neutral.

### Primary
- **Dawn Cyan** (`dawn-cyan` in dark, `dawn-cyan-day` in light): the one primary action, links, active navigation, progress, counts waiting on the person.
- **Dawn Cyan, site** (`dawn-cyan-site`, hover `dawn-cyan-site-hover`, text on it `dawn-cyan-ink`): the marketing site's hex version of the same accent.

### Secondary
- **Dawn Violet** (`dawn-violet`): the far end of the marketing headline gradient. In the app, Nuxt UI `secondary` is violet.

### Neutral
- **Pre-dawn Ink** (`predawn-*`): app dark theme. Pinned by hand in `resources/css/app.css` because the stock `mist` steps read lighter and flatter.
- **Daylight** (`daylight-*`): app light theme, Nuxt UI defaults on the `mist` palette.
- **Site ground, band, panel** (`site-*`): marketing dark theme. Text is `site-text`, softened with alpha. Borders are `site-text` at 7 to 16 percent.

### Status
App uses Nuxt UI `success`, `warning`, `error`. Marketing uses `site-success` and `site-danger`.

### Named Rules
**The One Light Rule.** One solid cyan button per view. Everything else is subtle, outline, ghost or link.

**The Semantic Token Rule.** In the app, color comes from Nuxt UI tokens (`bg-default`, `bg-elevated`, `text-muted`, `border-default`, `color="primary"`), never raw hex, so both themes work without extra classes.

**The Readable Light Rule.** WCAG 2.2 AA in both themes. Muted text on the site never goes below `site-text` at 68 percent alpha. The app light theme uses the cyan 700 step as primary, because the 500 step on white does not reach AA.

## Typography

**Display Font:** Sora (marketing headings and marketing buttons only)
**Body Font:** Geist
**Label/Mono Font:** Geist Mono on marketing; the app uses the `font-mono` utility

**Character:** Sora gives the public page a rounded, confident voice. Geist keeps the app neutral and dense. All fonts are committed woff2 files, never a font CDN.

### Hierarchy
- **Display** (600, 38px then 50px then 68px, 1.04): marketing hero only, balanced, about 18ch.
- **Headline** (600, 28px then 34px then 40px, 1.12): marketing section titles.
- **Title** (600, 1.5rem): app page titles.
- **Body** (400, 0.875rem): app default. `text-xs` for meta. Weight 500 for emphasis.
- **Body, site** (400, 15.5px, 1.7): marketing prose, capped near 56 to 62ch.
- **Label** (400, 11px, 0.08em, uppercase): marketing eyebrows and field labels, app table headers.

### Named Rules
**The Sora Stays Outside Rule.** No Sora in the app.

**The Counted Things Rule.** Figures, credits, timers and email addresses are set in mono so they line up and read as data.

## Layout

App: `USidebar` (collapsible to icons) beside one scrolling column. Always full width, never a centred `max-w-*` container. Sections navigate inside the content area. Rhythm is tight: gaps of 8 and 12px, card padding of 16 or 24px. Only exception: `AuthCard`, one card centred on an empty screen.

Marketing: centred 1180px column, 24px side padding, sections split by a hairline bottom border, 64px then 80px vertical padding, one to three column grids with 14px gaps.

## Elevation & Depth

The app is flat. Depth comes from tonal steps (ground, muted, elevated, accented) and 1px borders. Overlays are whatever Nuxt UI gives menus and modals.

The marketing site is lit: radial cyan glow behind the hero, a masked dot grid, a blurred sticky header, and long soft cyan shadows under the largest blocks.

### Shadow Vocabulary (marketing only)
- **Product frame** (`box-shadow: 0 40px 120px -40px rgba(111,211,236,.35)`): the hero screenshot.
- **Hero form** (`box-shadow: 0 20px 60px -20px rgba(111,211,236,.25)`): the URL form.
- **Floating mock** (`box-shadow: 0 20px 50px -25px rgba(0,0,0,.8)`): small illustrative cards.

### Named Rules
**The Glow Stays Outside Rule.** No glow, hover lift, gradient text or ambient motion in the app. Motion there reports state (searching, loading) and nothing else.

## Shapes

Gently rounded, never sharp, never soft blobs. App radius base is 0.25rem: controls 6px, cards 8px. Marketing runs one step larger: buttons 8px, fields 9px, cards 12px, big frames 16px. Pills are reserved for badges, chips, status and counts. Borders are 1px.

## Components

Quiet controls, one clear action.

### Buttons
- **App:** `UButton`. Mostly `color="neutral"` with `subtle` or `ghost`, sizes `xs` and `sm`. Solid primary is the single main action. `error` for destructive ones. Writes show a loading state and then a toast.
- **Marketing:** solid cyan CTA with Sora 600, or a bordered ghost button. Hover brightens the fill; the CTA arrow nudges 3px.

### Chips and badges
- **App:** `UBadge`, usually `subtle`, colored by status, always with a text label.
- **Marketing:** pill with panel fill, hairline border and a cyan icon.

### Cards
- **App:** `UCard` or a bordered `rounded-lg` block, no shadow. Alerts needing action are tinted by severity and carry their own button.
- **Marketing:** panel fill, hairline border, 12px radius; interactive ones lift 3px and pick up a cyan border.

### Inputs
- **App:** `UFormField` wrapping `UInput`, `UTextarea`, `USelect`, bound with `v-model`.
- **Marketing:** ground fill, 1px border at 16 percent, cyan border on focus.

### Navigation
- **App:** sidebar of Lucide icon and label. Active item has a cyan tinted fill and cyan edge. Muted counts for "how many", solid cyan pill for "waiting on you".
- **Marketing:** sticky blurred header, text links, ghost "Log in". Links hide below `lg`.

### Focus
2px cyan outline offset 3px on marketing; Nuxt UI's focus ring in the app. Never removed without a replacement.

### Icons
Lucide only, bundled at build time.

## Do's and Don'ts

### Do:
- **Do** ship light and dark for anything new, following the system preference.
- **Do** use Nuxt UI semantic tokens in the app.
- **Do** keep one solid cyan action per view.
- **Do** pair every status color with words.
- **Do** honor reduced motion.

### Don't:
- **Don't** add glows, lifts, gradient text or decorative motion to the app.
- **Don't** use Sora in the app.
- **Don't** wrap an app page in a centred max width.
- **Don't** write a literal color in a marketing view: use the `--m-*` variables so both themes follow.
- **Don't** hardcode hex in app components.
