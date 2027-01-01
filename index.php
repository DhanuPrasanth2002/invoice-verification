
<?php

require __DIR__ . "/config/db.php";

$message = $_GET["message"] ?? "";
$error = $_GET["error"] ?? "";

$selectedInvoiceId = filter_var(
    $_GET["invoice_id"] ?? null,
    FILTER_VALIDATE_INT
);

// Fetch uploaded invoices and their extracted fields.
$sql = "SELECT id, original_filename, mime_type, file_size,
               status, uploaded_at, vendor_name, invoice_number,
               invoice_date, due_date, currency, subtotal,
               tax_amount, total_amount, extraction_json,
               review_status, validation_flags, duplicate_of_id
        FROM invoices
        ORDER BY id DESC";

$result = $conn->query($sql);
$invoices = $result->fetch_all(MYSQLI_ASSOC);

$totalInvoices = count($invoices);
$extractedCount = 0;
$pendingCount = 0;
$selectedValidationFlags = [];

foreach ($invoices as $invoice) {
    if (
        $selectedInvoiceId !== false &&
        (int)$invoice["id"] === $selectedInvoiceId &&
        $invoice["status"] === "extracted"
    ) {
        $decodedFlags = json_decode(
            (string)($invoice["validation_flags"] ?? ""),
            true
        );

        if (is_array($decodedFlags)) {
            $selectedValidationFlags = array_values(
                array_filter(
                    $decodedFlags,
                    static fn($flag): bool => is_string($flag) && $flag !== ""
                )
            );
        }
    }
}

foreach ($invoices as $invoice) {
    if ($invoice["status"] === "extracted") {
        $extractedCount++;
    }

    if (($invoice["review_status"] ?? "pending") === "pending") {
        $pendingCount++;
    }
}

function h($value): string
{
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

function formatFileSize(int $bytes): string
{
    if ($bytes >= 1024 * 1024) {
        return number_format($bytes / (1024 * 1024), 2) . " MB";
    }

    return number_format($bytes / 1024, 2) . " KB";
}

function moneyLabel($amount, $currency): string
{
    if ($amount === null || $amount === "") {
        return "Not identified";
    }

    return h($currency ?: "Currency unknown") . " " .
        number_format((float)$amount, 2);
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Invoice Verification Dashboard</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >
    <link
        href="https://cdn.datatables.net/2.1.8/css/dataTables.bootstrap5.min.css"
        rel="stylesheet"
    >

    <style>
        :root {
            --app-navy: #172554;
            --app-blue: #2563eb;
            --app-surface: #ffffff;
            --app-muted: #64748b;
            --app-border: #e2e8f0;
        }

        * {
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            background:
                radial-gradient(circle at top right, rgba(37, 99, 235, 0.10), transparent 34rem),
                #f5f7fb;
            color: #1e293b;
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif;
        }

        .app-container {
            max-width: 1320px;
        }

        .app-header {
            background: linear-gradient(135deg, var(--app-navy), #1d4ed8);
            border: 1px solid rgba(255, 255, 255, 0.12);
            border-radius: 1.25rem;
            box-shadow: 0 18px 45px rgba(30, 64, 175, 0.18);
            color: #fff;
            padding: 2rem;
        }

        .app-header p {
            color: rgba(255, 255, 255, 0.76);
        }

        .upload-jump {
            border: 1px solid rgba(255, 255, 255, 0.28);
            border-radius: 0.75rem;
            background: rgba(255, 255, 255, 0.14);
            color: #fff;
            padding: 0.72rem 1.1rem;
            font-weight: 600;
            text-decoration: none;
            transition: background 150ms ease, transform 150ms ease;
        }

        .upload-jump:hover {
            background: rgba(255, 255, 255, 0.22);
            color: #fff;
            transform: translateY(-1px);
        }

        .dashboard-card {
            border: 0;
            border-radius: 1rem;
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.06);
        }

        .summary-card {
            border: 1px solid var(--app-border);
            border-radius: 1rem;
            background: var(--app-surface);
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.05);
            height: 100%;
            overflow: hidden;
        }

        .summary-card::before {
            content: "";
            display: block;
            height: 4px;
            background: linear-gradient(90deg, #60a5fa, #2563eb);
        }

        .summary-card.success::before {
            background: linear-gradient(90deg, #34d399, #059669);
        }

        .summary-card.review::before {
            background: linear-gradient(90deg, #fbbf24, #d97706);
        }

        .summary-label {
            color: var(--app-muted);
            font-size: 0.82rem;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
        }

        .summary-value {
            color: var(--app-navy);
            font-size: 2rem;
            font-weight: 800;
            line-height: 1;
        }

        .section-card {
            border: 1px solid var(--app-border);
            border-radius: 1rem;
            background: var(--app-surface);
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.06);
            overflow: hidden;
        }

        .section-heading {
            border-bottom: 1px solid var(--app-border);
            padding: 1.25rem 1.5rem;
        }

        .section-heading h2 {
            color: var(--app-navy);
            font-size: 1.15rem;
            font-weight: 750;
            margin: 0;
        }

        .table {
            --bs-table-hover-bg: #f8fafc;
            margin: 0;
        }

        .table thead th {
            background: #f8fafc;
            border-bottom: 1px solid var(--app-border);
            color: #475569;
            font-size: 0.76rem;
            font-weight: 700;
            letter-spacing: 0.035em;
            padding: 0.9rem 1rem;
            text-transform: uppercase;
            white-space: nowrap;
        }

        .table tbody td {
            border-color: #edf2f7;
            padding: 1rem;
            vertical-align: middle;
        }

        #invoice-table tbody tr:nth-child(odd) > * {
            background-color: #ffffff;
        }

        #invoice-table tbody tr:nth-child(even) > * {
            background-color: #eef3f9;
        }

        #invoice-table tbody tr:hover > * {
            background-color: #e2e8f0;
        }

        .table .btn {
            border-radius: 0.65rem;
            font-size: 0.82rem;
            font-weight: 600;
        }

        .dataTables_wrapper {
            padding: 1.25rem 1.5rem 1.5rem;
        }

        #invoice-table {
            border: 1px solid #94a3b8;
            border-collapse: separate;
            border-spacing: 0;
            border-radius: 0.75rem;
            overflow: hidden;
        }

        #invoice-table thead th {
            border-top: 0;
            border-color: #94a3b8;
        }

        #invoice-table tbody td {
            border-color: #cbd5e1;
        }

        #invoice-table tbody tr:last-child td {
            border-bottom: 0;
        }

        .dataTables_wrapper .dataTables_filter,
        .dataTables_wrapper .dataTables_length {
            margin-bottom: 1rem;
        }

        .dataTables_wrapper .dataTables_filter input,
        .dataTables_wrapper .dataTables_length select {
            border: 1px solid #cbd5e1;
            border-radius: 0.65rem;
            padding: 0.45rem 0.65rem;
        }

        .dataTables_wrapper .dataTables_paginate .paginate_button {
            border-radius: 0.5rem !important;
            margin: 0 0.12rem;
        }

        .action-buttons {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 0.45rem;
            min-width: 190px;
        }

        .upload-card {
            background:
                linear-gradient(135deg, rgba(37, 99, 235, 0.04), rgba(30, 64, 175, 0.01)),
                #fff;
        }

        .upload-card .form-control {
            border-radius: 0.75rem;
            padding: 0.78rem 0.9rem;
        }

        .upload-card .btn {
            border-radius: 0.75rem;
            padding: 0.72rem 1.2rem;
        }

        .alert {
            border: 0;
            border-radius: 0.9rem;
            box-shadow: 0 6px 18px rgba(15, 23, 42, 0.05);
        }

        .filename {
            overflow-wrap: anywhere;
        }

        .footer-note {
            color: #64748b;
            max-width: 760px;
        }

        @media (max-width: 767.98px) {
            .app-header {
                padding: 1.35rem;
            }

            .upload-jump {
                width: 100%;
                text-align: center;
            }
        }
    </style>
</head>

<body>

<div class="container-fluid app-container py-4 py-lg-5">

    <!-- Page heading -->
    <div class="app-header d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
        <div>
            <span class="badge text-bg-light mb-2">Document workspace</span>
            <h1 class="h2 mb-2 fw-bold">Invoice Verification</h1>
            <p class="mb-0">
                Manage, extract and review supplier invoices.
            </p>
        </div>

        <a href="upload_invoice.php" class="upload-jump">
            + Upload Invoice
        </a>
    </div>

    <!-- Success and error messages -->
    <?php if ($message !== ""): ?>
        <div class="alert alert-success" role="alert">
            <?= h($message === "extracted"
                ? "Invoice extraction completed. Please review the extracted information."
                : ($message === "uploaded"
                    ? "Invoice uploaded successfully."
                    : $message)) ?>
        </div>

    <?php endif; ?>

    <?php if ($error !== ""): ?>
        <div class="alert alert-danger" role="alert">
            <?= h($error) ?>
        </div>
    <?php endif; ?>

    <?php if (
        $message === "extracted" &&
        count($selectedValidationFlags) > 0
    ): ?>
        <div
            class="modal fade"
            id="validationWarningsModal"
            tabindex="-1"
            aria-labelledby="validationWarningsModalLabel"
            aria-hidden="true"
        >
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content border-0 shadow-lg">
                    <div class="modal-header bg-warning-subtle">
                        <h2 class="modal-title fs-5" id="validationWarningsModalLabel">
                            Validation warnings
                        </h2>
                        <button
                            type="button"
                            class="btn-close"
                            data-bs-dismiss="modal"
                            aria-label="Close"
                        ></button>
                    </div>
                    <div class="modal-body">
                        <p class="text-secondary">
                            Review these items before accepting the extracted invoice.
                        </p>
                        <ul class="mb-0">
                            <?php foreach ($selectedValidationFlags as $flag): ?>
                                <li><?= h($flag) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <div class="modal-footer">
                        <button
                            type="button"
                            class="btn btn-warning"
                            data-bs-dismiss="modal"
                        >
                            Review invoice
                        </button>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Dashboard summary cards -->
    <div class="row g-3 mb-4">

        <div class="col-md-4">
            <div class="summary-card">
                <div class="card-body p-4">
                    <p class="summary-label mb-2">Total invoices</p>
                    <h2 class="summary-value mb-0"><?= $totalInvoices ?></h2>
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="summary-card success">
                <div class="card-body p-4">
                    <p class="summary-label mb-2">Successfully extracted</p>
                    <h2 class="summary-value mb-0"><?= $extractedCount ?></h2>
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="summary-card review">
                <div class="card-body p-4">
                    <p class="summary-label mb-2">Pending human review</p>
                    <h2 class="summary-value mb-0"><?= $pendingCount ?></h2>
                </div>
            </div>
        </div>

    </div>

    <!-- Uploaded invoices -->
    <div class="section-card mb-4">
        <div class="section-heading">
            <h2>Uploaded invoices</h2>
        </div>
        <div>

            <?php if ($totalInvoices === 0): ?>

                <div class="text-center text-secondary py-4">
                    No invoices uploaded yet. Upload your first invoice below.
                </div>

            <?php else: ?>

                <div class="table-responsive">
                    <table
                        id="invoice-table"
                        class="table table-hover align-middle"
                    >

                        <thead class="table-light">
                            <tr>
                                <th>ID</th>
                                <th>Filename</th>
                                <th>Vendor</th>
                                <th>Invoice number</th>
                                <th>Total</th>
                                <th>Extraction status</th>
                                <th>Review status</th>
                                <th>Action</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php foreach ($invoices as $invoice): ?>

                            <?php
                            $id = (int)$invoice["id"];
                            $isSelected = (
                                $selectedInvoiceId !== false &&
                                $selectedInvoiceId === $id
                            );

                            $lineItems = [];
                            $uncertainFields = [];

                            if (!empty($invoice["extraction_json"])) {
                                $decoded = json_decode(
                                    $invoice["extraction_json"],
                                    true
                                );

                                if (is_array($decoded)) {
                                    $lineItems = $decoded["line_items"] ?? [];
                                    $uncertainFields = $decoded["uncertain_fields"] ?? [];

                                    if (!is_array($lineItems)) {
                                        $lineItems = [];
                                    }

                                    if (!is_array($uncertainFields)) {
                                        $uncertainFields = [];
                                    }
                                }
                            }

                            $status = $invoice["status"] ?? "uploaded";
                            $reviewStatus = $invoice["review_status"] ?? "pending";
                            ?>

                            <tr>
                                <td><?= $id ?></td>

                                <td class="filename">
                                    <?= h($invoice["original_filename"]) ?>
                                    <br>
                                    <small class="text-secondary">
                                        <?= h($invoice["mime_type"]) ?>
                                        ·
                                        <?= h(formatFileSize(
                                            (int)$invoice["file_size"]
                                        )) ?>
                                    </small>
                                </td>

                                <td>
                                    <?= h($invoice["vendor_name"] ?: "Not extracted") ?>
                                </td>

                                <td>
                                    <?= h($invoice["invoice_number"] ?: "Not identified") ?>
                                </td>

                                <td>
                                    <?= h(moneyLabel(
                                        $invoice["total_amount"],
                                        $invoice["currency"]
                                    )) ?>
                                </td>

                                <td>
                                    <?php if ($status === "extracted"): ?>
                                        <span class="badge text-bg-success">
                                            Extracted
                                        </span>
                                    <?php elseif ($status === "uploaded"): ?>
                                        <span class="badge text-bg-secondary">
                                            Uploaded
                                        </span>
                                    <?php else: ?>
                                        <span class="badge text-bg-secondary">
                                            <?= h($status) ?>
                                        </span>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <?php
                                    $reviewBadgeClass = match ($reviewStatus) {
                                        "approved" => "text-bg-success",
                                        "rejected" => "text-bg-danger",
                                        "pending" => "text-bg-warning",
                                        default => "text-bg-secondary"
                                    };
                                    ?>
                                    <span class="badge <?= $reviewBadgeClass ?>">
                                        <?= h($reviewStatus) ?>
                                    </span>
                                </td>

                                <td>
                                    <div class="action-buttons">
                                        <?php if (
                                            $reviewStatus === "approved"
                                        ): ?>
                                            <span class="badge text-bg-success">
                                                Approved
                                            </span>
                                        <?php elseif (
                                            $reviewStatus === "rejected"
                                        ): ?>
                                            <span class="badge text-bg-danger">
                                                Rejected
                                            </span>
                                        <?php elseif (
                                            $status === "uploaded"
                                        ): ?>
                                            <form
                                                action="run_extraction.php"
                                                method="POST"
                                                class="m-0"
                                            >
                                                <input
                                                    type="hidden"
                                                    name="invoice_id"
                                                    value="<?= $id ?>"
                                                >
                                                <button
                                                    type="submit"
                                                    class="btn btn-sm btn-primary"
                                                >
                                                    Extract Invoice
                                                </button>
                                            </form>
                                        <?php elseif (
                                            $status === "failed"
                                        ): ?>
                                            <form
                                                action="run_extraction.php"
                                                method="POST"
                                                class="m-0"
                                            >
                                                <input
                                                    type="hidden"
                                                    name="invoice_id"
                                                    value="<?= $id ?>"
                                                >
                                                <button
                                                    type="submit"
                                                    class="btn btn-sm btn-danger"
                                                >
                                                    Retry Extraction
                                                </button>
                                            </form>
                                        <?php elseif (
                                            $status === "extracted" &&
                                            count(
                                                json_decode(
                                                    (string)($invoice["validation_flags"] ?? ""),
                                                    true
                                                ) ?: []
                                            ) > 0
                                        ): ?>
                                            <a
                                                href="invoice_details.php?id=<?= $id ?>"
                                                class="btn btn-sm btn-warning"
                                            >
                                                Review Warnings
                                            </a>
                                        <?php elseif (
                                            $status === "extracted"
                                        ): ?>
                                            <a
                                                href="invoice_details.php?id=<?= $id ?>"
                                                class="btn btn-sm btn-primary"
                                            >
                                                Review Invoice
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                        </tbody>
                    </table>
                </div>

            <?php endif; ?>

        </div>
    </div>

    <p class="footer-note small mt-4 mx-auto text-center">
        AI-extracted information may be incorrect. Every invoice requires
        appropriate human verification. Duplicate detection and arithmetic
        validation have not yet been implemented.
    </p>

</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/2.1.8/js/dataTables.min.js"></script>
<script src="https://cdn.datatables.net/2.1.8/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    document.addEventListener("DOMContentLoaded", function () {
        const warningsModal = document.getElementById("validationWarningsModal");

        if (warningsModal && window.bootstrap) {
            new bootstrap.Modal(warningsModal).show();
        }

        if (window.DataTable) {
            new DataTable("#invoice-table", {
                pageLength: 10,
                lengthMenu: [
                    [5, 10, 15, 20, 25, 50, -1],
                    [5, 10, 15, 20, 25, 50, "All"]
                ],
                order: [[0, "desc"]],
                columnDefs: [
                    { orderable: false, targets: 7 }
                ],
                language: {
                    search: "Search invoices:",
                    emptyTable: "No invoices uploaded yet."
                }
            });
        }
    });
</script>

</body>
</html>
