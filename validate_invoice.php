
<?php

require_once __DIR__ . "/config/db.php";

/**
 * Validate extracted invoice data.
 *
 * Returns warnings and a possible duplicate invoice ID.
 * This function never approves or rejects a payment.
 */
function validateInvoice(mysqli $conn, int $invoiceId): array
{
    $flags = [];
    $duplicateOfId = null;

    // 1. Get invoice data, including AI extraction JSON.
    $stmt = $conn->prepare(
        "SELECT id, vendor_name, invoice_number,
                invoice_date, due_date,
                subtotal, tax_amount, total_amount,
                extraction_json
         FROM invoices
         WHERE id = ?"
    );

    $stmt->bind_param("i", $invoiceId);
    $stmt->execute();

    $invoice = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$invoice) {
        throw new RuntimeException("Invoice not found.");
    }

    $vendor = trim((string)($invoice["vendor_name"] ?? ""));
    $invoiceNumber = trim((string)($invoice["invoice_number"] ?? ""));

    $subtotal = $invoice["subtotal"];
    $tax = $invoice["tax_amount"];
    $total = $invoice["total_amount"];

    // 2. Check required invoice fields.
    if ($vendor === "") {
        $flags[] = "Missing vendor name";
    }

    if ($invoiceNumber === "") {
        $flags[] = "Missing invoice number";
    }

    if (empty($invoice["invoice_date"])) {
        $flags[] = "Missing invoice date";
    }

    if ($total === null || $total === "") {
        $flags[] = "Missing invoice total";
    }

    // 3. Check subtotal, tax and total arithmetic.
    if ($subtotal === null || $subtotal === "") {
        $flags[] = "Missing invoice subtotal";
    }

    if ($tax === null || $tax === "") {
        $flags[] = "Missing tax amount";
    }

    if (
        $subtotal !== null && $subtotal !== "" &&
        $tax !== null && $tax !== "" &&
        $total !== null && $total !== ""
    ) {
        $calculatedTotal = round(
            (float)$subtotal + (float)$tax,
            2
        );

        $invoiceTotal = round((float)$total, 2);

        if (abs($calculatedTotal - $invoiceTotal) > 0.01) {
            $flags[] =
                "Subtotal plus tax does not match invoice total";
        }
    } else {
        $flags[] =
            "Cannot fully verify total because financial fields are missing";
    }

    // 4. Read AI extraction details.
    $extraction = [];

    if (!empty($invoice["extraction_json"])) {
        $decoded = json_decode(
            $invoice["extraction_json"],
            true
        );

        if (is_array($decoded)) {
            $extraction = $decoded;
        } else {
            $flags[] = "AI extraction data is invalid JSON";
        }
    } else {
        $flags[] = "AI extraction data is missing";
    }

    // 5. Flag fields the AI identified as uncertain.
    $uncertainFields = $extraction["uncertain_fields"] ?? [];

    if (is_array($uncertainFields)) {
        foreach ($uncertainFields as $field) {
            if (is_string($field) && trim($field) !== "") {
                $flags[] =
                    "AI could not confidently extract field: " .
                    trim($field);
            }
        }
    } else {
        $flags[] = "AI uncertainty information has an invalid format";
    }

    // 6. Check line items.
    $lineItems = $extraction["line_items"] ?? null;
    $lineItemAmountSum = 0.0;
    $hasLineItemAmounts = true;

    if (!is_array($lineItems) || count($lineItems) === 0) {
        $flags[] = "No invoice line items were extracted";
    } else {
        foreach ($lineItems as $index => $item) {
            $lineNumber = $index + 1;

            if (!is_array($item)) {
                $flags[] =
                    "Line item " . $lineNumber . " has invalid data";
                continue;
            }

            $description = trim(
                (string)($item["description"] ?? "")
            );

            if ($description === "") {
                $flags[] =
                    "Line item " . $lineNumber .
                    " is missing its description";
            }

            $quantity = $item["quantity"] ?? null;
            $unitPrice = $item["unit_price"] ?? null;
            $amount = $item["amount"] ?? null;

            if (
                $quantity === null || $quantity === "" ||
                !is_numeric($quantity) || (float)$quantity <= 0
            ) {
                $flags[] =
                    "Line item " . $lineNumber .
                    " has a missing or invalid quantity";
            }

            if (
                $unitPrice === null || $unitPrice === "" ||
                !is_numeric($unitPrice) || (float)$unitPrice < 0
            ) {
                $flags[] =
                    "Line item " . $lineNumber .
                    " has a missing or invalid unit price";
            }

            if (
                $amount === null || $amount === "" ||
                !is_numeric($amount) || (float)$amount < 0
            ) {
                $flags[] =
                    "Line item " . $lineNumber .
                    " has a missing or invalid amount";
                $hasLineItemAmounts = false;
            }

            if (
                is_numeric($quantity) &&
                (float)$quantity > 0 &&
                is_numeric($unitPrice) &&
                (float)$unitPrice >= 0 &&
                is_numeric($amount) &&
                (float)$amount >= 0
            ) {
                $calculatedLineAmount = round(
                    (float)$quantity * (float)$unitPrice,
                    2
                );
                $extractedLineAmount = round((float)$amount, 2);

                if (
                    abs(
                        $calculatedLineAmount -
                        $extractedLineAmount
                    ) > 0.01
                ) {
                    $flags[] =
                        "Line item " . $lineNumber .
                        " quantity multiplied by unit price does not match its amount";
                }

                $lineItemAmountSum += $extractedLineAmount;
            } else {
                $hasLineItemAmounts = false;
            }
        }

        if (
            $hasLineItemAmounts &&
            $subtotal !== null &&
            $subtotal !== ""
        ) {
            $calculatedSubtotal = round(
                $lineItemAmountSum,
                2
            );
            $invoiceSubtotal = round((float)$subtotal, 2);

            if (
                abs(
                    $calculatedSubtotal -
                    $invoiceSubtotal
                ) > 0.01
            ) {
                $flags[] =
                    "Line item amounts do not add up to invoice subtotal";
            }
        }
    }

    // 7. Check for a possible duplicate.
    // Ignore the current invoice and compare normalized text.
    if ($vendor !== "" && $invoiceNumber !== "") {
        $normalizedVendor = strtolower($vendor);
        $normalizedNumber = strtolower($invoiceNumber);

        $stmt = $conn->prepare(
            "SELECT id, vendor_name, invoice_number
             FROM invoices
             WHERE id <> ?
               AND vendor_name IS NOT NULL
               AND invoice_number IS NOT NULL"
        );

        $stmt->bind_param("i", $invoiceId);
        $stmt->execute();

        $result = $stmt->get_result();

        while ($existing = $result->fetch_assoc()) {
            $existingVendor = strtolower(
                trim($existing["vendor_name"])
            );

            $existingNumber = strtolower(
                trim($existing["invoice_number"])
            );

            if (
                $normalizedVendor === $existingVendor &&
                $normalizedNumber === $existingNumber
            ) {
                $duplicateOfId = (int)$existing["id"];

                $flags[] =
                    "Possible duplicate of invoice ID " .
                    $duplicateOfId;

                break;
            }
        }

        $stmt->close();
    }

    // 8. Remove repeated warnings.
    $flags = array_values(array_unique($flags));

    // 9. Save the warnings and duplicate reference.
    $flagsJson = json_encode(
        $flags,
        JSON_UNESCAPED_UNICODE
    );

    if ($flagsJson === false) {
        throw new RuntimeException(
            "Could not encode invoice validation warnings."
        );
    }

    $stmt = $conn->prepare(
        "UPDATE invoices
         SET validation_flags = ?,
             duplicate_of_id = ?
         WHERE id = ?"
    );

    $stmt->bind_param(
        "sii",
        $flagsJson,
        $duplicateOfId,
        $invoiceId
    );

    $stmt->execute();
    $stmt->close();

    return [
        "invoice_id" => $invoiceId,
        "flags" => $flags,
        "duplicate_of_id" => $duplicateOfId,
        "needs_review" => count($flags) > 0
    ];
}
