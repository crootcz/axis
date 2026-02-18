<?php declare(strict_types=1);

namespace Axis;

use Axis\Database\Connection;
use Axis\Database\Db;
use Axis\Log\Logger;

/**
 * Inicializace infrastruktury skeletu — Logger a volitelně Db.
 * Volej před prvním použitím InternalApiConnector nebo při startu HTTP requestu.
 *
 * Standardní použití:
 *   Bootstrap::init(__DIR__ . '/../config');
 *
 * Vlastní DB connection (Tracy panel, sdílené PDO…):
 *   Bootstrap::init('/cesta/ke/config', connection: Connection::fromPdo($pdo));
 *
 * Projekt s vlastním query builderem (Dibi, Doctrine…) — Db přeskočit úplně:
 *   Bootstrap::init('/cesta/ke/config', initDb: false);
 */
final class Bootstrap
{

   /** @return array<string, mixed> */
   public static function init(
      string $configDir,
      ?Connection $connection = null,
      bool $initDb = true,
   ) :array {
      $config = require $configDir . '/app.php';

      Logger::configure($config['log']['file']);

      if($connection !== null){
         Db::setConnection($connection);
      } elseif($initDb){
         $secret = require $configDir . '/secret.php';
         Db::configure($secret);
      }

      return $config;
   }

}
