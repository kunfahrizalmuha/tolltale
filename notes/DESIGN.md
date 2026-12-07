# Tolltale design contract

THESIS
A toll rate sign for Solana trades. Every trade pays a toll (pool fees, price impact, sandwich bots, network
fees, the haircut on the way out). Tolltale posts the rate before you drive through and hands you an itemized
receipt after. The look comes from the road, not from a trading terminal costume.

MODE
- Operate: token check, wallet audit, funding desk, stock tokens desk, journal.
- Persuade, lightly: the home page. One sentence, one input, and the live toll board does the persuading.
- Read: methodology.
Audience: Solana traders sizing a position, people auditing their own fills, delta-neutral carry traders,
people buying tokenized stocks. Used at night on a laptop next to a DEX tab, and on phones inside a wallet's
in-app browser.

ANCHORS (artifacts of the subject's world)
- Toll plaza rate signs: rows of vehicle classes, a price per class, bold figures readable at speed.
  Here the classes are trade sizes ($100, $1k, $10k).
- Highway signage type: Overpass is an open descendant of Highway Gothic.
- Road paint: the amber center line. Amber is reserved for the toll itself.
- The toll receipt: an itemized slip with a tear line and one total.

SCENE
Dark by default (asphalt at night), with a composed light theme that follows the OS and a toggle.

PALETTE (OKLCH, neutrals tinted hue 70, chroma <= 0.012). Values live in assets/css/app.css :root.
Dark
- bg        oklch(0.185 0.008 70)     surface oklch(0.215 0.009 70)   raised oklch(0.25 0.010 70)
- line      oklch(0.33 0.010 70)      line-soft oklch(0.27 0.009 70)
- text      oklch(0.95 0.006 85)      muted oklch(0.76 0.010 80)      faint oklch(0.62 0.010 80) (large or non-text only)
- toll      oklch(0.84 0.16 88)  road-paint amber. Toll figures, the brand mark, the primary button (dark text on it)
- up        oklch(0.76 0.15 155)      down oklch(0.70 0.18 25)
- watch     oklch(0.80 0.13 60)       fail oklch(0.68 0.20 22)  always with an icon and a word
- focus     oklch(0.78 0.12 235)
Light: the white panel of a road sign. Cool neutrals (hue 250, chroma <= 0.01) so amber stays the only
warm color and the theme never reads as cream.
- bg #f6f7f8  surface #eef0f2  raised #fff  line #d6dadf
- text #16191d  muted #525a63
- toll text #8a5a00, toll fill oklch(0.84 0.16 88) with dark text
- up oklch(0.50 0.13 155)  down oklch(0.53 0.19 25)  watch oklch(0.55 0.13 55)  fail oklch(0.52 0.20 22)
Accent rule: amber means "what you pay" (and the one primary action). Nothing decorative is amber.
Never color alone: signs (+, U+2212 minus), arrows, and words on every state.

TYPE
- One family: Overpass (variable 400 to 800), self-hosted latin subset. Overpass Mono for addresses and hashes.
- Scale 1.2: 12, 13, 14, 16, 19, 23, 28, 33, 40, 48. Body 16/1.55. Tables 14. Hero figure 40 to 56.
- Display weight 800 with -0.02em tracking reads like a sign panel. UI labels 600.
- tabular-nums on every number, right aligned in tables. Real minus sign U+2212.

SPACE
4px base: 4, 8, 12, 16, 20, 24, 32, 40, 48, 64. Container 1240px. Gutters 16 / 24 / 32.
Proximity before boxes. Sections split by space and one 1px rule.

RADIUS
4 for controls and chips, 6 for panels, 12 for the mobile sheet top corners. Nothing pill-shaped except the
live status dot.

ELEVATION
Flat with 1px lines. Shadow only on popovers, toasts and the wallet sheet: 0 10px 30px oklch(0.1 0.01 70 / 0.35).

MOTION
120 / 200 / 300 ms, ease-out cubic-bezier(.2,.8,.2,1), exits faster than entrances.
Loading: a 2px amber progress line under the top bar, skeleton blocks at final height, and a plain sentence
saying what is loading ("Asking Jupiter for 14 live quotes").
One authored moment: a toll slip prints once (clip reveal from the top, 300 ms).
Live updates flash a 15% tint of the direction color for 700 ms. No count-up numbers.
prefers-reduced-motion: no slip reveal, no shimmer, no flash.

SIGNATURE DETAIL
The toll slip: a receipt panel with a dashed tear line, line items right aligned in tabular figures, and the
total toll in amber. It appears on the token check, every audited trade, the swap preview and the journal.

COMPONENTS
- Top bar: wordmark with the gate-arm mark, desk links, theme toggle, wallet button.
- Phone: bottom tab bar (5 desks, 56px + safe area), the top bar keeps search and wallet.
- Tables: 40px rows (36 dense), sticky first column on phones inside a scroll container, never page overflow.
- Flags: icon + word (Pass, Watch, Fail) + one plain sentence.
- Buttons: verb + object. Primary amber with dark text, secondary 1px line.

COPY
English only. No em dashes. Sentences say what a number means for the trader. Errors say what failed and what
to do next. Every CoinGecko or GeckoTerminal figure carries its attribution line.
