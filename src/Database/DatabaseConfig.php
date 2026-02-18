<?php declare(strict_types=1);

namespace Axis\Database;

final readonly class DatabaseConfig
{

   /**
    * @param array<int, mixed> $options Volitelné PDO atributy (přepíší výchozí)
    */
   public function __construct(
      public string $driver,
      public string $host,
      public int $port,
      public string $dbname,
      public string $username,
      public string $password,
      public string $charset = 'utf8mb4',
      public array $options = [],
   ) {}

   /** @param array<string, mixed> $config */
   public static function fromArray(array $config) :self {
      return new self(
         driver:   (string) ($config['driver']   ?? 'mysql'),
         host:     (string) ($config['host']     ?? 'localhost'),
         port:     (int)    ($config['port']     ?? 3306),
         dbname:   (string) ($config['dbname']   ?? ''),
         username: (string) ($config['username'] ?? ''),
         password: (string) ($config['password'] ?? ''),
         charset:  (string) ($config['charset']  ?? 'utf8mb4'),
         options:  (array)  ($config['options']  ?? []),
      );
   }

   public function dsn() :string {
      return match($this->driver){
         'mysql'  => "mysql:host={$this->host};port={$this->port};dbname={$this->dbname};charset={$this->charset}",
         'pgsql'  => "pgsql:host={$this->host};port={$this->port};dbname={$this->dbname}",
         'sqlite' => "sqlite:{$this->host}",
         default  => throw new \InvalidArgumentException("Nepodporovaný driver: {$this->driver}"),
      };
   }

}
