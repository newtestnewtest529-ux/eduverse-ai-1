# EduVerse AI architecture baseline

## Product scope

The target is a multi-tenant education platform serving schools, higher education, coaching providers, and corporate learning. This repository is an initial student-facing UI and backend foundation. It does not implement the full target scope yet.

## Proposed application boundaries

| Boundary | Responsibilities |
| --- | --- |
| Identity and access | Authentication, tenant membership, roles, permissions, session and security events |
| Tenant administration | Branding, domains, settings, integrations, quotas, and tenant lifecycle |
| Academic operations | Admissions, people, academic years, classes, subjects, attendance, fees, exams, and reports |
| Learning | Courses, lessons, content, enrollments, progress, assignments, quizzes, and certificates |
| AI services | Provider adapters, policy checks, usage accounting, tutor sessions, evaluation, and recommendations |
| Platform services | Notifications, files, search, audit events, background jobs, and observability |

CodeIgniter controllers should validate HTTP input and map requests to application services. Services enforce business rules and tenant scope. Repositories own persistence. Tenant context must come from authenticated membership or trusted host mapping and must be applied to every tenant-owned query. Never trust a tenant ID supplied by a client as authorization.

## Data isolation and security

Tenant-owned rows carry `tenant_id`. Composite indexes start with `tenant_id` where queries are tenant scoped. Cross-tenant reads and writes must be denied by default. Passwords use the framework password hashing facilities. Secrets belong in deployment secret storage. Audit records capture actor, tenant, action, entity, and time without recording credentials or sensitive payloads.

## Current executable access slice

`POST /api/v1/auth/register` creates a new tenant and its organization owner in one database transaction. Existing tenant slugs cannot be used to self-register. `POST /api/v1/auth/login` issues a random 256-bit bearer token. The database stores only its SHA-256 hash. `ApiAuthFilter` requires both a bearer token and `X-Tenant-Slug`, checks active membership, and rejects revoked or expired sessions. The course API always applies the resolved tenant ID to reads, writes, updates, and deletes.

This is a narrow initial vertical slice. The `roles`, `permissions`, and membership role tables exist, but permission checks outside the course owner/teacher policy are still pending.

## First schema slice

The initial migration creates `tenants`, `users`, `tenant_memberships`, `courses`, and `audit_logs`. The complete product schema still needs separate migrations for academic structures, student and guardian profiles, enrollment, course content, assessment, attendance, finance, communication, billing, and AI usage. Schema changes require reversible migrations and tenant-scoped indexes.

## Deployment direction

The local Compose file provides an application container and MySQL 8.4. Production deployment still needs a hardened web server, TLS termination, managed database backups, secret management, Redis and queue workers, object storage, monitoring, restore drills, and CI security checks.

## Native application clients

Android and iOS clients will consume the same versioned REST APIs as the web client. Current authenticated requests require an opaque bearer session and X-Tenant-Slug. API business rules and account isolation execute on the server. Native clients should use resource identifiers from API responses and implement their own navigation. Agenda events expose starts_at and ends_at as RFC3339 instants when known, all_day, inclusive start_date and end_date for holidays, and resource.type and resource.id. The response metadata carries the workspace timezone. Legacy wall times without a unique instant return null instants and retain local values. The web dashboard now consumes agenda and home responses for its previews. Native app implementation, secure platform credential storage integration, token lifecycle review, offline synchronization, native push, and complete request and response contracts across all modules require further work.
