<?php

require __DIR__ . "/config/db.php";

function redirectToDetails(int $invoiceId, string $message): void
{
    header(
        "Location: invoice_details.php?id=" .
        $invoiceId .
        "&review_message=" .
        urlencode($message)
    );
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    exit("Method not allowed.");
}

$invoiceId = filter_var(
    $_POST["invoice_id"] ?? null,
    FILTER_VALIDATE_INT
);

$decision = $_POST["decision"] ?? "";

$allowedDecisions = [
    "approve" => "approved",
    "reject" => "rejected",
    "pending" => "pending"
];

if (!$invoiceId || $invoiceId < 1) {
    http_response_code(400);
    exit("Invalid invoice ID.");
}

if (!array_key_exists($decision, $allowedDecisions)) {
    http_response_code(400);
    exit("Invalid review decision.");
}

$stmt = $conn->prepare(
    "SELECT id, status
     FROM invoices
     WHERE id = ?"
);
$stmt->bind_param("i", $invoiceId);
$stmt->execute();
$invoice = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$invoice) {
    http_response_code(404);
    exit("Invoice not found.");
}

if ($invoice["status"] !== "extracted") {
    http_response_code(409);
    exit("Only extracted invoices can be reviewed.");
}

$reviewStatus = $allowedDecisions[$decision];

$stmt = $conn->prepare(
    "UPDATE invoices
     SET review_status = ?
     WHERE id = ?"
);
$stmt->bind_param("si", $reviewStatus, $invoiceId);
$stmt->execute();
$stmt->close();

redirectToDetails($invoiceId, "Invoice " . $reviewStatus . ".");
