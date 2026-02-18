<?php declare(strict_types=1);

namespace Axis\Tests\Middleware;

use Axis\Http\Request;
use Axis\Http\Response;
use Axis\Middleware\RateLimitMiddleware;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class RateLimitMiddlewareTest extends TestCase
{

   private string $tempDir;

   protected function setUp() :void {
      $this->tempDir = sys_get_temp_dir() . '/rl_test_' . uniqid();
      mkdir($this->tempDir, 0777, true);

      $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
   }

   protected function tearDown() :void {
      foreach(glob($this->tempDir . '/*') ?: [] as $file){
         unlink($file);
      }
      rmdir($this->tempDir);
      unset($_SERVER['REMOTE_ADDR']);
   }

   public function testPrvniPozadavekProchazi() :void {
      $middleware = $this->buildMiddleware(['maxAttempts' => 3, 'windowSeconds' => 60, 'key' => 'test_' . uniqid()]);
      $nextCalled = false;

      $middleware->process(new Request(), function(Request $r) use (&$nextCalled) :Response {
         $nextCalled = true;
         return Response::ok([]);
      });

      $this->assertTrue($nextCalled);
   }

   public function testPozadavekNaLimituProchazi() :void {
      $key = 'test_' . uniqid();
      $middleware = $this->buildMiddleware(['maxAttempts' => 3, 'windowSeconds' => 60, 'key' => $key]);
      $nextCount = 0;

      $next = function(Request $r) use (&$nextCount) :Response {
         $nextCount++;
         return Response::ok([]);
      };

      // 3 requesty = přesně na limitu, všechny projdou
      $middleware->process(new Request(), $next);
      $middleware->process(new Request(), $next);
      $middleware->process(new Request(), $next);

      $this->assertSame(3, $nextCount);
   }

   public function testPrekroceniLimituVraci429() :void {
      $key = 'test_' . uniqid();
      $middleware = $this->buildMiddleware(['maxAttempts' => 3, 'windowSeconds' => 60, 'key' => $key]);

      $next = fn(Request $r) :Response => Response::ok([]);

      $middleware->process(new Request(), $next);
      $middleware->process(new Request(), $next);
      $middleware->process(new Request(), $next);

      // 4. request → 429
      $response = $middleware->process(new Request(), $next);

      $this->assertSame(429, $this->responseStatus($response));
      $this->assertSame('RATE_LIMIT_EXCEEDED', $this->errorCode($response));
   }

   public function testPoUplynutiOknaProchazi() :void {
      $key = 'test_' . uniqid();
      $ip = '127.0.0.1';
      $identifier = hash('sha256', $key . '|' . $ip);
      $file = sys_get_temp_dir() . '/rl_' . $identifier;

      // Zapíšeme staré timestampy (mimo okno)
      $oldTimestamps = [time() - 61, time() - 62, time() - 63];
      file_put_contents($file, json_encode($oldTimestamps));

      $middleware = $this->buildMiddleware(['maxAttempts' => 3, 'windowSeconds' => 60, 'key' => $key]);
      $nextCalled = false;

      $middleware->process(new Request(), function(Request $r) use (&$nextCalled) :Response {
         $nextCalled = true;
         return Response::ok([]);
      });

      $this->assertTrue($nextCalled);

      // Cleanup
      if(file_exists($file)){
         unlink($file);
      }
   }

   public function testRuzneKliceMajNezavislyLimit() :void {
      $keyA = 'test_a_' . uniqid();
      $keyB = 'test_b_' . uniqid();

      $middlewareA = $this->buildMiddleware(['maxAttempts' => 2, 'windowSeconds' => 60, 'key' => $keyA]);
      $middlewareB = $this->buildMiddleware(['maxAttempts' => 2, 'windowSeconds' => 60, 'key' => $keyB]);

      $next = fn(Request $r) :Response => Response::ok([]);

      // Vyčerpej limit pro keyA
      $middlewareA->process(new Request(), $next);
      $middlewareA->process(new Request(), $next);
      $responseA = $middlewareA->process(new Request(), $next);

      // keyB je stále volný
      $nextBCalled = false;
      $middlewareB->process(new Request(), function(Request $r) use (&$nextBCalled) :Response {
         $nextBCalled = true;
         return Response::ok([]);
      });

      $this->assertSame(429, $this->responseStatus($responseA));
      $this->assertTrue($nextBCalled);
   }

   /** @param array<string, mixed> $options */
   private function buildMiddleware(array $options) :RateLimitMiddleware {
      return new RateLimitMiddleware($options);
   }

   private function responseStatus(Response $response) :int {
      return (new ReflectionClass($response))->getProperty('status')->getValue($response);
   }

   private function errorCode(Response $response) :string {
      $payload = (new ReflectionClass($response))->getProperty('payload')->getValue($response);

      return $payload['error']['code'];
   }

}
