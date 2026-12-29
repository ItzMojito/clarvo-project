# Clarvo design system (draft)

Prototype on `feat/design-system-prototype`, 12 Dec 2026. The site-wide values (type, spacing, colour, gold, borders, corners) are applied on this branch; page-level changes from the study's Page aspects list are not. Every number below comes from the [Clarvo visual study](https://claude.ai/artifact/L83HjsvZaCD6V54AqNrc7V), which measured Clarvo and five competitor screens against published research and WCAG 2.2.

Items marked **Open** still need a decision from the team.

## Identity

- Clarvo is a Socratic maths tutor for Indonesian students. It should look like nothing else; its buttons should sit where every student already reaches for them.
- The motif is the kawung batik pattern, used in the header band and the landing banner. Its SVG tile paints its own `#0B352D` background, so the image is opaque. Dark Reader lightens dark images that have transparent areas, and colours behind a CSS mask, which left white text on the pattern unreadable; it leaves opaque dark images alone. The pattern may only sit on `#0B352D` bands.
- The palette is deep green with one gold accent. Avoid dark plus mint, cream, and brown.
- The typeface is Instrument Sans, loaded through the Vite plugin's Bunny Fonts. **Open:** write down why it was chosen.
- Dial: ENERGY 2 / RHYTHM 2 / MOTION 2. **Open:** confirm. The landing page may go up to ENERGY 3; the workspace and the teacher dashboard stay calm.

## Type scale

One ratio, 1.2 (a minor third), from a 16 px base. Each size is the one before it times 1.2, rounded to a whole pixel, and each line height is rounded to a multiple of 4 px.

The scale lives in `@theme` in `resources/css/app.css` and remaps Tailwind's own size names, so the pages keep their classes and every one of them lands on the scale. Neighbouring Tailwind sizes merge: `text-xs` and `text-sm` both become 13 px, `text-lg` and `text-xl` both become 19 px.

| Class | Size | Line height | Use |
| --- | --- | --- | --- |
| `text-xs`, `text-sm` | 13 px (0.8125rem) | 20 px | Labels, badges, buttons, table text |
| `text-base` | 16 px (1rem) | 24 px | Body text, inputs, tutor messages |
| `text-lg`, `text-xl` | 19 px (1.1875rem) | 28 px | Card titles, emphasised lines |
| `text-2xl` | 23 px (1.4375rem) | 32 px | The problem on a step card, section titles |
| `text-3xl` | 28 px (1.75rem) | 36 px | Page titles in the app |
| `text-4xl` | 33 px (2.0625rem) | 40 px | Landing headline on phones, landing section titles |
| `text-5xl` | 40 px (2.5rem) | 48 px | Landing headline on tablets |
| `text-6xl` | 48 px (3rem) | 56 px | Landing headline on desktop |

Rules:

1. Nothing goes below 13 px, except superscripts in maths, which scale with their parent (x² in 13 px text has a 9.8 px exponent).
2. Inputs use 16 px text, so mobile Safari does not zoom into them.
3. Maths in the problem and the answer box is never smaller than 16 px.
4. The landing headline is 33 px on phones (decided 12 Dec 2026): closest to the old 36 px, so the sign-up buttons stay in thumb reach.
5. Dense text such as the teacher table uses 13 px (decided 12 Dec 2026, by mapping `text-sm` to 13 px).
6. No arbitrary sizes such as `text-[15px]`; pick a class from the table.
7. A responsive step must change size on the scale. `text-xs sm:text-sm` and `text-lg sm:text-xl` do nothing now, so use a pair such as `text-sm sm:text-base`.

## Spacing

The base unit is 4 px, which is already Tailwind's spacing step.

| Inside a component | Between groups |
| --- | --- |
| 4, 8, 12 px | 16, 24, 32, 48, 64 px |

Rules:

1. Tailwind's half steps (`*-0.5`, `*-1.5`, `*-2.5`, `*-3.5`) are out. They produce the 2, 6, 10 and 14 px values that pull Clarvo's spacing off the grid.
2. The gap inside a group is at most half the gap between groups, so related items read as one group.

## Touch targets

| Element | Minimum size | Gap |
| --- | --- | --- |
| Main actions (Periksa, Petunjuk, Mulai belajar, sign-up buttons) | 48 × 48 px | 8 px |
| Math keyboard keys | 48 × 48 px | 8 px |
| Secondary icon buttons (close, menu) | 44 × 44 px | 8 px |

48 px meets WCAG 2.2 SC 2.5.5 and Android's 48 dp, which Google puts at about 9 mm. Parhi et al. (2006) found 9.2 mm for a single thumb tap and 9.6 mm for a sequence of taps, so 48 px sits just under both.

### Math keyboard (decided 12 Dec 2026)

On screens narrower than 640 px the keyboard docks to the bottom edge at full width, the way a phone's own keyboard does. On wider screens it stays inside its card.

Inside the card the keyboard is only 272 px wide on a 375 px phone, so keys cannot reach 48 px there: 6 keys with 8 px gaps max out at 38 px, and the 7-key action row at 32 px. Docked, with 8 px margins, the key width is (W − 16 − gaps) ÷ keys:

| Row | Gap | Key width at 360 px | Key width at 375 px | Height |
| --- | --- | --- | --- | --- |
| Rows of 6 keys | 8 px | 50.7 px | 53.2 px | 48 px |
| Action row of 7 keys | 4 px | 45.7 px | 47.9 px | 48 px |

At 375 px the main keys reach about 10 mm, above Parhi's 9.6 mm for a sequence of taps. The action row uses a 4 px gap so its keys stay at 44 px or more on 360 px phones. When the keyboard opens, the page gains bottom padding equal to the keyboard's height and scrolls the input to 16 px above it.

Docking needs every ancestor of the keyboard to have `transform: none`; any transform, even `translateY(0)`, turns that ancestor into the keyboard's container. `.animate-flow-in` therefore uses the `backwards` fill mode, and `.gate-card-flow` rests at `transform: none`.

When the keyboard opens on a step, the page scrolls the row marked `data-math-dock-anchor` (Periksa and Petunjuk) to 16 px above it, so the answer box and both buttons stay in view. If the screen is too short to show the answer box as well, it scrolls to the answer box only. Measured on the step screen: on a 375 × 812 phone the buttons end at 447 px and the keyboard starts at 463 px; on a 360 × 740 phone they end at 375 px and the keyboard starts at 391 px.

The start screen does the same with Mulai belajar: on a 375 × 812 phone the problem box and the button both sit above the keyboard, with the 16 px gap. After a Livewire update, such as a new step, the page lifts the buttons again only if they ended up under the keyboard and the learner hasn't scrolled since opening it. A scroll or swipe outside the keyboard cancels the follow-up correction; taps on the keys don't.

The action keys (abc, ‹, ›, ⌫) are green, `#134A3F` with `#F3F6F5` glyphs: 9.3:1 for the glyphs and 9.4:1 against the keyboard panel. Gold stays on Periksa alone. ↵ keeps its dark green fill with a gold glyph (7.0:1), which rule 2 under Colour allows.

The keyboard toggle beside the answer box stays gold by decision (12 Dec 2026), as the one exception to rule 1 under Colour.

### Maths box (29 Dec 2026)

The problem box and the answer box draw what the student types as maths: `x^2`, `19/4` and `sqrt(144)` appear as a power, a fraction and a root. `resources/js/math-field.js` draws on a layer above the real input. The input keeps the plain text, and that is what Clarvo sends and checks. Without JavaScript the input shows as a normal text box.

- Maths in the box is 28 px. The box is at least 96 px tall and grows when a line wraps.
- Keyboard, Foto soal and Hapus sit in a bar under the maths, each at least 44 px tall.
- Keypad keys are 56 px tall inside the card and 48 px when docked on a phone.
- Mulai belajar stays above the keypad on every screen size.
- From 1024 px wide, the problem box and the topics sit side by side. Below that, the topics come after the box. All topic panels share one height, so switching topics never moves the page.

## Corner radius

| Class | Radius | Use |
| --- | --- | --- |
| `rounded-lg` | 8 px | Inputs, chips, keyboard keys, badges |
| `rounded-xl` | 12 px | Buttons, cards |
| `rounded-2xl` | 16 px | Panels and dialogs |
| `rounded-full` | 9999 px | Avatars, toggles, status dots |

These are Tailwind's own sizes, so no new tokens are needed. `rounded-md` (6 px) is gone from the views, and the custom radii in `app.css` sit on the same three steps. `rounded` and `rounded-sm` remain only on thin bars and markers.

## Colour

Text uses four roles, plus gold for one action per screen. Contrast is measured with the WCAG 2.2 formula.

| Role | Class | Colour | On | Contrast |
| --- | --- | --- | --- | --- |
| Main text | `text-kawung-forest` | `#0B352D` | White / `#F3F6F5` | 13.5:1 / 12.4:1 |
| Muted text | `text-kawung-muted` | `#526B65` | White / `#F3F6F5` / `#EAF2EF` | 5.8:1 / 5.3:1 / 5.1:1 |
| Text on dark green | `text-white` | `#FFFFFF` | `#0B352D` | 13.5:1 |
| Muted text on dark green | `text-kawung-on-dark-muted` | `#D2E3DB` | `#0B352D` | 10.1:1 |
| Gold text on dark green | `text-kawung-gold` | `#EBB134` | `#0B352D` | 7.0:1 |
| Gold action | `bg-[#EBB134]` with `text-kawung-forest` | | | 7.0:1 |
| Field border | `border-kawung-border` | `#708A84` | White / `#F3F6F5` / `#EAF2EF` | 3.7:1 / 3.4:1 / 3.3:1 |

Rules:

1. One gold control per screen: Daftar sekarang on the landing page, Mulai belajar, Periksa, and the main button of a remedial, completion or dialog screen. The header's current page and the ID/EN switch show as a light fill or a white pill; the phone menu button and the landing header's Daftar are outlined. The keyboard toggle turns gold while the keyboard is open, by decision.
2. Gold status markers (passed steps, the "Cek prasyarat" badge, the needs-help card) are not controls and may stay gold.
3. Gold is a fill behind dark green text, or text on dark green. Never use gold text or gold borders on white: they reach only 1.9:1.
4. Text inputs use `border-kawung-border` (WCAG 2.2 SC 1.4.11 asks for 3:1). Buttons and keys with a visible label are identified by their text, so they may keep light borders, as may decorative dividers.
5. Views use theme tokens for text colour, never hex values.
6. Notice boxes (the development notice, the Pribadi note in the sign-in dialog) use `bg-kawung-sage` with `text-kawung-forest` (11.8:1) and a `#DCE6E2` border. Cream and dark-gold text left the palette on 12 Dec 2026.
7. The focus ring is a 3 px gold outline with a 2 px dark green ring inside it. The dark green carries it on white and sage (13.5:1), and the gold carries it on dark green (7.0:1).

## Placement

1. On a phone, the main action sits in the lower middle of the screen, away from the corners.
2. The problem, the answer box, Periksa and Petunjuk stay in one region of the screen, as the step screen already does.
3. Mulai belajar sits directly under the problem box, above the math keyboard.
4. Controls go where students expect them. Clarvo's identity comes from the kawung motif and the green and gold palette, not from unusual placement.
5. Each step shows one action to take; presets and menus stay short.

## Tailwind tokens

The `@theme` block in `resources/css/app.css` now holds the type scale (as remapped Tailwind size names) and three new colours next to the existing kawung tokens: `--color-kawung-muted`, `--color-kawung-on-dark-muted` and `--color-kawung-border`. Spacing needs no tokens; the rule is to avoid Tailwind's half steps.

## Measured after the site-wide pass

At 375 × 812 px, with the same script as the visual study. Font sizes count those used at least twice, leaving out maths superscripts.

| Page | Font sizes | Text colours | Spacing on 4 px / 8 px grid | Gold controls |
| --- | --- | --- | --- | --- |
| Landing | 5 (was 8) | 5 (was 12) | 98% / 63% (was 79% / 47%) | Daftar sekarang |
| Workspace start | 3 (was 5) | 4 (was 12) | 94% / 48% (was 66% / 32%) | Mulai belajar |
| Workspace step | 4 (was 5) | 5 (was 13) | 96% / 58% (was 71% / 37%) | Periksa |
| Teacher dashboard | 3 (was 5) | 9 (was 18) | 97% / 63% (was 64% / 29%) | None |

## Before the prototype is merged

- Settle every **Open** item above.
- Retake the README screenshots and any essay figures.
- Test on a real low-end Android phone.
- Tell ItzMojito which pages change, since the pass touches every view.
