
<?php

require __DIR__ . "/config/db.php";

function h($value): string
{
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

function moneyLabel($amount, $currency): string
{
    if ($amount === null || $amount === "") {
        return "Not identified";
    }

    return h($currency ?: "Currency unknown") . " " .
        number_format((float)$amount, 2);
}

$id = filter_var(
    $_GET["id"] ?? null,
    FILTER_VALIDATE_INT
);

if (!$id || $id < 1) {
    http_response_code(400);
    exit("Invalid invoice ID.");
}

$stmt = $conn->prepare(
    "SELECT id, original_filename, mime_type, file_size,
            status, uploaded_at, vendor_name, invoice_number,
            invoice_date, due_date, currency, subtotal,
            tax_amount, total_amount, extraction_json,
            review_status, validation_flags, duplicate_of_id
     FROM invoices
     WHERE id = ?"
);

$stmt->bind_param("i", $id);
$stmt->execute();

$invoice = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$invoice) {
    http_response_code(404);
    exit("Invoice not found.");
}

$reviewMessage = $_GET["review_message"] ?? "";

$extracted = null;
$lineItems = [];
$uncertainFields = [];
$validationFlags = [];

$decodedValidationFlags = json_decode(
    (string)($invoice["validation_flags"] ?? ""),
    true
);

if (is_array($decodedValidationFlags)) {
    $validationFlags = array_values(
        array_filter(
            $decodedValidationFlags,
            static fn($flag): bool => is_string($flag) && $flag !== ""
        )
    );
}

if (!empty($invoice["extraction_json"])) {
    $extracted = json_decode(
        $invoice["extraction_json"],
        true
    );

    if (is_array($extracted)) {
        $lineItems = $extracted["line_items"] ?? [];
        $uncertainFields = $extracted["uncertain_fields"] ?? [];

        if (!is_array($lineItems)) {
            $lineItems = [];
        }

        if (!is_array($uncertainFields)) {
            $uncertainFields = [];
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Invoice Details #<?= (int)$invoice["id"] ?></title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <style>
        :root {
            --details-navy: #172554;
            --details-blue: #2563eb;
            --details-border: #dbe5f0;
            --details-muted: #64748b;
        }

        body {
            min-height: 100vh;
            background:
                radial-gradient(circle at top right, rgba(37, 99, 235, 0.12), transparent 34rem),
                #f5f7fb;
            color: #1e293b;
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif;
        }

        .details-shell {
            max-width: 1180px;
        }

        .details-hero {
            background: linear-gradient(135deg, #172554, #1d4ed8);
            border: 1px solid rgba(255, 255, 255, 0.12);
            border-radius: 1.25rem;
            box-shadow: 0 18px 45px rgba(30, 64, 175, 0.18);
            color: #fff;
            padding: 2rem;
        }

        .details-hero p {
            color: rgba(255, 255, 255, 0.78);
        }

        .details-back {
            border: 1px solid rgba(255, 255, 255, 0.28);
            border-radius: 0.75rem;
            background: rgba(255, 255, 255, 0.14);
            color: #fff;
            font-weight: 600;
            padding: 0.72rem 1.1rem;
            text-decoration: none;
        }

        .details-back:hover {
            background: rgba(255, 255, 255, 0.22);
            color: #fff;
        }

        .details-card {
            border: 1px solid var(--details-border);
            border-radius: 1rem;
            background: #fff;
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.06);
            overflow: hidden;
        }

        .details-card-header {
            border-bottom: 1px solid var(--details-border);
            padding: 1.25rem 1.5rem;
        }

        .details-card-header h2 {
            color: var(--details-navy);
            font-size: 1.12rem;
            font-weight: 750;
            margin: 0;
        }

        .details-card-body {
            padding: 1.5rem;
        }

        .file-summary {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 1rem;
        }

        .file-summary-item {
            border: 1px solid #e2e8f0;
            border-radius: 0.85rem;
            background: #f8fafc;
            min-width: 0;
            padding: 1rem;
        }

        .file-summary-label {
            color: var(--details-muted);
            display: block;
            font-size: 0.76rem;
            font-weight: 700;
            letter-spacing: 0.035em;
            margin-bottom: 0.35rem;
            text-transform: uppercase;
        }

        .file-summary-value {
            color: #334155;
            overflow-wrap: anywhere;
            word-break: break-word;
        }

        .field-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 1rem;
        }

        .detail-field {
            border: 1px solid #e2e8f0;
            border-radius: 0.85rem;
            background: #fff;
            padding: 1rem 1.1rem;
        }

        .detail-field-label {
            color: var(--details-muted);
            display: block;
            font-size: 0.76rem;
            font-weight: 700;
            letter-spacing: 0.035em;
            margin-bottom: 0.35rem;
            text-transform: uppercase;
        }

        .detail-field-value {
            color: #1e293b;
            font-size: 1rem;
            overflow-wrap: anywhere;
        }

        .total-field {
            border-color: #bfdbfe;
            background: #eff6ff;
        }

        .total-field .detail-field-value {
            color: #1d4ed8;
            font-size: 1.35rem;
            font-weight: 800;
        }

        .line-items-table {
            border: 1px solid #cbd5e1;
            border-collapse: separate;
            border-spacing: 0;
            border-radius: 0.75rem;
            overflow: hidden;
        }

        .line-items-table thead th {
            background: #eaf1fb;
            border-color: #94a3b8;
            color: #1e3a5f;
            font-size: 0.76rem;
            font-weight: 700;
            letter-spacing: 0.035em;
            text-transform: uppercase;
        }

        .line-items-table tbody tr:nth-child(odd) > * {
            background: #fff;
        }

        .line-items-table tbody tr:nth-child(even) > * {
            background: #eef3f9;
        }

        .line-items-table tbody td,
        .line-items-table thead th {
            padding: 0.85rem 1rem;
        }

        .notice-card {
            border: 0;
            border-radius: 0.9rem;
            box-shadow: 0 6px 18px rgba(15, 23, 42, 0.05);
            padding: 1.1rem 1.25rem;
        }

        .status-pill {
            border: 1px solid rgba(255, 255, 255, 0.22);
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.14);
            color: #fff;
            padding: 0.45rem 0.75rem;
        }

        @media (max-width: 767.98px) {
            .details-hero {
                padding: 1.35rem;
            }

            .details-back {
                width: 100%;
                text-align: center;
            }

            .file-summary,
            .field-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

<main class="container details-shell py-4 py-lg-5">

    <div class="details-hero d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
        <div>
            <span class="badge text-bg-light mb-2">Invoice record</span>
            <h1 class="h2 fw-bold mb-2">Invoice Details</h1>
            <p class="mb-0">
                Invoice #<?= (int)$invoice["id"] ?>
            </p>
        </div>

        <?php if ($reviewMessage !== ""): ?>
            <div class="alert alert-success notice-card" role="alert">
                <?= h($reviewMessage) ?>
            </div>
        <?php endif; ?>

        <a href="index.php" class="details-back">
            &larr; Back to dashboard
        </a>
    </div>

    <section class="details-card mb-4">
        <div class="details-card-header">
            <h2>Uploaded file</h2>
        </div>
        <div class="details-card-body">
            <div class="file-summary">
                <div class="file-summary-item">
                    <span class="file-summary-label">Filename</span>
                    <span class="file-summary-value"><?= h($invoice["original_filename"]) ?></span>
                </div>
                <div class="file-summary-item">
                    <span class="file-summary-label">File type</span>
                    <span class="file-summary-value"><?= h($invoice["mime_type"]) ?></span>
                </div>
                <div class="file-summary-item">
                    <span class="file-summary-label">Uploaded at</span>
                    <span class="file-summary-value"><?= h($invoice["uploaded_at"]) ?></span>
                </div>
                <div class="file-summary-item">
                    <span class="file-summary-label">Extraction status</span>
                    <span class="file-summary-value"><?= h($invoice["status"]) ?></span>
                </div>
            </div>
        </div>
    </section>

    <?php if ($invoice["status"] !== "extracted"): ?>

        <div class="alert alert-info notice-card">
            This invoice has not been successfully extracted yet.
            Return to the dashboard to run extraction.
        </div>

        <a href="index.php" class="btn btn-primary">
            Return to dashboard
        </a>

    <?php else: ?>

        <section class="details-card mb-4">
            <div class="details-card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h2>Extracted information</h2>
                <?php
                $reviewStatus = $invoice["review_status"] ?: "pending";
                $reviewStatusLabel = match ($reviewStatus) {
                    "approved" => "Approved",
                    "rejected" => "Rejected",
                    default => "Pending"
                };
                ?>
                <span class="status-pill text-bg-warning">
                        <?= h($reviewStatusLabel) ?>
                        <?= $reviewStatus === "pending"
                            ? "— Human review required"
                            : "" ?>
                    </span>
            </div>
            <div class="details-card-body">
                <div class="field-grid">
                    <div class="detail-field">
                        <span class="detail-field-label">Vendor name</span>
                        <div class="detail-field-value"><?= h($invoice["vendor_name"] ?: "Not identified") ?></div>
                    </div>
                    <div class="detail-field">
                        <span class="detail-field-label">Invoice number</span>
                        <div class="detail-field-value"><?= h($invoice["invoice_number"] ?: "Not identified") ?></div>
                    </div>
                    <div class="detail-field">
                        <span class="detail-field-label">Invoice date</span>
                        <div class="detail-field-value"><?= h($invoice["invoice_date"] ?: "Not identified") ?></div>
                    </div>
                    <div class="detail-field">
                        <span class="detail-field-label">Due date</span>
                        <div class="detail-field-value"><?= h($invoice["due_date"] ?: "Not identified") ?></div>
                    </div>
                    <div class="detail-field">
                        <span class="detail-field-label">Currency</span>
                        <div class="detail-field-value"><?= h($invoice["currency"] ?: "Not identified") ?></div>
                    </div>
                    <div class="detail-field">
                        <span class="detail-field-label">Subtotal</span>
                        <div class="detail-field-value"><?= h(moneyLabel($invoice["subtotal"], $invoice["currency"])) ?></div>
                    </div>
                    <div class="detail-field">
                        <span class="detail-field-label">Tax amount</span>
                        <div class="detail-field-value"><?= h(moneyLabel($invoice["tax_amount"], $invoice["currency"])) ?></div>
                    </div>
                    <div class="detail-field total-field">
                        <span class="detail-field-label">Total amount</span>
                        <div class="detail-field-value"><?= h(moneyLabel($invoice["total_amount"], $invoice["currency"])) ?></div>
                    </div>
                </div>
            </div>
        </section>

        <section class="details-card mb-4">
            <div class="details-card-header">
                <h2>Line items</h2>
            </div>
            <div class="details-card-body">

                <?php if (count($lineItems) > 0): ?>

                    <div class="table-responsive">
                        <table class="table line-items-table align-middle mb-0">

                            <thead class="table-light">
                                <tr>
                                    <th>Description</th>
                                    <th>Quantity</th>
                                    <th>Unit price</th>
                                    <th>Amount</th>
                                </tr>
                            </thead>

                            <tbody>
                            <?php foreach ($lineItems as $item): ?>
                                <?php if (is_array($item)): ?>
                                    <tr>
                                        <td><?= h($item["description"] ?? "Not identified") ?></td>
                                        <td><?= h($item["quantity"] ?? "Not identified") ?></td>
                                        <td><?= h($item["unit_price"] ?? "Not identified") ?></td>
                                        <td><?= h($item["amount"] ?? "Not identified") ?></td>
                                    </tr>
                                <?php endif; ?>
                            <?php endforeach; ?>
                            </tbody>

                        </table>
                    </div>

                <?php else: ?>

                    <p class="text-secondary mb-0">
                        No line items were returned. Check the original invoice manually.
                    </p>

                <?php endif; ?>

            </div>
        </section>

        <section class="details-card mb-4">
            <div class="details-card-header">
                <h2>Clerk decision</h2>
            </div>
            <div class="details-card-body">
                <p class="text-secondary">
                    Verify the original invoice and every warning before choosing
                    an action. A clerk decision does not replace the required
                    human review.
                </p>

                <div class="d-flex flex-wrap gap-2">
                    <form action="review_invoice.php" method="POST">
                        <input type="hidden" name="invoice_id" value="<?= (int)$invoice["id"] ?>">
                        <input type="hidden" name="decision" value="approve">
                        <button type="submit" class="btn btn-success">
                            Approve invoice
                        </button>
                    </form>

                    <form action="review_invoice.php" method="POST">
                        <input type="hidden" name="invoice_id" value="<?= (int)$invoice["id"] ?>">
                        <input type="hidden" name="decision" value="reject">
                        <button type="submit" class="btn btn-danger">
                            Reject invoice
                        </button>
                    </form>

                    <form action="review_invoice.php" method="POST">
                        <input type="hidden" name="invoice_id" value="<?= (int)$invoice["id"] ?>">
                        <input type="hidden" name="decision" value="pending">
                        <button type="submit" class="btn btn-warning">
                            Keep pending
                        </button>
                    </form>
                </div>
            </div>
        </section>

        <div class="alert alert-warning notice-card">
            <strong>Human review required.</strong>
            Compare these extracted values with the original invoice.
            AI extraction alone does not confirm the invoice is correct,
            detect every duplicate, or approve a payment.
        </div>

    <?php endif; ?>

</main>

<?php if (
    $invoice["status"] === "extracted" &&
    (
        count($validationFlags) > 0 ||
        count($uncertainFields) > 0
    )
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
                        Invoice review warnings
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
                        Please review these items before accepting the extracted invoice.
                    </p>
                    <?php if (count($validationFlags) > 0): ?>
                        <h3 class="h6">Validation warnings</h3>
                        <ul>
                            <?php foreach ($validationFlags as $flag): ?>
                                <li><?= h($flag) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>

                    <?php if (count($uncertainFields) > 0): ?>
                        <h3 class="h6">Fields requiring extra attention</h3>
                        <p class="text-secondary">
                            Gemini was uncertain about these fields. Compare each
                            item with the original invoice.
                        </p>
                        <ul class="mb-0">
                            <?php foreach ($uncertainFields as $field): ?>
                                <?php if (is_string($field) && trim($field) !== ""): ?>
                                    <li><strong><?= h(trim($field)) ?></strong></li>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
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

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    document.addEventListener("DOMContentLoaded", function () {
        const warningsModal = document.getElementById("validationWarningsModal");

        if (warningsModal && window.bootstrap) {
            new bootstrap.Modal(warningsModal).show();
        }
    });
</script>

</body>
</html>
