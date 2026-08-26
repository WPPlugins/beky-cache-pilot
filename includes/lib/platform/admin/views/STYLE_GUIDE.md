# Beky admin UI — style guide

This admin UI shares its visual language with the Beky storefront
(`storefront/`). When you touch one, mirror the change in the other so
the brand stays aligned.

## Tokens (defined in `assets/css/admin.css` on `.oab`)

| Token             | Value                                          |
|-------------------|------------------------------------------------|
| `--oab-primary`   | `#4F46E5`                                      |
| `--oab-primary-700` | `#3730A3`                                    |
| `--oab-primary-50`  | `#EEF2FF`                                    |
| `--oab-bg`        | `#F5F5F5` (admin shell)                        |
| `--oab-card`      | `#ffffff`                                      |
| `--oab-card-muted`| `#FAFAFA`                                      |
| `--oab-text`      | `#303030`                                      |
| `--oab-text-muted`| `rgba(48, 48, 48, 0.60)`                       |
| `--oab-radius`    | `14px`                                         |
| `--oab-shadow`    | `0 1px 2px rgba(15,23,42,.04), 0 4px 16px rgba(15,23,42,.06)` |
| `--oab-shadow-glow`| `0 0 16px rgba(79,70,229,.35), 0 0 40px rgba(79,70,229,.15)` |
| `--oab-font`      | Inter, system fallbacks                        |
| `--oab-font-display` | Merriweather, Georgia                       |

## Layout primitives

- `.oab-section` — vertical stack of cards.
- `.oab-section-head` — H1 + muted lede.
- `.oab-card` — default white card. Variants: `.oab-card--gradient`,
  `.oab-card--tinted`, `.oab-card-muted`.
- `.oab-grid .oab-grid-2 / .oab-grid-3` — responsive grids.
- `.oab-stack` / `.oab-cluster` / `.oab-row-between` — flex helpers.
- `.oab-span-2` — grid item spanning two columns.
- `.oab-mt`, `.oab-mt-sm` — spacing escapes when you need a top margin.

**Do not** add `style="..."` attributes inline in PHP views. If you find
yourself doing that, lift the rule into `admin.css` as a utility class.

## Buttons

- `.oab-btn` — ghost.
- `.oab-btn .oab-btn-primary` — brand-indigo CTA with glow.
- `.oab-btn .oab-btn-danger` — destructive.
- `.oab-btn-sm` — size modifier.

## Pills + tags

- `.oab-pill` with `.is-ok` / `.is-warn` / `.is-bad` / `.is-muted`.
- `.oab-pill--xs` for tiny inline indicators inside table cells.
- `.oab-tag` and tone modifiers `oab-tag-info / -warn / -error / -debug`.

## Pricing

Reuse `.oab-plans` + `.oab-plan` (with `.is-current` / `.oab-plan-badge`)
for any "choose-a-tier" UI. The same component drives the storefront's
`<Pricing />`.
