<?php declare(strict_types=1);

/**
 * Post create-project setup script.
 * Spuštěno automaticky přes composer post-create-project-cmd.
 */

$root = dirname(__DIR__);

echo "\n  Axis — inicializace projektu\n";
echo "  ----------------------------\n";

$files = [
    'config/app.php'    => 'config/app.example.php',
    'config/secret.php' => 'config/secret.example.php',
];

foreach($files as $dest => $src){
    $destPath = $root . '/' . $dest;
    $srcPath  = $root . '/' . $src;

    if(!file_exists($destPath)){
        if(file_exists($srcPath)){
            copy($srcPath, $destPath);
            echo "  [OK] Vytvoren $dest\n";
        } else {
            echo "  [!!] $src nenalezen, $dest nevytvoren\n";
        }
    } else {
        echo "  [--] $dest jiz existuje, preskoceno\n";
    }
}

echo "\n  Hotovo. Spust: php -S localhost:8000 -t public/\n\n";
