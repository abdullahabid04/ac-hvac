# Frontend Architecture, Blade Components & UI/UX Design System Reference

**Last Verified:** 2026-12-08  
**Stack:** Vite `^6.0.11` · Tailwind CSS `^4.0.0` (CSS-first `@theme`) · Alpine.js `^3.17.5` · Chart.js `^4.6.1` · `@fontsource-variable/inter` `^5.3.0` · Laravel Blade

---

## 1. Design System Tokens (`resources/css/app.css`)

All 24 color tokens in `resources/css/app.css:4-34` match `project-reference/ui-design/variant-7/01-theme-book.md` identically:

- **Typography:** `--font-sans: 'Inter Variable', 'Inter', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', sans-serif`. Base body size `13.5px` (`app.css:46`), headings `letter-spacing: -0.015em` (`app.css:50`).
- **Core Palette:** Deep navy sidebar (`navy-950 #082b4c` gradient), icy-blue canvas (`#f6fbff`), white card surfaces (`#ffffff`), primary blue (`#1689e8`), cyan/amber/green/red semantic accents, soft neutral borders (`#edf2f6`).
- **Geometry & Elevation:** `--radius-card: 12px` (`rounded-xl`), buttons/inputs `8px` (`rounded-lg`), badges/tabs `rounded-full`, modals `16px` (`rounded-2xl`), `--shadow-card: 0 1px 2px rgba(16,42,67,0.04), 0 8px 24px -18px rgba(16,42,67,0.28)`.
- **Reusable CSS Classes (`resources/css/app.css`):**
  - Layout: `.app-shell`, `.sidebar` (`232px` fixed desktop, slide-in drawer `< 1024px`), `.page-wrap` (`max-w-[1560px]`).
  - Cards: `.card`, `.card-pad`, `.card-header`, `.stat-card`, `.nav-card`, `.space-card`.
  - Controls: `.btn`, `.btn-primary`, `.btn-secondary`, `.btn-soft`, `.btn-danger`, `.btn-ghost`, `.btn-sm`, `.btn-icon`, `.rocker` (`92px`), `.rocker-sm` (`70px`), `.temp-dial` (`186px` conic-gradient), `.temp-dial-sm` (`130px`).
  - Forms & Tables: `.label`, `.input`, `.select`, `.textarea`, `.table`, `.table-scroll`.
  - Status & Feedback: `.badge`, `.badge-dot`, `.badge-on/off/unknown/stale/online/offline/warning/danger/info`, `.alert`, `.tab-list`, `.tab`, `.tab-active`.
  - Motion: `prefers-reduced-motion: reduce` supported (`app.css:637-643`).

---

## 2. View & Blade Component Architecture

### Layouts
- **`resources/views/layouts/app.blade.php`** (174 lines): Master shell for all authenticated screens. Provides Alpine `sidebarOpen` drawer, 9-item sidebar (`Overview`, `Locations`, `Air Conditioners`, `Operations`, `Usage & Analytics`, `Activity History`, `Reports`, `Notifications`, `Settings` + local-only `Developer simulator`), sticky topbar (`@yield('page-title')`, `@yield('page-subtitle')`, `$shellUnreadCount` bell, `profileOpen` dropdown), global `$errors` banner, top-right `$store.toasts` stack + `flashToast` bridge, and `@stack('head')` / `@stack('modals')` / `@stack('scripts')`.
- **Standalone Views:** `auth/login.blade.php` (split-screen login), `reports/pdf.blade.php` (DomPDF inline CSS), `welcome.blade.php` (unused default).

### Shared Blade Components (`resources/views/components/`)
| Component | Purpose | Notes |
|---|---|---|
| `icon.blade.php` | 52 inline stroke SVG icons (`24×24`, `aria-hidden="true"`) | Used across all screens |
| `status-badge.blade.php` | Maps `PowerState` + `$stale` + `$quality` to badge | Dead ternary at `L34` (`$compact ? $label : $label`) |
| `connectivity-badge.blade.php` | Maps `ConnectivityStatus` to badge | Missing `ConnectivityStatus::Checking` branch (falls through to `badge-unknown`) |
| `metric-card.blade.php` | KPI `.stat-card` (6 tones, optional `$hint`/`$href`) | Used on Dashboard, Locations, Analytics, Operations |
| `empty-state.blade.php` | Centered empty state with icon, title, message, slot | Used across tables/lists |
| `page-header.blade.php` | Page title header | **Unused** (titles live in `layouts/app.blade.php` topbar) |

---

## 3. AC Dashboard & Control UI Contracts (Must Remain Unchanged)

1. **Command Endpoint Contract:** `POST /air-conditioners/{ac}/commands` expects `{ desired_state: { power?: 'on'|'off', temperature_setpoint_c?: number } }` with CSRF header (`resources/js/app.js:344-352`).
2. **Partial Refresh Contract:** `GET /air-conditioners?partial=1&view=grid|table` returns `resources/views/acs/partials/results.blade.php` swapped into `#results-container` every `GlobalPollingSetting::getInterval()` seconds (default `30s`).
3. **State Separation:** Connectivity (`Online`/`Offline`/`Checking`/`Unknown`) is never merged with AC power state (`known_on`/`known_off`/`unknown`/`stale`), and unknown/stale is never displayed as `OFF` or `0°C`.
4. **Physical Control Semantics:** Vertical rocker (ON top, OFF bottom) + bounded `min`/`max`/`step` setpoint `−`/`+` controls gated by `canControl` (validated IR profile + assigned device).
5. **Mandatory Disclaimers:** Setpoint ≠ room temperature; ON duration ≠ kWh; IR transmission ≠ physical confirmation; remote policy cannot physically block handheld IR.

---

## 4. Frontend JavaScript Architecture (`resources/js/app.js`)

- **`window.renderCharts(root)`** (`app.js:8-145`): Declarative Chart.js renderer for `canvas[data-chart]` (`line`, `bar`, `doughnut`), run on `DOMContentLoaded` and after AJAX swaps.
- **`Alpine.store('toasts')`** (`app.js:148-158`): Global toast notifications (`4500ms` auto-dismiss).
- **`flashToast`** (`app.js:160-166`): Bridges Laravel session flashes into `$store.toasts`.
- **`acControl`** (`app.js:190-381`): Optimistic desired-state controller with 1s `tickTimer` for `lastUpdatedLabel` & `nextUpdateSeconds`, `setPower()`, `changeSetpoint()`, and `fetch()` POST.
- **`acFilters`** (`app.js:383-532`): Cascading `site → building → floor → space` filters, `300ms` debounced search, view toggle, `fetchResults()` HTML swap, and `refreshTimer` polling.
- **Unused JS:** `confirmAction` (`app.js:168-188`), `axios` (`bootstrap.js:1-4` — all AJAX uses native `fetch()`), `acControl.desiredDialPercent` / `displayDesiredPower` / `isReportedOn` / `sendTimer`, `acFilters.gridUrl` / `tableUrl`.

---

## 5. Verified Frontend Bugs, Variant-7 Divergences & Accessibility Gaps

### Verified Functional Bugs
1. **Broken "Add AC" Modal (`acs/index.blade.php:34,107,116-189`):** References `addOpen` inside `x-data="acFilters"`, but `acFilters` in `app.js:383-532` never defines `addOpen` → `ReferenceError`.
2. **Broken Standalone Control Panel (`acs/control.blade.php`):** Binds to 5 removed properties (`pending`, `requestedSetpoint`, `phaseLabel`, `phase`, `command`) and uninitialized `message`. `AcController::control()` (`AcController.php:244-255`) also omits `desired_power`, `desired_setpoint`, `pollingInterval`, and `lastSeenAt`.
3. **AJAX `partial=1` Leakage (`acs/partials/results.blade.php:3-8,36-49,319`):** After any AJAX filter/refresh, sort form hidden inputs, sort direction links, and pagination links retain `partial=1`, navigating the browser to raw unstyled HTML fragments.
4. **Stale AC Double-Counting (`acs/partials/results.blade.php:10-13,30`):** `$unknownCount` already includes stale units, then line 30 outputs `$unknownCount + $staleCount`.
5. **Dial Ring vs. Center Number Mismatch (`acs/partials/results.blade.php:270,274`):** Ring uses `dialPercent` (reported setpoint) while center text shows `desiredSetpoint` (`desiredDialPercent` in `app.js:290` is unused).
6. **Rocker Pending Attribute Mismatch (`results.blade.php:120,253` vs `app.css:360`):** Blade emits `data-sending`, CSS targets `[data-pending='true']`.
7. **Double `init()` on Every AC Card (`results.blade.php:100,222`):** Alpine 3 auto-runs `init()` and `x-init="...; init()"` runs it a second time.
8. **30s `innerHTML` Swap Destroys Active Focus/Sending State (`app.js:440,495`):** Full DOM replacement wipes active card interactions during polling.
9. **Hardcoded Demo Credentials on Login (`auth/login.blade.php:90,94`):** Pre-fills `admin@gift.edu.pk` and `value="password"` unconditionally (not gated by `local` env).
10. **Settings Polling Form Missing `grid` Class (`settings.blade.php:228`):** Uses `sm:grid-cols-2` without `grid` or `gap-*`.
11. **Missing Loading UI (`acs/index.blade.php`):** `acFilters.loading` is toggled in JS but never bound in Blade.
12. **Double Card Padding (`results.blade.php:223-224` vs `app.css:414-417`):** `.ac-card-grid` + inner `.p-4` doubles padding to `32px`.

### Variant-7 Theme Book Divergences
- Sidebar has 9 items (+ `Operations`) + local `Developer simulator` instead of 8.
- No tablet collapsed icon rail (hides completely to drawer `< 1024px`).
- Extensive sub-11px arbitrary font sizes (`text-[8px]`–`text-[10px]`) violating the `11-12px` caption floor.
- Login branding hardcodes "GIFT University" diamond SVG while app shell uses "AC Management / Manager Portal" snowflake.
- `analytics.blade.php:104-108` uses custom tab markup instead of `.tab-list`/`.tab`.

### Accessibility Gaps
- Modals (`acs/index.blade.php:116`, `locations.blade.php:328,441`) lack `role="dialog"`, `aria-modal="true"`, `aria-labelledby`, focus trap, and Escape-to-close.
- Sidebar drawer, mobile menu, and profile dropdown lack `aria-expanded`, `aria-current="page"`, and Escape-to-close.
- Icon-only modal close and toast dismiss buttons lack `aria-label`.
- Notification preference checkboxes (`settings.blade.php:133,136`) lack accessible labels.
- `24×24px` (`h-6 w-6`) temperature buttons on AC cards fall below the `40–44px` touch-target guideline.
- `text-muted` (`#7d91a5`) on white (`#ffffff`) has ~3.2:1 contrast (below WCAG AA 4.5:1 for small text).
