<?php declare(strict_types=1);

namespace Axis\Middleware;

use Axis\Contract\MiddlewareInterface;
use Axis\Http\Request;
use Axis\Http\Response;

/**
 * Sliding window rate limiter — storage v temp souboru + flock.
 *
 * Použití:
 *   #[Middleware(class: RateLimitMiddleware::class, options: ['maxAttempts' => 5, 'windowSeconds' => 900, 'key' => 'login'])]
 */
final class RateLimitMiddleware
   implements MiddlewareInterface
{

   private int $maxAttempts;
   private int $windowSeconds;
   private string $key;
   /** @var list<string> */
   private array $trustedProxies;

   /** @param array<string, mixed> $options */
   public function __construct(array $options = []) {
      $this->maxAttempts    = (int)($options['maxAttempts'] ?? 60);
      $this->windowSeconds  = (int)($options['windowSeconds'] ?? 60);
      $this->key            = (string)($options['key'] ?? 'default');
      $this->trustedProxies = array_values((array)($options['trustedProxies'] ?? []));
   }

   public function process(Request $request, callable $next) :Response {
      $ip = $this->resolveClientIp();
      $identifier = hash('sha256', $this->key . '|' . $ip);
      $file = sys_get_temp_dir() . '/rl_' . $identifier;

      $handle = fopen($file, 'c+');

      if($handle === false){
         return $next($request);
      }

      flock($handle, LOCK_EX);

      $contents = stream_get_contents($handle);
      /** @var list<int> $timestamps */
      $timestamps = ($contents !== false && $contents !== '')
         ? (json_decode($contents, true) ?? [])
         : [];

      $now = time();
      $windowStart = $now - $this->windowSeconds;
      $timestamps = array_values(array_filter($timestamps, fn(int $t) :bool => $t > $windowStart));

      if(count($timestamps) >= $this->maxAttempts){
         $retryAfter = $timestamps[0] + $this->windowSeconds - $now;
         flock($handle, LOCK_UN);
         fclose($handle);
         header('Retry-After: ' . $retryAfter);

         return Response::error('RATE_LIMIT_EXCEEDED', 'Příliš mnoho pokusů. Zkuste to znovu za ' . $retryAfter . ' sekund.', 429);
      }

      $timestamps[] = $now;
      ftruncate($handle, 0);
      rewind($handle);
      fwrite($handle, (string)json_encode($timestamps));
      flock($handle, LOCK_UN);
      fclose($handle);

      if(random_int(1, 100) === 1){
         $this->cleanup();
      }

      return $next($request);
   }

   private function resolveClientIp() :string {
      $remoteAddr = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

      if($this->trustedProxies !== [] && in_array($remoteAddr, $this->trustedProxies, true)){
         $forwarded = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? null;
         if($forwarded !== null){
            return trim(explode(',', $forwarded)[0]);
         }
      }

      return (string)$remoteAddr;
   }

   private function cleanup() :void {
      $files = glob(sys_get_temp_dir() . '/rl_*') ?: [];
      $cutoff = time() - $this->windowSeconds;

      foreach($files as $f){
         $mtime = filemtime($f);
         if($mtime !== false && $mtime < $cutoff){
            @unlink($f);
         }
      }
   }

}
