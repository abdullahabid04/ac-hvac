# Development Conventions, Architectural Constraints & Documentation Workflow

**Last Verified:** 2026-12-08

---

## 1. Established Development Conventions

1. **Stack & Tooling:** PHP 8.2+, Laravel 12 (`bootstrap/app.php` fluent config), MySQL 8, Blade + Tailwind CSS v4 (`@theme` in `resources/css/app.css`), Alpine.js 3, Chart.js 4, Vite 6, PHPUnit 11.
2. **Backend Layering:**
   - Keep controllers thin; place domain logic in typed services under `app/Services/`.
   - Use FormRequests (`app/Http/Requests/`) for validation and Policies (`app/Policies/`) for authorization.
   - Use string-backed PHP Enums (`app/Enums/`) for all finite states, statuses, and policy values.
   - Always use constructor dependency injection (avoid `app(...)` service locator calls).
   - Always define explicit `$fillable` on models; never use `$guarded = []`.
3. **Multi-Tenant Isolation (Mandatory):**
   - `BelongsToOrganization` is an **opt-in local scope** (`forOrganization($org)`), NOT a global scope.
   - Every query, `Rule::exists()`, and route-bound mutation must verify `$model->organization_id === $organization->id` against the active session organization (`$request->attributes->get('organization')`).
   - Never expose global singletons (like `GlobalPollingSetting`) to unprivileged tenant writes.
4. **Domain Invariants (Non-Negotiable):**
   - Never overwrite `ac_units.desired_*` from device heartbeats; never overwrite `ac_state_snapshots` from dashboard actions.
   - Never equate device offline/unknown/stale with AC `OFF`.
   - Never equate IR transmission success with physical AC confirmation (`StateQuality::Inferred` vs `Reported`).
   - Never label setpoint as room temperature or ON duration as kWh.
5. **Frontend & Design System Conventions:**
   - Extend `resources/views/layouts/app.blade.php` for all authenticated screens.
   - Reuse `@theme` tokens and utility classes in `resources/css/app.css` (`.card`, `.btn-*`, `.badge-*`, `.table`, `.input`, `.select`, `.tab-list`) and Blade components (`<x-icon>`, `<x-metric-card>`, `<x-status-badge>`, `<x-connectivity-badge>`, `<x-empty-state>`).
   - Use native `fetch()` with `X-CSRF-TOKEN` header for AJAX calls; push user feedback to `Alpine.store('toasts')`.
   - Never hardcode demo credentials outside `app()->environment('local')`.
6. **Testing Conventions:**
   - Tests run against isolated `ac_hvac_test` (`.env.testing`) using `RefreshDatabase`.
   - Always use `Storage::fake('local')` when testing file/report generation.
   - Put pure calculation/planner tests in `tests/Unit/` and HTTP/DB/isolation tests in `tests/Feature/`.
   - Never commit compiled views (`storage/framework/views/*.php`) or secrets.

---

## 2. Ongoing Documentation & Task-Management Workflow

This Knowledge Base (`docs/reporting/`) is a **living system**. Future coding agents **must** follow this 3-phase workflow for every task:

### Phase A — Before Starting Any Task
1. Read `docs/reporting/README.md` and `docs/reporting/12-audit-reports/EXECUTIVE_SUMMARY_AND_FINAL_REPORT.md`.
2. Read the relevant architecture, database, design-system, or feature audit documents for the affected modules.
3. Verify current code state against the docs (repository source code is always the ultimate source of truth).
4. Check `docs/reporting/08-quality-and-security/QUALITY_SECURITY_PERFORMANCE_DEBT.md` and `10-planning/IMPLEMENTATION_ROADMAP.md` for dependencies and constraints.
5. Identify affected files, migrations, routes, policies, views, and tests before editing.

### Phase B — During Implementation
Track continuously:
- Exact requirements and acceptance criteria.
- Files created/modified and database changes.
- Architectural decisions made and alternatives rejected.
- Issues discovered/resolved and exact tests executed (with command output & exit status).

### Phase C — After Completing Any Task (Mandatory)
Update the following documents in `docs/reporting/`:
1. **Feature status:** `06-features/FEATURE_INVENTORY_AND_MATRIX.md` (and `06-features/bulk-operations-automation/COMPLETION_AUDIT.md` if touching Operations).
2. **Requirements traceability:** `01-handoffs/REQUIREMENTS_TRACEABILITY.md`.
3. **Issues & Debt:** Mark resolved issues in `08-quality-and-security/QUALITY_SECURITY_PERFORMANCE_DEBT.md` and log them in `11-history/PROJECT_HISTORY_AND_LOGS.md`.
4. **Testing:** Update `07-testing/TESTING_AUDIT_AND_GAPS.md` with new test counts and results.
5. **Roadmap:** Update `10-planning/IMPLEMENTATION_ROADMAP.md`.
6. **History:** Append (never overwrite historical entries) to `11-history/PROJECT_HISTORY_AND_LOGS.md` (Changelog, ADRs, Issue Resolution Log).
7. Optionally save a task record under `docs/reporting/11-history/tasks/TASK-XXX.md` using the template below.

---

## 3. Reusable Task Implementation Record Template

```markdown
# Task Implementation Record

## Task Information
- **Task ID:** TASK-XXX
- **Task Name:**
- **Date:** YYYY-MM-DD
- **Status:** Completed / Partially Completed / Blocked
- **Related Feature:**
- **Related Issue / Requirement IDs:**

## 1. Requirements
## 2. Initial System State
## 3. Implementation Plan
## 4. Files Created
## 5. Files Modified
## 6. Database Changes
## 7. Architectural Decisions
## 8. Implementation Details
## 9. Issues Discovered
## 10. Issues Resolved
## 11. Testing Performed
## 12. Test Results
## 13. Known Limitations
## 14. Remaining Work
## 15. Documentation Updated
## 16. Final Status
```
