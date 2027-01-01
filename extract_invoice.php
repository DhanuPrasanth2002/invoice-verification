
<?php
require __DIR__ . "/config.php";
require __DIR__ . "/config/db.php";
require_once __DIR__ . "/validate_invoice.php";
header("Content-Type: text/plain; charset=utf-8");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    exit("Please submit an invoice using POST.");
}

$invoiceId = filter_var(
    $_POST["invoice_id"] ?? null,
    FILTER_VALIDATE_INT
);

if (!$invoiceId || $invoiceId < 1) {
    http_response_code(400);
    exit("Invalid invoice ID.");
}

// Find the uploaded invoice in the database.
$stmt = $conn->prepare(
    "SELECT id, original_filename, storage_key, mime_type
     FROM invoices WHERE id = ?"
);
$stmt->bind_param("i", $invoiceId);
$stmt->execute();
$invoice = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$invoice) {
    http_response_code(404);
    exit("Invoice not found.");
}

// Build the private storage path.
$storageDirectory = "C:\\xampp\\htdocs\\invoice-verification-storage";
$storageDirectory = realpath($storageDirectory);

if ($storageDirectory === false) {
    http_response_code(500);
    exit("Invoice storage folder not found.");
}

$filePath = realpath(
    $storageDirectory . DIRECTORY_SEPARATOR . $invoice["storage_key"]
);

if (
    $filePath === false ||
    dirname($filePath) !== $storageDirectory ||
    !is_file($filePath)
) {
    http_response_code(404);
    exit("Stored invoice file not found.");
}

$allowedTypes = [
    "application/pdf",
    "image/jpeg",
    "image/png"
];

if (!in_array($invoice["mime_type"], $allowedTypes, true)) {
    http_response_code(400);
    exit("Unsupported invoice file type.");
}

if (filesize($filePath) > 10 * 1024 * 1024) {
    http_response_code(400);
    exit("Invoice exceeds the 10 MB processing limit.");
}

if (GEMINI_API_KEY === "") {
    http_response_code(500);
    exit("Gemini API key is not configured.");
}

// Read the invoice and encode it for Gemini.
$fileData = file_get_contents($filePath);

if ($fileData === false) {
    http_response_code(500);
    exit("Could not read invoice file.");
}

$prompt = <<<'PROMPT'
Extract invoice information from this document.

Return ONLY valid JSON with these fields:
{
  "vendor_name": "string or null",
  "invoice_number": "string or null",
  "invoice_date": "YYYY-MM-DD or null",
  "due_date": "YYYY-MM-DD or null",
  "currency": "currency code or null",
  "line_items": [
    {
      "description": "string",
      "quantity": number or null,
      "unit_price": number or null,
      "amount": number or null
    }
  ],
  "subtotal": number or null,
  "tax_amount": number or null,
  "total_amount": number or null,
  "uncertain_fields": ["field names that are unreadable or uncertain"]
}

Rules:
- Do not guess missing or unreadable information.
- Use null when a value cannot be established.
- Preserve the invoice number exactly as printed.
- Use ISO dates only when the date is clear and unambiguous.
- Use numeric values without currency symbols.
- Do not assume the currency if it is not shown.
- Do not treat the invoice as approved for payment.
PROMPT;

$payload = [
    "contents" => [
        [
            "parts" => [
                ["text" => $prompt],
                [
                    "inline_data" => [
                        "mime_type" => $invoice["mime_type"],
                        "data" => base64_encode($fileData)
                    ]
                ]
            ]
        ]
    ],
    "generationConfig" => [
        "temperature" => 0.1,
        "responseMimeType" => "application/json"
    ]
];

$url = "https://generativelanguage.googleapis.com/v1beta/models/"
     . GEMINI_MODEL . ":generateContent";

$ch = curl_init($url);

curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
        "Content-Type: application/json",
        "x-goog-api-key: " . GEMINI_API_KEY
    ],
    CURLOPT_POSTFIELDS => json_encode($payload),
    CURLOPT_TIMEOUT => 90
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);
curl_close($ch);

if ($response === false) {
    error_log("Gemini connection error: " . $curlError);
    http_response_code(502);
    exit("Could not connect to Gemini.");
}

$apiData = json_decode($response, true);

if ($httpCode < 200 || $httpCode >= 300) {
    error_log("Gemini API error HTTP " . $httpCode . ": " . $response);
    http_response_code(502);
    exit("Gemini could not process the invoice. HTTP " . $httpCode);
}

$rawText = $apiData["candidates"][0]["content"]["parts"][0]["text"] ?? null;
$extracted = is_string($rawText) ? json_decode($rawText, true) : null;

if (
    !is_array($extracted) ||
    !array_key_exists("vendor_name", $extracted) ||
    !array_key_exists("invoice_number", $extracted) ||
    !array_key_exists("total_amount", $extracted)
) {
    http_response_code(502);
    exit("Gemini returned invalid or incomplete JSON. Please retry or review manually.");
}

// Save extraction output. The next step will add deterministic checks.
$json = json_encode($extracted, JSON_UNESCAPED_UNICODE);

$stmt = $conn->prepare(
    "UPDATE invoices
     SET vendor_name = ?,
         invoice_number = ?,
         invoice_date = ?,
         due_date = ?,
         currency = ?,
         subtotal = ?,
         tax_amount = ?,
         total_amount = ?,
         extraction_json = ?,
         status = 'extracted',
         review_status = 'pending'
     WHERE id = ?"
);

$vendor = is_string($extracted["vendor_name"] ?? null)
    ? $extracted["vendor_name"] : null;
$number = is_string($extracted["invoice_number"] ?? null)
    ? $extracted["invoice_number"] : null;
$date = is_string($extracted["invoice_date"] ?? null)
    ? $extracted["invoice_date"] : null;
$dueDate = is_string($extracted["due_date"] ?? null)
    ? $extracted["due_date"] : null;
$currency = is_string($extracted["currency"] ?? null)
    ? $extracted["currency"] : null;

$subtotal = is_numeric($extracted["subtotal"] ?? null)
    ? (float)$extracted["subtotal"] : null;
$tax = is_numeric($extracted["tax_amount"] ?? null)
    ? (float)$extracted["tax_amount"] : null;
$total = is_numeric($extracted["total_amount"] ?? null)
    ? (float)$extracted["total_amount"] : null;

// Validate dates before saving them to DATE columns.
foreach (["date", "dueDate"] as $dateVariable) {
    if ($$dateVariable !== null) {
        $parsedDate = DateTime::createFromFormat("!Y-m-d", $$dateVariable);
        if (!$parsedDate || $parsedDate->format("Y-m-d") !== $$dateVariable) {
            $$dateVariable = null;
        }
    }
}

$stmt->bind_param(
    "sssssddssi",
    $vendor,
    $number,
    $date,
    $dueDate,
    $currency,
    $subtotal,
    $tax,
    $total,
    $json,
    $invoiceId
);

$stmt->execute();
$stmt->close();

try {
    $validation = validateInvoice($conn, (int)$invoiceId);
} catch (Throwable $e) {
    error_log("Invoice validation failed: " . $e->getMessage());

    http_response_code(500);
    exit("Extraction saved, but validation failed. Manual review is required.");
}

echo "Invoice extraction completed.\n";
echo "Invoice ID: " . $invoiceId . "\n";
echo "Vendor: " . ($vendor ?? "Not identified") . "\n";
echo "Invoice number: " . ($number ?? "Not identified") . "\n";
echo "Total: " . ($total !== null ? (string)$total : "Not identified") . "\n";

if (!empty($validation["flags"])) {
    echo "Validation warnings:\n";

    foreach ($validation["flags"] as $flag) {
        echo "- " . $flag . "\n";
    }
} else {
    echo "Validation checks passed. No warnings detected.\n";
}

echo "Review status: pending (human review required).\n";
