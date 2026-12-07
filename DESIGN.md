# Design Direction: Web Absensi Kantor GayuhNet

> Design Read: Operational attendance and HR web application for GayuhNet employees, NOC/Helpdesk shift teams, and HRD/Admin managers, in a calm structured operational style, dial `ENERGY 1 / RHYTHM 2 / MOTION 1`.

## 1. Identity & Character
- **Product:** Web Absensi Kantor GayuhNet (internal GPS geofence + live selfie attendance, shift rotation, leave, penalty, and Telegram notification portal).
- **Personality:** Calm, trustworthy, operational, fast to scan under bright outdoor light or dark NOC shift rooms.
- **Identity Motif:** Deep Slate Navy (`#4A5578`) paired with a single Warm Peach (`#F5B195` / `#A84422`) focal accent and strict tabular numerals (`tabular-nums`) for server WIB time, attendance logs, and payroll figures.

## 2. Dials
- **Dial:** `ENERGY 1 / RHYTHM 2 / MOTION 1`
- **ENERGY 1 (Calm):** High-clarity operational workspace; no decorative gradients, blobs, glow, or marketing ornament.
- **RHYTHM 2 (Balanced):** Structured cards and tables with deliberate hierarchy breaks (dark navy hero/calendar panels and elevated action metrics separated from passive summaries).
- **MOTION 1 (Hover & functional state transitions only):** Transitions on hover/focus/active press and real loading spinners during camera/GPS/network operations. No decorative loops or scroll choreography.

## 3. Color System (2 Core + 1 Accent + Semantic)
All text pairs meet WCAG AA (>= 4.5:1 normal text, >= 3.0:1 large text), and all interactive control boundaries and chart segments meet WCAG 1.4.11 (>= 3.0:1).

| Token | Light Mode | Dark Mode | Purpose |
|---|---|---|---|
| `--color-canvas` | `#F7F8FA` | `#0E1320` | Application ground plane |
| `--color-surface` | `#FFFFFF` | `#161D2E` | Primary content cards and tables |
| `--color-surface-muted` | `#F4F5F8` | `#1F283D` | Inputs, secondary containers, table headers |
| `--color-surface-brand` | `#F2F4F9` | `#1B2234` | Brand context split panel on authentication view |
| `--color-primary` | `#4A5578` | `#3B486B` | Primary actions, active navigation, hero/calendar anchors |
| `--color-primary-dark` | `#2D3652` | `#090D16` (text guarded `#F1F5FD`) | High-contrast headings and focus outline (light) |
| `--color-accent` | `#F5B195` | `#F5B195` | Deliberate warm focal accent (CTA on dark navy, active highlights, focus outline in dark) |
| `--color-accent-strong` | `#A84422` | `#F5B195` | Accessible text/icon accent on light or dark surfaces |
| `--color-border` | `#E2E6EE` | `#2B3650` | Subtle structural dividers between static containers |
| `--color-border-control` | `#7E88A0` | `#7685A8` | Interactive control borders (>= 3.26:1 light, >= 3.98:1 dark) |
| `--color-chart-primary` | `#4A5578` | `#7C91C4` | Primary chart series (>= 7.34:1 light, >= 5.37:1 dark) |
| `--color-chart-accent` | `#C95B34` | `#F5B195` | Secondary warm chart series (>= 4.18:1 light, >= 9.29:1 dark) |
| Semantic (`success`, `warning`, `danger`) | `#186F50` / `#8F5008` / `#B42323` | `#6EE7B7` / `#FCD34D` / `#FCA5A5` | Paired with text labels on soft tinted surfaces (>= 5.5:1) |

## 4. Typography
- **Typeface:** `Plus Jakarta Sans` (self-hosted WOFF2/WOFF via Vite) chosen for crisp legibility on Indonesian prose and clean geometric digits with `tabular-nums` alignment for timestamps, shift ranges, and Rupiah amounts.
- **Scale & Case:** Sentence-case headings and table headers (`text-xs` minimum for standard table headers and labels; avoid tiny uppercase wide-tracked headers).

## 5. Iconography
- **Set:** Inline custom SVG switch (`resources/views/components/nav-icon.blade.php`) using consistent `stroke-width="2"` with `stroke-linecap="round"` and `stroke-linejoin="round"` to match the geometric rounded terminals of Plus Jakarta Sans.
- **Rule:** Functional icons only (camera, map pin, clock, calendar, users, banknote, paper plane); never decorative emoji or generic AI glyphs.

## 6. Elevation, Radius & Accessibility
- **Elevation:** Static cards sit flat on `border-border` without drop shadows. `--shadow-float` is reserved strictly for floating overlays (modals, dropdown menus, mobile drawer, and PWA install banner).
- **Radius:** Deliberate hierarchy (`rounded-lg` inner badges/tabs, `rounded-xl` inputs/buttons, `rounded-2xl` cards/modals, `rounded-3xl` hero/sheet shells, `rounded-full` avatars and status chips only).
- **Accessibility:** Minimum `44px` tap target for all interactive buttons and links, visible `:focus-visible` indicator in both Light and Dark Mode, focus trapping on all `role="dialog"` modals with `Escape` close and focus restoration, and full support for 200% browser zoom.
