<?php declare(strict_types=1);

/**
 * Jednoduchý migration runner.
 *
 * Použití:
 *   composer migrate
 *   php bin/migrate.php
 *   php bin/migrate.php --fresh   (smaže migrace tabulku a aplikuje vše znovu)
 */

$root   = dirname(__DIR__);
$fresh  = in_array('--fresh', $argv ?? [], true);
$secret = require $root . '/config/secret.php';
$db     = $secret['database'];

$dsn = match($db['driver']){
   'mysql'  => "mysql:host={$db['host']};port={$db['port']};dbname={$db['dbname']};charset=" . ($db['charset'] ?? 'utf8mb4'),
   'pgsql'  => "pgsql:host={$db['host']};port={$db['port']};dbname={$db['dbname']}",
   'sqlite' => "sqlite:{$db['dbname']}",
   default  => throw new \RuntimeException("Nepodporovaný driver: {$db['driver']}"),
};

$pdo = new PDO($dsn, $db['username'] ?? null, $db['password'] ?? null, [
   PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);

if($fresh){
   $pdo->exec('DROP TABLE IF EXISTS _migrations');
   echo "-- Fresh: tabulka _migrations smazána\n";
}

$pdo->exec('CREATE TABLE IF NOT EXISTS _migrations (
   name       VARCHAR(255) NOT NULL PRIMARY KEY,
   applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
)');

$applied = $pdo->query('SELECT name FROM _migrations ORDER BY name')
   ->fetchAll(PDO::FETCH_COLUMN);

$files = glob($root . '/migrations/*.sql');
sort($files);

$count = 0;

foreach($files as $file){
   $name = basename($file);

   if(in_array($name, $applied, true)){
      echo "  skip  $name\n";
      continue;
   }

   $sql = file_get_contents($file);

   $pdo->beginTransaction();

   try {
      $pdo->exec($sql);
      $stmt = $pdo->prepare('INSERT INTO _migrations (name) VALUES (?)');
      $stmt->execute([$name]);
      $pdo->commit();
      echo "  apply $name\n";
      $count++;
   } catch(\Throwable $e){
      $pdo->rollBack();
      echo "  ERROR $name: " . $e->getMessage() . "\n";
      exit(1);
   }
}

echo $count > 0 ? "\nAplikováno $count migrace(í).\n" : "\nVše aktuální, žádné migrace ke spuštění.\n";
