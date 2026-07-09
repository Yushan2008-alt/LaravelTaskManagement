<?php
// Rename the file
$oldPath = __DIR__ . '/app/Http/Requests/Auth/StoreEmployerRequest.php';
$newPath = __DIR__ . '/app/Http/Requests/Auth/StoreCompanyRequest.php';
if (file_exists($oldPath)) {
    rename($oldPath, $newPath);
    echo "Renamed: " . basename($oldPath) . " -> " . basename($newPath) . "\n";
}
echo "Done.\n";