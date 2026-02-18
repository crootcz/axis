<?php declare(strict_types=1);

namespace Axis\Tests\Middleware;

use Axis\Exception\UnauthorizedException;
use Axis\Http\Request;
use Axis\Http\Response;
use Axis\Middleware\AuthMiddleware;
use PHPUnit\Framework\TestCase;

/**
 * Unit testy pro AuthMiddleware — pouze cesty bez DB lookup.
 * Integrační testy (platný/neplatný token) jsou v Integration/AuthMiddlewareTest.php.
 */
final class AuthMiddlewareTest extends TestCase
{

   private AuthMiddleware $middleware;

   protected function setUp() :void {
      $this->middleware = new AuthMiddleware();
   }

   protected function tearDown() :void {
      unset($_SERVER['HTTP_AUTHORIZATION']);
   }

   public function testChybejiciHeaderVraci401() :void {
      unset($_SERVER['HTTP_AUTHORIZATION']);

      $this->expectException(UnauthorizedException::class);
      $this->middleware->process(new Request(), $this->neverCalledNext());
   }

   public function testHeaderBezBearerPrefixuVraci401() :void {
      $_SERVER['HTTP_AUTHORIZATION'] = 'Basic abc123';

      $this->expectException(UnauthorizedException::class);
      $this->middleware->process(new Request(), $this->neverCalledNext());
   }

   public function testBearerBezMezeryVraci401() :void {
      // "Bearer" bez mezery → preg_match('/^Bearer\s+(\S+)$/i') selže → UnauthorizedException
      $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer';

      $this->expectException(UnauthorizedException::class);
      $this->middleware->process(new Request(), $this->neverCalledNext());
   }

   // -------------------------------------------------------------------------

   /** @return callable(Request):Response */
   private function neverCalledNext() :callable {
      return function(Request $r) :Response {
         $this->fail('$next neměl být zavolán.');
      };
   }

}
