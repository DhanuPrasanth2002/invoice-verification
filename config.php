
<?php

$key = getenv("GEMINI_API_KEY");

if ($key === false || $key === "") {
    $key = $_SERVER["GEMINI_API_KEY"] ?? "";
}

define("GEMINI_API_KEY", $key);
define("GEMINI_MODEL", getenv("GEMINI_MODEL") ?: "gemini-3.5-flash-lite");
