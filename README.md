# UniOps ERP

**UniOps ERP** is a next-generation higher-education enterprise resource planning platform built on Laravel, Inertia.js, React, and PostgreSQL.

Designed for multi-campus universities, collegiate trusts, and higher-education institutions, UniOps ERP combines multi-tenant isolation, granular two-axis role-and-scope authorization, modular plugin packages, double-entry financial integrity, and automated operational intelligence.

---

## Foundational Architecture (Tier 0)

1. **Institutional Hierarchy & Tenancy (`Modules/UniOpsInstitutionalHierarchy`)**
   - Multi-tier institutional hierarchy: **University / Trust $\to$ Campus $\to$ School / Faculty $\to$ Department**.
   - Multi-tenant mapping: University / Trust maps to legal Organization tenant, Campus maps to operational Workspaces.

2. **Security, RBAC & Multi-Campus Access Control (`Modules/UniOpsSecurityRbac`)**
   - Two-axis authorization engine: **ROLE (WHAT)** $\times$ **ORGANISATIONAL SCOPE (WHERE)**.
   - Hierarchical downward scope inheritance and continuous server-side context revalidation.
   - Cross-campus IDOR protections, extensible plugin permission registry, and audit ledger.

3. **Core Business & ERP Engines**
   - Double-entry general ledger, monotonic sequence concurrency, transactional inventory ledger, POS, HRM / Payroll, CRM, Project Management, and signed Webhooks.

---

## Technology Stack

- **Backend:** PHP 8.4, Laravel 13, PostgreSQL 17 / SQLite, Redis 7
- **Frontend:** React 19, TypeScript, Inertia.js v3, Tailwind CSS v4, Lucide Icons
- **Modular Packaging:** `nwidart/laravel-modules` with cryptographically verified package installer

---

## Getting Started

```bash
# Install dependencies
composer install
npm install

# Configure environment
cp .env.example .env
php artisan key:generate

# Run migrations
php artisan migrate

# Start development
npm run dev
php artisan serve
```

---

## Quality Assurance & Testing

```bash
# Execute test suite
php artisan test

# Verify PostgreSQL and Redis integration
php artisan test --configuration phpunit.pgsql.xml

# Check code formatting
vendor/bin/pint --test

# Type-check and build frontend
npm run lint
npm run build
```
