
<?php

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    exit("Please select an invoice from the dashboard.");
}

$invoiceId = filter_var(
    $_POST["invoice_id"] ?? null,
    FILTER_VALIDATE_INT
);

if (!$invoiceId || $invoiceId < 1) {
    http_response_code(400);
    exit("Invalid invoice ID.");
}

require __DIR__ . "/config/db.php";

$stmt = $conn->prepare(
    "UPDATE invoices
     SET status = 'failed'
     WHERE id = ?"
);
$stmt->bind_param("i", $invoiceId);
$stmt->execute();
$stmt->close();

// Pass the selected invoice ID to the existing extraction code.
$_POST["invoice_id"] = (string) $invoiceId;

// Capture the extraction output instead of displaying it immediately.
ob_start();
require __DIR__ . "/extract_invoice.php";
$output = ob_get_clean();

// If extraction failed, show the error for debugging.
if (http_response_code() >= 400) {
    echo htmlspecialchars(
        $output,
        ENT_QUOTES,
        "UTF-8"
    );
    exit;
}

// On success, return to the dashboard.
header(
    "Location: index.php?message=extracted&invoice_id="
    . $invoiceId
);
exit;
