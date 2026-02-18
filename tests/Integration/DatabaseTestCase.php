<?php declare(strict_types=1);

namespace Axis\Tests\Integration;

use Axis\Database\Db;
use PHPUnit\Framework\TestCase;

/**
 * Základní třída pro testy vyžadující databázi.
 * Používá SQLite in-file (dočasný soubor) — nevyžaduje MySQL.
 */
abstract class DatabaseTestCase extends TestCase
{

   public static function setUpBeforeClass() :void {
      Db::configure([
         'database' => [
            'driver' => 'sqlite',
            'host'   => ':memory:',
         ],
      ]);

      self::createSchema();
   }

   protected function setUp() :void {
      Db::execute('DELETE FROM auth_tokens');
      Db::execute('DELETE FROM users');
   }

   // -------------------------------------------------------------------------

   private static function createSchema() :void {
      Db::execute('DROP TABLE IF EXISTS auth_tokens');
      Db::execute('DROP TABLE IF EXISTS users');

      Db::execute('CREATE TABLE users (
         id            INTEGER PRIMARY KEY AUTOINCREMENT,
         email         TEXT NOT NULL UNIQUE,
         password_hash TEXT NOT NULL,
         created_at    TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
      )');

      Db::execute('CREATE TABLE auth_tokens (
         id                 INTEGER PRIMARY KEY AUTOINCREMENT,
         user_id            INTEGER NOT NULL,
         access_token       TEXT NOT NULL UNIQUE,
         refresh_token      TEXT NOT NULL UNIQUE,
         access_expires_at  TEXT NOT NULL,
         refresh_expires_at TEXT NOT NULL,
         revoked_at         TEXT NULL DEFAULT NULL,
         created_at         TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
      )');
   }

   /** Vloží testovacího uživatele a vrátí jeho ID. */
   protected function insertUser(string $email = 'test@example.com', string $password = 'heslo') :int {
      $hash = password_hash($password, PASSWORD_BCRYPT);
      Db::execute('INSERT INTO users (email, password_hash) VALUES (%s, %s)', $email, $hash);

      return (int)Db::lastInsertId();
   }

   /** Vloží token a vrátí jeho access_token string. */
   protected function insertToken(int $userId, bool $expired = false, bool $revoked = false) :string {
      $access  = bin2hex(random_bytes(32));
      $refresh = bin2hex(random_bytes(32));

      $accessExpiry  = $expired
         ? date('Y-m-d H:i:s', time() - 3600)
         : date('Y-m-d H:i:s', time() + 3600);
      $refreshExpiry = date('Y-m-d H:i:s', time() + 2592000);
      $revokedAt     = $revoked ? date('Y-m-d H:i:s') : null;

      Db::execute(
         'INSERT INTO auth_tokens (user_id, access_token, refresh_token, access_expires_at, refresh_expires_at, revoked_at)
          VALUES (%i, %s, %s, %s, %s, %?)',
         $userId, $access, $refresh, $accessExpiry, $refreshExpiry, $revokedAt,
      );

      return $access;
   }

   /** @return array{string, string} [access_token, refresh_token] */
   protected function insertTokenPair(int $userId) :array {
      $access  = bin2hex(random_bytes(32));
      $refresh = bin2hex(random_bytes(32));

      Db::execute(
         'INSERT INTO auth_tokens (user_id, access_token, refresh_token, access_expires_at, refresh_expires_at)
          VALUES (%i, %s, %s, %s, %s)',
         $userId,
         $access,
         $refresh,
         date('Y-m-d H:i:s', time() + 3600),
         date('Y-m-d H:i:s', time() + 2592000),
      );

      return [$access, $refresh];
   }

}
