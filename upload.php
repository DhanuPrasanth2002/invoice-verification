
<?php

function redirectWithError(string $message): void
{
    header("Location: upload_invoice.php?error=" . urlencode($message));
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    exit("Method not allowed.");
}

if (!isset($_FILES["invoice"])) {
    redirectWithError("Please select an invoice.");
}

$file = $_FILES["invoice"];

if ($file["error"] !== UPLOAD_ERR_OK) {
    redirectWithError("Upload failed. Please try again.");
}

$maxSize = 10 * 1024 * 1024;

if ($file["size"] <= 0 || $file["size"] > $maxSize) {
    redirectWithError("File must be larger than 0 bytes and no more than 10 MB.");
}

$allowedTypes = [
    "application/pdf" => "pdf",
    "image/jpeg" => "jpg",
    "image/png" => "png"
];

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mimeType = $finfo->file($file["tmp_name"]);

if (!isset($allowedTypes[$mimeType])) {
    redirectWithError("Invalid file type. Upload a PDF, JPG or PNG.");
}

$storageDirectory = "C:\\xampp\\htdocs\\invoice-verification-storage";

if (!is_dir($storageDirectory)) {
    redirectWithError("Storage folder is missing. Please create it first.");
}

if (!is_writable($storageDirectory)) {
    redirectWithError("Storage folder is not writable.");
}

$storageKey = bin2hex(random_bytes(24))
    . "." . $allowedTypes[$mimeType];

$destination = $storageDirectory
    . DIRECTORY_SEPARATOR . $storageKey;

require __DIR__ . "/config/db.php";

try {
    if (!move_uploaded_file($file["tmp_name"], $destination)) {
        redirectWithError("Could not save the invoice.");
    }

    $originalFilename = basename($file["name"]);
    $fileSize = (int) $file["size"];

    $stmt = $conn->prepare(
        "INSERT INTO invoices
        (original_filename, storage_key, mime_type, file_size)
        VALUES (?, ?, ?, ?)"
    );

    $stmt->bind_param(
        "sssi",
        $originalFilename,
        $storageKey,
        $mimeType,
        $fileSize
    );

    $stmt->execute();
    $stmt->close();
    $conn->close();

} catch (Throwable $e) {
    error_log($e->getMessage());

    if (isset($destination) && is_file($destination)) {
        unlink($destination);
    }

    redirectWithError(
        "The invoice could not be saved. Please try again."
    );
}

header(
    "Location: index.php?message=uploaded"
);
exit;
