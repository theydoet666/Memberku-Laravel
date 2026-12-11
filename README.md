# MEMBERKU

Platform **Membership & Loyalty Multi-Usaha** (SaaS multi-tenant) berbasis Laravel + MySQL, dengan UI Blade/Livewire + Tailwind.

> Status: **Phase 00 — Repository & Environment Audit selesai.** Aplikasi Laravel belum dibuat; implementasi dimulai pada Phase 01.

## Dokumen

| Dokumen | Isi |
|---|---|
| [`PRD.md`](PRD.md) | Requirement produk, persona, business rules, acceptance criteria |
| [`AGENT.md`](AGENT.md) | Aturan kerja agent/developer, keamanan, arsitektur |
| [`docs/DATABASE.md`](docs/DATABASE.md) | Desain database & aturan integritas |
| [`docs/ERD.md`](docs/ERD.md) | Entity relationship diagram |
| [`docs/database_schema.sql`](docs/database_schema.sql) | Baseline DDL MySQL 8 (referensi; bukan pengganti migration) |
| [`docs/ROADMAP.md`](docs/ROADMAP.md) | Rencana phase 00–11 |
| [`docs/PROMPTS_OPENCODE.md`](docs/PROMPTS_OPENCODE.md) | Prompt kerja per phase |
| [`docs/ENVIRONMENT_REPORT.md`](docs/ENVIRONMENT_REPORT.md) | Hasil audit environment aktual |
| [`docs/TECHNICAL_DECISIONS.md`](docs/TECHNICAL_DECISIONS.md) | Keputusan stack, arsitektur, tenant isolation, testing |
| [`docs/PHASE_CHECKLIST.md`](docs/PHASE_CHECKLIST.md) | Checklist & status tiap phase |

## Stack yang disepakati

- Laravel **12.77.x** (PHP 8.3)
- Laravel Livewire starter kit v1.0.1 (Livewire + Tailwind + Flux free)
- MySQL **8.4.3**, InnoDB, `utf8mb4`
- PHPUnit 11, Laravel Pint
- Queue/cache/session: database driver (lokal)

## Catatan penting

- `docs/database_schema.sql` adalah baseline DDL MySQL 8 (referensi). Migration Laravel tetap sumber skema yang dieksekusi; baseline memerlukan review (composite tenant FK, CHECK saldo, lot expiry) seperti tercatat di `docs/TECHNICAL_DECISIONS.md`.
- Jangan commit `.env` atau kredensial. Gunakan `.env.example`.
- Jangan menjalankan `migrate:fresh`, `db:wipe`, atau operasi destruktif lain tanpa persetujuan.

## Mulai dari mana

1. Baca `PRD.md` dan `AGENT.md`.
2. Baca `docs/TECHNICAL_DECISIONS.md`.
3. Ikuti `docs/PHASE_CHECKLIST.md`; kerjakan satu phase per instruksi.
