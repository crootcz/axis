<?php declare(strict_types=1);

namespace Axis\Database;

use PDO;
use PDOStatement;

final class Connection
{

   private ?PDO $pdo = null;

   private const array DEFAULT_OPTIONS = [
      PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
      PDO::ATTR_EMULATE_PREPARES   => false,
   ];

   public function __construct(private readonly ?DatabaseConfig $config = null) {}

   /** @param array<string, mixed> $secret Obsah config/secret.php */
   public static function fromConfig(array $secret) :self {
      return new self(DatabaseConfig::fromArray($secret['database'] ?? []));
   }

   /**
    * Vytvoří Connection obalující existující PDO instanci.
    * Vhodné pro integraci s Tracy, vlastními wrappery nebo testováním.
    */
   public static function fromPdo(PDO $pdo) :self {
      $instance = new self();
      $instance->pdo = $pdo;

      return $instance;
   }

   /** Lazy připojení — PDO se vytvoří až při prvním volání. */
   public function pdo() :PDO {
      if($this->pdo === null){
         if($this->config === null){
            throw new \LogicException('Connection nemá konfiguraci ani injektované PDO.');
         }

         $options = array_replace(self::DEFAULT_OPTIONS, $this->config->options);

         $this->pdo = new PDO(
            $this->config->dsn(),
            $this->config->username,
            $this->config->password,
            $options,
         );
      }

      return $this->pdo;
   }

   /**
    * Připraví a spustí dotaz, vrátí PDOStatement.
    *
    * @param array<int|string, mixed> $params
    */
   public function query(string $sql, array $params = []) :PDOStatement {
      $stmt = $this->pdo()->prepare($sql);
      $stmt->execute($params);

      return $stmt;
   }

   /**
    * Vrátí jeden řádek, nebo null pokud nebyl nalezen.
    *
    * @param array<int|string, mixed> $params
    * @return array<string, mixed>|null
    */
   public function fetch(string $sql, array $params = []) :?array {
      $result = $this->query($sql, $params)->fetch();

      return $result === false ? null : $result;
   }

   /**
    * Vrátí všechny řádky.
    *
    * @param array<int|string, mixed> $params
    * @return array<int, array<string, mixed>>
    */
   public function fetchAll(string $sql, array $params = []) :array {
      return $this->query($sql, $params)->fetchAll();
   }

   /**
    * Spustí INSERT / UPDATE / DELETE, vrátí počet ovlivněných řádků.
    *
    * @param array<int|string, mixed> $params
    */
   public function execute(string $sql, array $params = []) :int {
      return $this->query($sql, $params)->rowCount();
   }

   public function lastInsertId() :string|false {
      return $this->pdo()->lastInsertId();
   }

   /**
    * Obalí callback do transakce — při výjimce provede rollback.
    */
   public function transaction(callable $fn) :mixed {
      $this->pdo()->beginTransaction();

      try {
         $result = $fn($this);
         $this->pdo()->commit();

         return $result;
      } catch(\Throwable $e){
         $this->pdo()->rollBack();
         throw $e;
      }
   }

}
