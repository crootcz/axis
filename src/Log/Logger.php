<?php declare(strict_types=1);

namespace Axis\Log;

final class Logger
{

   private static string $logFile = '';

   public static function configure(string $logFile) :void {
      self::$logFile = $logFile;
   }

   /** @param array<string, mixed> $context */
   public static function info(string $message, array $context = []) :void {
      self::write('INFO', $message, $context);
   }

   /** @param array<string, mixed> $context */
   public static function error(string $message, array $context = []) :void {
      self::write('ERROR', $message, $context);
   }

   /** @param array<string, mixed> $context */
   private static function write(string $level, string $message, array $context) :void {
      if(self::$logFile === ''){
         return;
      }

      $dir = dirname(self::$logFile);

      if(!is_dir($dir)){
         mkdir($dir, 0755, true);
      }

      // JSON_INVALID_UTF8_SUBSTITUTE nahradí neplatné UTF-8 sekvence (binární data, nevalidní DB výstup)
      // Fallback bez kontextu zajistí, že logovací pokus nikdy nezhodí request
      $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE;

      $payload = [
         'time'    => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
         'level'   => $level,
         'message' => $message,
         'context' => $context,
      ];

      $entry = json_encode($payload, $flags);

      if($entry === false){
         // Krajní případ — logujeme jen message bez kontextu
         $entry = json_encode([
            'time'    => $payload['time'],
            'level'   => $level,
            'message' => $message,
            'context' => ['_error' => 'context not serializable'],
         ], $flags) ?: '';
      }

      if($entry !== ''){
         file_put_contents(self::$logFile, $entry . "\n", FILE_APPEND | LOCK_EX);
      }
   }

}
