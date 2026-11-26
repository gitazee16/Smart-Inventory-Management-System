# Dokumentasi SMARTA

Kumpulan dokumen teknis proyek **SMARTA — Inventory Management System**. Kembali ke [README utama](../README.md).

## Urutan baca yang disarankan

1. [`PROJECT_PLAN.md`](PROJECT_PLAN.md) — mulai dari sini untuk memahami masalah, ruang lingkup, dan keputusan desain.
2. [`DATABASE_DESIGN.md`](DATABASE_DESIGN.md) — ERD, skema tabel, index, dan aturan integritas data.
3. [`FEATURE_MATRIX.md`](FEATURE_MATRIX.md) — fitur per modul dan hak akses Admin/Staff.
4. [`IMPLEMENTATION_ROADMAP.md`](IMPLEMENTATION_ROADMAP.md) — 10 fase pengerjaan beserta statusnya.
5. [`TEST_REPORT.md`](TEST_REPORT.md) — lingkungan uji, 1037 assertion, dan temuan yang diperbaiki.
6. [`DEPLOYMENT_FILES.md`](DEPLOYMENT_FILES.md) — berkas yang boleh dan tidak boleh dipublikasikan beserta alasannya.

## Ringkasan dokumen

| Dokumen | Isi | Cocok dibaca oleh |
|---|---|---|
| [`PROJECT_PLAN.md`](PROJECT_PLAN.md) | Latar belakang, tujuan, ruang lingkup, kebutuhan fungsional/non-fungsional, keputusan desain. | Semua pembaca |
| [`DATABASE_DESIGN.md`](DATABASE_DESIGN.md) | Diagram relasi (mermaid), detail tabel, index, dan invariant stok/ledger. | Developer, DBA |
| [`FEATURE_MATRIX.md`](FEATURE_MATRIX.md) | Matriks fitur dan kapabilitas per role. | Product, QA |
| [`IMPLEMENTATION_ROADMAP.md`](IMPLEMENTATION_ROADMAP.md) | Rencana per fase, deliverable, kriteria selesai. | Developer, manajer proyek |
| [`TEST_REPORT.md`](TEST_REPORT.md) | Cara menjalankan uji, rincian hasil per suite, dan catatan perbaikan. | QA, reviewer |
| [`DEPLOYMENT_FILES.md`](DEPLOYMENT_FILES.md) | Klasifikasi berkas publik/internal/rahasia dan cara membangun paket rilis. | Operator, DevOps |

## Tangkapan layar

Gambar di folder [`screenshots/`](screenshots/) dipakai oleh README utama: halaman login, dashboard (desktop dan mobile), daftar barang, dan form transaksi stok.

## Catatan

- Jumlah assertion pada [`TEST_REPORT.md`](TEST_REPORT.md) mengacu pada hasil terakhir: **1037 PASS / 0 FAIL**.
- [`DEPLOYMENT_FILES.md`](DEPLOYMENT_FILES.md) merujuk skrip [`deploy/manifest.php`](../deploy/manifest.php) dan [`deploy/build_release.php`](../deploy/build_release.php).
