<?php

$message = $_GET["message"] ?? "";
$error = $_GET["error"] ?? "";

function h($value): string
{
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Upload Invoice</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <style>
        body {
            min-height: 100vh;
            background:
                radial-gradient(circle at top right, rgba(37, 99, 235, 0.12), transparent 36rem),
                #f5f7fb;
            color: #1e293b;
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif;
        }

        .upload-shell {
            max-width: 760px;
        }

        .upload-card {
            border: 1px solid #dbe5f0;
            border-radius: 1.25rem;
            background: #fff;
            box-shadow: 0 18px 45px rgba(15, 23, 42, 0.10);
            overflow: hidden;
        }

        .upload-header {
            background: linear-gradient(135deg, #172554, #1d4ed8);
            color: #fff;
            padding: 2rem;
        }

        .upload-header p {
            color: rgba(255, 255, 255, 0.78);
        }

        .upload-body {
            padding: 2rem;
        }

        .drop-area {
            border: 2px dashed #94a3b8;
            border-radius: 1rem;
            background: #f8fafc;
            padding: 2.25rem 1.5rem;
            text-align: center;
            transition: border-color 150ms ease, background 150ms ease;
        }

        .drop-area:focus-within,
        .drop-area:hover {
            border-color: #2563eb;
            background: #eff6ff;
        }

        .drop-area .form-control {
            max-width: 420px;
            margin: 1rem auto 0;
        }

        .upload-actions {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 1rem;
            margin-top: 1.5rem;
        }

        .btn {
            border-radius: 0.75rem;
            padding: 0.72rem 1.2rem;
        }

        .alert {
            border: 0;
            border-radius: 0.9rem;
        }

        @media (max-width: 575.98px) {
            .upload-header,
            .upload-body {
                padding: 1.35rem;
            }

            .upload-actions {
                align-items: stretch;
                flex-direction: column-reverse;
            }

            .upload-actions .btn {
                width: 100%;
            }
        }
    </style>
</head>
<body>

<main class="container upload-shell py-4 py-lg-5">
    <div class="upload-card">
        <div class="upload-header">
            <span class="badge text-bg-light mb-2">Document workspace</span>
            <h1 class="h2 fw-bold mb-2">Upload Invoice</h1>
            <p class="mb-0">
                Add a supplier invoice for AI extraction and human verification.
            </p>
        </div>

        <div class="upload-body">
            <?php if ($message === "uploaded"): ?>
                <div class="alert alert-success" role="alert">
                    Invoice uploaded successfully. Verification is not yet complete.
                </div>
            <?php elseif ($error !== ""): ?>
                <div class="alert alert-danger" role="alert">
                    <?= h($error) ?>
                </div>
            <?php endif; ?>

            <form
                action="upload.php"
                method="POST"
                enctype="multipart/form-data"
            >
                <div class="drop-area">
                    <h2 class="h5 mb-2">Choose an invoice file</h2>
                    <p class="text-secondary mb-0">
                        Accepted formats: PDF, JPG and PNG. Maximum size: 10 MB.
                    </p>

                    <input
                        type="file"
                        class="form-control"
                        id="invoice"
                        name="invoice"
                        accept=".pdf,.jpg,.jpeg,.png"
                        required
                    >
                </div>

                <div class="upload-actions">
                    <a href="index.php" class="btn btn-outline-secondary">
                        Back to dashboard
                    </a>

                    <button type="submit" class="btn btn-primary">
                        Upload Invoice
                    </button>
                </div>
            </form>
        </div>
    </div>
</main>

</body>
</html>
