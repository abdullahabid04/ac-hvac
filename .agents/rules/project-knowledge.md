---
trigger: always_on
---

# Project Second Brain — Centralized IoT HVAC / AC Management Platform

## Authoritative Knowledge Base
Before starting any task in this repository, read `docs/reporting/README.md` and `docs/reporting/12-audit-reports/EXECUTIVE_SUMMARY_AND_FINAL_REPORT.md`, then inspect the module-specific reference docs under `docs/reporting/`:
- Overview & domain invariants: `docs/reporting/00-project-overview/PROJECT_OVERVIEW.md`
- Architecture & diagrams: `docs/reporting/02-architecture/ARCHITECTURE_OVERVIEW.md`
- IoT / ESP32 protocol: `docs/reporting/02-architecture/IOT_DEVICE_ARCHITECTURE.md`
- Database & migrations: `docs/reporting/03-database/DATABASE_ARCHITECTURE.md`
- Models, controllers, services & routes: `docs/reporting/04-codebase/`
- UI/UX & Variant-7 design system: `docs/reporting/05-design-system/UI_UX_AND_FRONTEND_REFERENCE.md`
- Bulk Operations & Automation audit: `docs/reporting/06-features/bulk-operations-automation/COMPLETION_AUDIT.md`
- Testing & gaps: `docs/reporting/07-testing/TESTING_AUDIT_AND_GAPS.md`
- Known issues & roadmap: `docs/reporting/08-quality-and-security/QUALITY_SECURITY_PERFORMANCE_DEBT.md` & `docs/reporting/10-planning/IMPLEMENTATION_ROADMAP.md`
- Conventions & post-task doc rules: `docs/reporting/09-development-guidelines/DEVELOPMENT_AND_DOC_WORKFLOW.md`

Always verify details against the current source code before making changes.

## Non-Negotiable Constraints
1. **Multi-tenant isolation:** `BelongsToOrganization` is an opt-in local scope (`forOrganization()`), NOT a global scope. Explicitly enforce `organization_id === $activeOrganization->id` in every query, policy, validation rule, and controller action.
2. **State separation:** Never overwrite `ac_units.desired_*` from device heartbeats; never overwrite `ac_state_snapshots` from dashboard actions. Device offline / unknown / stale must NEVER be treated as AC `OFF`. IR transmission success is `StateQuality::Inferred`, never physical confirmation.
3. **Domain honesty:** Setpoint ≠ room temperature; ON duration ≠ kWh; software remote policy cannot physically block a handheld remote's IR beam.
4. **Shared hosting:** Avoid requiring long-lived daemons; background automation runs via Laravel's cron-triggered `schedule:run`.
5. **UI consistency:** Extend `resources/views/layouts/app.blade.php` and reuse `@theme` tokens/classes in `resources/css/app.css`. Never pre-fill credentials outside `local` environment.
6. **Documentation upkeep:** After completing any future task, update the relevant status matrices, issue logs, changelog, test report, and roadmap under `docs/reporting/` per `docs/reporting/09-development-guidelines/DEVELOPMENT_AND_DOC_WORKFLOW.md`. Do not modify historical root handoffs.
