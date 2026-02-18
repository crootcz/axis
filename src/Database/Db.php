<?php declare(strict_types=1);

namespace Axis\Database;

use PDOStatement;

/**
 * Statická fasáda nad Connection.
 *
 * Inicializace (jednou v index.php):
 *   Db::setConfigPath(__DIR__ . '/../config/secret.php');
 *
 * Použití:
 *   Db::fetch('SELECT * FROM users WHERE id = %i', $id);
 *   Db::execute('UPDATE users SET name = %s WHERE id = %i', $name, $id);
 *
 * Placeholdery:
 *   %i  — int    (filter_var FILTER_VALIDATE_INT, výjimka pokud není platné číslo)
 *   %s  — string (vždy projde)
 *   %f  — float  (filter_var FILTER_VALIDATE_FLOAT)
 *   %b  — bool   (přetypuje na 0/1)
 *   %?  — mixed  (beze změny, pozor: bez validace)
 */
final class Db
{

   private static ?Connection $connection = null;
   private static ?string $configPath = null;
   /** @var array<string, mixed>|null */
   private static ?array $config = null;

   /** Nastaví cestu k secret.php — connection se vytvoří až při prvním dotazu. */
   public static function setConfigPath(string $path) :void {
      self::$configPath = $path;
      self::$connection = null;
   }

   /**
    * Explicitní konfigurace polem (alternativa k setConfigPath).
    *
    * @param array<string, mixed> $secret
    */
   public static function configure(array $secret) :void {
      self::$config = $secret;
      self::$connection = null;
   }

   /**
    * Injektuje hotovou Connection instanci — pro vlastní wrappery, Tracy panel apod.
    * Přebíjí setConfigPath() i configure().
    */
   public static function setConnection(Connection $connection) :void {
      self::$connection = $connection;
      self::$config = null;
      self::$configPath = null;
   }

   private static function connection() :Connection {
      if(self::$connection === null){
         if(self::$config !== null){
            self::$connection = Connection::fromConfig(self::$config);
         } elseif(self::$configPath !== null){
            $secret = require self::$configPath;
            self::$connection = Connection::fromConfig($secret);
         } else {
            throw new \LogicException('Db není inicializováno. Zavolej Db::setConfigPath() nebo Db::configure() v index.php.');
         }
      }

      return self::$connection;
   }

   /**
    * Přeloží SQL s placeholdery na čisté PDO `?` a vrátí [sql, params].
    *
    * Podporované placeholdery: %i %s %f %b %?
    *
    * @param array<int|string, mixed> $args
    * @return array{sql: string, params: list<mixed>}
    */
   public static function translate(string $sql, array $args) :array {
      $params = [];
      $index  = 0;

      $translated = preg_replace_callback('/%[isfb?]/', function(array $m) use (&$args, &$index, &$params) :string {
         if(!array_key_exists($index, $args)){
            throw new \InvalidArgumentException("Chybí argument pro placeholder {$m[0]} na pozici {$index}.");
         }

         $value = $args[$index++];
         $params[] = self::coerce($m[0], $value);

         return '?';
      }, $sql);

      if($index < count($args)){
         throw new \InvalidArgumentException('Příliš mnoho argumentů pro SQL dotaz.');
      }

      if($translated === null){
         throw new \RuntimeException('Chyba při překladu SQL placeholderů.');
      }

      return ['sql' => $translated, 'params' => $params];
   }

   private static function coerce(string $placeholder, mixed $value) :mixed {
      return match($placeholder){
         '%i' => self::toInt($value),
         '%s' => (string) $value,
         '%f' => self::toFloat($value),
         '%b' => (int) (bool) $value,
         '%?' => $value, // Bez validace — používej jen pro interní hodnoty, nikdy pro user input
         default => throw new \InvalidArgumentException("Neznámý placeholder: $placeholder"),
      };
   }

   private static function toInt(mixed $value) :int {
      if(is_bool($value)){
         throw new \InvalidArgumentException("Hodnota '%i' nesmí být bool, použij %b.");
      }

      $result = filter_var($value, FILTER_VALIDATE_INT);

      if($result === false){
         throw new \InvalidArgumentException("Hodnota '{$value}' není platné celé číslo (použij %i pro int).");
      }

      return $result;
   }

   private static function toFloat(mixed $value) :float {
      if(is_bool($value)){
         throw new \InvalidArgumentException("Hodnota '%f' nesmí být bool.");
      }

      $result = filter_var($value, FILTER_VALIDATE_FLOAT);

      if($result === false){
         throw new \InvalidArgumentException("Hodnota '{$value}' není platné desetinné číslo (použij %f pro float).");
      }

      return $result;
   }

   // -------------------------------------------------------------------------
   // Veřejné dotazovací metody
   // -------------------------------------------------------------------------

   /**
    * Spustí dotaz a vrátí PDOStatement.
    *
    * @param mixed ...$args hodnoty pro placeholdery
    */
   public static function query(string $sql, mixed ...$args) :PDOStatement {
      ['sql' => $sql, 'params' => $params] = self::translate($sql, $args);

      return self::connection()->query($sql, $params);
   }

   /**
    * Vrátí jeden řádek nebo null.
    *
    * @return array<string, mixed>|null
    */
   public static function fetch(string $sql, mixed ...$args) :?array {
      ['sql' => $sql, 'params' => $params] = self::translate($sql, $args);

      return self::connection()->fetch($sql, $params);
   }

   /**
    * Vrátí všechny řádky.
    *
    * @return array<int, array<string, mixed>>
    */
   public static function fetchAll(string $sql, mixed ...$args) :array {
      ['sql' => $sql, 'params' => $params] = self::translate($sql, $args);

      return self::connection()->fetchAll($sql, $params);
   }

   /**
    * Vrátí hodnotu prvního sloupce prvního řádku nebo null.
    */
   public static function fetchSingle(string $sql, mixed ...$args) :mixed {
      $row = self::fetch($sql, ...$args);

      if($row === null){
         return null;
      }

      return reset($row);
   }

   /**
    * Spustí INSERT / UPDATE / DELETE a vrátí počet ovlivněných řádků.
    */
   public static function execute(string $sql, mixed ...$args) :int {
      ['sql' => $sql, 'params' => $params] = self::translate($sql, $args);

      return self::connection()->execute($sql, $params);
   }

   /** Vrátí ID posledního insertu. */
   public static function lastInsertId() :string|false {
      return self::connection()->lastInsertId();
   }

   /**
    * Obalí callback do transakce — při výjimce provede rollback.
    */
   public static function transaction(callable $fn) :mixed {
      return self::connection()->transaction($fn);
   }

}
