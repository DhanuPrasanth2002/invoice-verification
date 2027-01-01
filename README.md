# The Invoice That Almost Got Paid: DHANU PRASANTH M

## The problem, in my words

A PHP/MySQL invoice verification application that accepts PDF, JPG, and PNG
files, stores them outside the web-accessible project directory, extracts invoice
data with Google Gemini, and presents the results for human review.

## What I built and how to run it

- Upload PDF, JPG, and PNG invoices up to 10 MB.
- Store uploaded files in a private filesystem directory.
- Save invoice metadata and extraction results in MySQL.
- Extract vendor, invoice number, dates, currency, financial totals, line items,
  and uncertain fields.
- Run deterministic validation for required fields, arithmetic, uncertain AI
  fields, line-item arithmetic, and possible duplicates.
- Display validation warnings on the dashboard and invoice details page.
- Require human review before any payment decision.

## Requirements

- PHP with MySQLi and cURL extensions
- Apache/XAMPP
- MySQL
- Google Gemini API access
- Writable private storage directory:
  `C:\xampp\htdocs\invoice-verification-storage`

## Configuration

Set `GEMINI_API_KEY` and, optionally, `GEMINI_MODEL` in the environment.
The application defaults to `gemini-3.5-flash-lite`.

The database settings are in `config/db.php`. The current development
configuration expects:

- Host: `localhost`
- Database: `invoice_verification`
- User: `root`
- Password: blank

Create the `invoices` table and required columns before using the application.
The exact database schema is not included in this project directory and must be
available in the deployed database.

## Usage

1. Open `upload_invoice.php` and select a PDF, JPG, or PNG invoice.
2. Return to `index.php` and select **Extract invoice**.
3. Review warnings and extracted values.
4. Open **View details** for line items and uncertain fields.
5. Compare the extraction with the original invoice before making a payment
   decision.
6. Choose **Approve invoice**, **Reject invoice**, or **Keep pending** on the
   details page. These actions update the invoice's `review_status`; they do
   not perform or authorize a payment.

## Questions I asked (and the answers), and questions I'd still ask

The following questions require council/project-owner answers. They are
recorded here to make the unresolved decisions explicit; no answer has been
provided or inferred. The "Answer" column is intentionally marked as unavailable.

| Question | Answer | Status |
| --- | --- | --- |
| What database schema and migration/versioning process should be used across environments? | Not provided | Awaiting council answer |
| Should duplicate detection include fuzzy matching, normalized address or tax identifiers, and configurable similarity thresholds? | Not provided | Awaiting council answer |
| Should validation warnings prevent extraction completion, or remain advisory warnings? | Not provided | Awaiting council answer |
| Which currency and rounding rules should apply for non-USD invoices? | Not provided | Awaiting council answer |
| Should uploaded and extracted documents be retained indefinitely, or should there be retention/deletion policies? | Not provided | Awaiting council answer |
| Should human review update a formal review status or add reviewer comments/audit history? | Not provided | Awaiting council answer |

## Assumptions

These assumptions are documented for implementation and testing until the
council/project owner confirms or replaces them.

- Gemini extraction is advisory and may contain errors.
- Human review is always required; the application neither approves nor rejects
  payment.
- Duplicate detection identifies **possible** duplicates, not every duplicate.
- Exact normalized vendor/invoice-number matches are considered a possible
  duplicate, while spelling and formatting variations may be missed.
- A one-penny tolerance is acceptable for financial arithmetic comparisons.
- Invoice values are stored in MySQL and extraction JSON is retained for detail
  and validation.
- Uploaded files are limited to PDF, JPG, PNG, and 10 MB.
- The private storage directory exists and is writable.
- Gemini API credentials are available through environment variables.

## How I checked it works

### Verification Log

This section records the evidence from the local test environment. The database
state and application behavior were checked through the running PHP pages;
invoice extraction was performed with Gemini.

### Syntax and application checks

| Check | Result |
| --- | --- |
| PHP syntax: `index.php` | Passed |
| PHP syntax: `upload.php` | Passed |
| PHP syntax: `upload_invoice.php` | Passed |
| PHP syntax: `extract_invoice.php` | Passed |
| PHP syntax: `validate_invoice.php` | Passed |
| PHP syntax: `invoice_details.php` | Passed |
| Application dashboard HTTP check | HTTP 200 |

### Warning display

- Confirmed `validation_flags` contains JSON warnings in stored invoice records.
- Confirmed dashboard URLs of the form
  `index.php?message=extracted&invoice_id=<id>` render warning messages when
  flags exist.
- Confirmed `invoice_details.php?id=<id>` renders the same validation warnings.
- Confirmed invoices with an empty warning array do not show a warning section.
- The extraction redirect preserves the selected invoice ID.

### Line-item extraction

- Confirmed Gemini prompt requests `line_items`.
- Confirmed extracted JSON is stored in `extraction_json`.
- Confirmed `invoice_details.php` displays line-item sections and table rows.
- Confirmed stored test records rendered 1–2 line-item rows.
- Confirmed invoices without usable line items show the no-line-items message.

### Line-item arithmetic

- Added validation for `quantity × unit_price = amount`.
- Added validation that valid line-item amounts add up to subtotal.
- Used a 0.01 tolerance to allow ordinary currency rounding.
- Invalid or missing required values do not produce a false arithmetic pass.

### Five-invoice verification results

The five supplied sample PDFs were uploaded and extracted through the application
on 2027-01-01. Observed database/invoice IDs were 5–9.

| Sample | Measured extraction result | Measured validation result |
| --- | --- | --- |
| `01_clean_invoice.pdf` | Vendor: Northstar Office Supplies Ltd.; invoice number: NS-2026-1042; dates: 2026-12-15 and 2027-01-14; currency: GBP; subtotal: 210.00; tax: 42.00; total: 252.00; 2 line items extracted. | No arithmetic mismatch. The application reported a possible duplicate of invoice ID 1 because an earlier record has the same normalized vendor and invoice number. |
| `02_possible_duplicate.pdf` | Vendor: Northstar Office Supplies Ltd.; invoice number: NS-2026-1042; dates: 2026-12-15 and 2027-01-14; currency: GBP; subtotal: 210.00; tax: 42.00; total: 252.00; 2 line items extracted. | Possible duplicate of invoice ID 1. |
| `03_total_mismatch.pdf` | Vendor: Harbour Cleaning Services; invoice number: HCS-7781; dates: 2026-12-18 and 2027-01-17; currency: GBP; subtotal: 550.00; tax: 110.00; total: 700.00; 2 line items extracted. | `Subtotal plus tax does not match invoice total` (550.00 + 110.00 = 660.00, printed total = 700.00). A possible duplicate of invoice ID 4 was also reported from the existing database. |
| `04_missing_invoice_number.pdf` | Vendor: Greenfield Grounds Maintenance; invoice number not identified; date: 2026-12-20; due date: 2027-01-19; currency: GBP; subtotal: 250.00; tax: 50.00; total: 300.00; 1 line item extracted. | `Missing invoice number`; `AI could not confidently extract field: invoice_number`. The application did not invent an invoice number. |
| `05_blurry_uncertain_fields.pdf` | Vendor: Metro Equipment Hire; invoice number: MEH-20?6-88; invoice date and due date not identified; currency: GBP; subtotal: 280.00; tax: 56.00; total: 336.00; 2 line items extracted. | `Missing invoice date`; uncertainty warnings for invoice number, invoice date, and due date; `Line item 2 has a missing or invalid quantity`. The unclear delivery quantity was displayed as “Not identified”. |

The clean invoice and duplicate invoice both produced valid-looking extracted
values and balanced line-item arithmetic. The mismatch, missing-number, and
ambiguous invoices produced the expected review warnings. Duplicate warnings
must be interpreted against existing database records; they are possible
duplicates rather than definitive payment blocks.

### Uncertain fields

- Confirmed Gemini extraction JSON is read for `uncertain_fields`.
- Confirmed uncertain fields are shown in a prominent alert on the invoice
  details page.
- Confirmed the interface directs the clerk to compare uncertain fields with the
  original invoice.

### Duplicate detection

- Confirmed duplicate detection compares normalized vendor and invoice number
  values.
- Result is treated as **possible duplicate** detection, not guaranteed
  duplicate detection.
- Human review remains mandatory before payment.
- Spelling, punctuation, OCR, and formatting variations may still evade the
  current exact normalized comparison.

### Remaining verification

- Test extraction against a range of real invoices and compare every extracted
  field with source documents.
- Test invoice-number and vendor variations that should be detected or rejected.
- Test currency and rounding behavior across different invoice formats.
- Verify database migrations/schema in a clean environment.
- Test upload failure, oversized-file, invalid-type, and storage-permission cases.

## How I used AI tools

- Gemini was used by the application to extract invoice fields from uploaded
  PDFs and images.
- Copilot SDK in VS Code was used to inspect, test, and document the project.
- AI suggestions were treated as provisional: PHP syntax, HTTP responses,
  database-backed extraction results, warning rendering, and sample-PDF outcomes
  were checked in the running application.
- AI does not approve or reject invoices and does not replace clerk review.

## What I'd do next with more time

- Add a formal database migration/schema file and seed/configuration instructions.
- Add automated tests for upload, extraction parsing, validation, and review
  decisions.
- Improve duplicate detection with configurable fuzzy matching and vendor
  identifiers.
- Add clerk identity, review timestamps, comments, and audit history.
- Add an original-document preview beside extracted fields.
- Add invoice retention/deletion controls.
- Add deployment configuration and a production-secret setup process.
- Record a 3–5 minute walkthrough and publish it.

## Demo: Not available

Local testing was performed at `http://localhost/invoice-verification`.
A public live link and 3–5 minute demo recording were not available in this
environment.
