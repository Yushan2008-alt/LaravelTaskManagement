<?php
$directories = ['app', 'routes', 'database', 'tests'];

$replacements = [
    'isEmployer' => 'isCompany',
    'UserRole::Employer' => 'UserRole::Company',
    "'employer'" => "'company'",
    '"employer"' => '"company"',
    'role:employer' => 'role:company',
    'registerEmployer' => 'registerCompany',
    'StoreEmployerRequest' => 'StoreCompanyRequest',
    '/employer/register' => '/company/register',
    "'employers'" => "'companies'",
    '"employers"' => '"companies"',
];

$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__));
foreach ($iterator as $file) {
    if ($file->isFile() && $file->getExtension() === 'php') {
        $path = $file->getRealPath();
        
        $shouldCheck = false;
        foreach ($directories as $dir) {
            if (strpos($path, realpath(__DIR__ . '/' . $dir)) === 0) {
                $shouldCheck = true;
                break;
            }
        }
        
        if (!$shouldCheck) continue;

        $content = file_get_contents($path);
        $newContent = strtr($content, $replacements);
        
        // Specially for StoreCompanyRequest class name
        if (basename($path) === 'StoreCompanyRequest.php' && strpos($path, 'Auth') !== false) {
            $newContent = str_replace('class StoreEmployerRequest', 'class StoreCompanyRequest', $newContent);
        }

        if ($content !== $newContent) {
            file_put_contents($path, $newContent);
            echo "Updated: " . str_replace(__DIR__ . DIRECTORY_SEPARATOR, '', $path) . "\n";
        }
    }
}
echo "Done.\n";