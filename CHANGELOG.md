# Changelog

All notable changes to arabic-pdf-kit are listed here.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [0.1.1] - 2026-12-11

### Fixed

- `{nb}`, `{nbpg}`, `{PAGENO}`, `{DATE ...}` and `{colsum}` in your own text (an invoice number, a name, a note, the footer) are printed as typed. mPDF used to replace them with page numbers or dates.

### Changed

- The arabic-kit code in `src/ArabicKit/` is arabic-kit v0.1.2 (it was 0.1.0). It brings the fixes of arabic-kit 0.1.1 and 0.1.2: Hijri dates in any time zone, JavaScript-equal whitespace, direction marks inside numbers, checks of custom currency nouns, a decimal comma is an error, and «مائة ألف وألف» for 101,000. The files differ from arabic-kit only in the namespace line, and a test checks each file against the sha256 of the original.
- CI also runs the tests on Windows with PHP 8.1. Dependabot no longer proposes new major versions of the GitHub Actions.
- `scripts/readme-check.mjs` is the version from repo-starter 0.1.1.

## [0.1.0] - 2026-12-11

### Added

- Invoice, quote, receipt and certificate templates in Arabic, English or both.
- Amount in words, Hijri date, Latin or Arabic digits, logo and colour.
- QR code with any text, or the five-field ZATCA simplified-invoice QR.
- `fromHtml()` for your own pages with the same Arabic font setup.
