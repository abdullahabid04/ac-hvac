# Centralized IoT HVAC / AC Management Platform — Project Knowledge Base

**Audit Date:** 2026-12-08  
**Repository:** `d:\PROJECTS\WebApps\ac-hvac` (`main` @ `c064338`)  
**Stack:** Laravel 12.71.0 · PHP 8.2.29 · MySQL 8 · Blade · Tailwind CSS v4 · Alpine.js 3.17 · Chart.js 4.6 · Vite 6 · DomPDF 3.1  
**Audit Mode:** Read-only architectural audit & Knowledge Base creation (zero application code modified)

---

## Purpose of This Knowledge Base

This directory (`docs/reporting/`) is the authoritative **Project Second Brain** for future developers, architects, and coding agents. Every claim is grounded in direct inspection of the repository source code, migrations, routes, views, tests, and historical handoffs.

### Status Label Convention

Throughout all documents in this Knowledge Base:
- **Implemented / Complete and verified:** Verified in source code and backed by passing automated tests or runtime checks.
- **Implemented, not fully verified:** Present in source code, but lacking automated test coverage or runtime verification.
- **Partially complete:** Core scaffolding or partial flows exist, but required functionality or safeguards are missing.
- **Not implemented:** No meaningful implementation exists in the codebase.
- **Broken:** Implementation exists in source code, but contains verified defects preventing it from working as required.
- **Historically documented:** Stated in an earlier handoff or reference document; may be superseded by newer code.
- **Proposed:** Recommended future improvement; not currently implemented.

---

## Quick-Start Reading Order for Future Coding Agents

Before modifying any code in this repository, read in this order:
1. **[Executive Summary & Final Report](12-audit-reports/EXECUTIVE_SUMMARY_AND_FINAL_REPORT.md)** — Overall condition, critical blockers, and next priorities.
2. **[Project Overview](00-project-overview/PROJECT_OVERVIEW.md)** — Domain rules, non-negotiable invariants, glossary, and current status.
3. **[Architecture Overview](02-architecture/ARCHITECTURE_OVERVIEW.md)** — Actual patterns, request lifecycle, and structural inconsistencies.
4. **Module-specific reference** for the area you are touching:
   - Database / Models → [Database Architecture](03-database/DATABASE_ARCHITECTURE.md) & [Directory & Models Reference](04-codebase/DIRECTORY_AND_MODELS_REFERENCE.md)
   - Controllers / Services / APIs → [Backend & API Reference](04-codebase/BACKEND_AND_API_REFERENCE.md)
   - ESP32 / Heartbeat / Commands → [IoT Device Architecture](02-architecture/IOT_DEVICE_ARCHITECTURE.md)
   - Blade / Alpine / CSS / Dashboard → [UI/UX & Frontend Reference](05-design-system/UI_UX_AND_FRONTEND_REFERENCE.md)
   - Bulk Actions / Groups / Workflows / Schedules → [Bulk Operations & Automation Audit](06-features/bulk-operations-automation/COMPLETION_AUDIT.md)
5. **[Development & Documentation Update Workflow](09-development-guidelines/DEVELOPMENT_AND_DOC_WORKFLOW.md)** — Conventions, constraints, and mandatory post-task documentation updates.

---

## Complete Knowledge Base Index

| Section | Document | Contents |
|---|---|---|
| **00 · Overview** | [PROJECT_OVERVIEW.md](00-project-overview/PROJECT_OVERVIEW.md) | System purpose, core capabilities, non-negotiable domain invariants, glossary, overall status |
| **01 · Handoffs** | [HANDOFF_INVENTORY_AND_RECONCILIATION.md](01-handoffs/HANDOFF_INVENTORY_AND_RECONCILIATION.md) | Inventory of all root, `docs/`, `project-reference/`, and `.local/` handoffs reconciled against code |
| **01 · Handoffs** | [REQUIREMENTS_TRACEABILITY.md](01-handoffs/REQUIREMENTS_TRACEABILITY.md) | Stable Requirement IDs (`ARCH-*`, `DB-*`, `AC-*`, `IOT-*`, `BULK-*`, `WORKFLOW-*`, `SCHEDULE-*`, `TEST-*`) mapped to code, DB, routes, tests |
| **02 · Architecture** | [ARCHITECTURE_OVERVIEW.md](02-architecture/ARCHITECTURE_OVERVIEW.md) | Architectural patterns, request lifecycle, backend/frontend component interaction, Mermaid diagrams |
| **02 · Architecture** | [IOT_DEVICE_ARCHITECTURE.md](02-architecture/IOT_DEVICE_ARCHITECTURE.md) | Dual device protocol (`POST /api/v1/heartbeat` vs `/api/v1/device/*`), state semantics, ESP32/ESP8266 firmware audit, sequence diagram |
| **02 · Architecture** | [SHARED_HOSTING_AND_DEPLOYMENT_AUDIT.md](02-architecture/SHARED_HOSTING_AND_DEPLOYMENT_AUDIT.md) | Namecheap Stellar shared-hosting readiness, scheduler/cron lock risks, OOM risks, Operations lifecycle diagrams, 4 readiness verdicts |
| **03 · Database** | [DATABASE_ARCHITECTURE.md](03-database/DATABASE_ARCHITECTURE.md) | All 18 migrations, 41 tables, Mermaid ER diagram, live migration status, schema quality & defect audit |
| **04 · Codebase** | [DIRECTORY_AND_MODELS_REFERENCE.md](04-codebase/DIRECTORY_AND_MODELS_REFERENCE.md) | Repository directory map, all 37 Eloquent models, 16 backed enums, model-level bugs |
| **04 · Codebase** | [BACKEND_AND_API_REFERENCE.md](04-codebase/BACKEND_AND_API_REFERENCE.md) | All controllers, services, jobs, middleware, policies, FormRequests, and all 100 registered routes |
| **05 · Design System** | [UI_UX_AND_FRONTEND_REFERENCE.md](05-design-system/UI_UX_AND_FRONTEND_REFERENCE.md) | Tailwind v4 `@theme` tokens, Blade layouts/components, Alpine.js/Chart.js architecture, AC dashboard contracts, Variant-7 divergences, frontend bugs & a11y gaps |
| **06 · Features** | [FEATURE_INVENTORY_AND_MATRIX.md](06-features/FEATURE_INVENTORY_AND_MATRIX.md) | Complete platform feature inventory and evidence-based completion matrix |
| **06 · Bulk Ops** | [COMPLETION_AUDIT.md](06-features/bulk-operations-automation/COMPLETION_AUDIT.md) | Deep requirement-by-requirement audit of Bulk Operations, Groups, Workflows, Schedules, Retries & Monitoring (Sections 11.1–11.17) |
| **06 · State Mgmt** | [STATE_MANAGEMENT_IMPLEMENTATION_AUDIT.md](06-features/device-state-management/STATE_MANAGEMENT_IMPLEMENTATION_AUDIT.md) | Complete implementation audit of device connectivity (`Online`/`Checking`/`Offline`), reported vs. desired AC power state, power/network failure handling, timestamp separation, and firmware hardware limitations |
| **07 · Testing** | [TESTING_AUDIT_AND_GAPS.md](07-testing/TESTING_AUDIT_AND_GAPS.md) | Test configuration, live PHPUnit execution results (62/62 passing), independent test quality audit, prioritized testing-gap register |
| **07 · Testing** | [MANUAL_AND_HARDWARE_VERIFICATION_CHECKLIST.md](07-testing/MANUAL_AND_HARDWARE_VERIFICATION_CHECKLIST.md) | Complete screen UI verification matrix, manual browser QA checklist, and physical ESP32/IR hardware verification checklist |
| **08 · Quality & Security** | [QUALITY_SECURITY_PERFORMANCE_DEBT.md](08-quality-and-security/QUALITY_SECURITY_PERFORMANCE_DEBT.md) | Prioritized issue & technical debt register (Critical/High/Medium/Low), security audit, performance bottlenecks, Git history audit |
| **09 · Guidelines** | [DEVELOPMENT_AND_DOC_WORKFLOW.md](09-development-guidelines/DEVELOPMENT_AND_DOC_WORKFLOW.md) | Coding conventions, architectural constraints, testing rules, ongoing documentation workflow, Task Implementation Record template |
| **10 · Planning** | [IMPLEMENTATION_ROADMAP.md](10-planning/IMPLEMENTATION_ROADMAP.md) | Prioritized remediation & feature completion roadmap with Task IDs, dependencies, and acceptance criteria |
| **11 · History** | [PROJECT_HISTORY_AND_LOGS.md](11-history/PROJECT_HISTORY_AND_LOGS.md) | Changelog, Architecture Decision Log (ADRs), Issue Resolution Log, Audit History |
| **12 · Final Reports** | [EXECUTIVE_SUMMARY_AND_FINAL_REPORT.md](12-audit-reports/EXECUTIVE_SUMMARY_AND_FINAL_REPORT.md) | Executive summary, full project audit synthesis, and direct completion & next-steps assessment |

---

## Persistent Agent Context

A compact workspace rule file has also been created at `.agents/rules/project-knowledge.md` pointing future coding agents to this index and summarizing non-negotiable architectural and domain constraints without duplicating the full documentation.
