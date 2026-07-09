<?php
$dir = __DIR__ . '/app/Http/Controllers/Api';
$targetDir = $dir . '/V1';

$files = glob($dir . '/*.php');
foreach ($files as $file) {
    $basename = basename($file);
    if ($basename === 'Controller.php') {
        // Keep base controller in Api, just copy it
        continue;
    }
    $content = file_get_contents($file);
    $content = str_replace(
        'namespace App\Http\Controllers\Api;',
        "namespace App\Http\Controllers\Api\V1;\n\nuse App\Http\Controllers\Controller;",
        $content
    );
    file_put_contents($file, $content);
    rename($file, $targetDir . '/' . $basename);
    echo "Moved: $basename\n";
}
echo "Done.\n";