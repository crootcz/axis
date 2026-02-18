<?php declare(strict_types=1);

namespace Axis\Tests\Integration;

use Axis\Exception\UnauthorizedException;
use Axis\Http\Request;
use Axis\Http\Response;
use Axis\Middleware\AuthMiddleware;

final class AuthMiddlewareTest extends DatabaseTestCase
{

   private AuthMiddleware $middleware;

   protected function setUp() :void {
      parent::setUp();
      $this->middleware = new AuthMiddleware();
   }

   protected function tearDown() :void {
      unset($_SERVER['HTTP_AUTHORIZATION']);
   }

   public function testNeexistujiciTokenVraci401() :void {
      $this->expectException(UnauthorizedException::class);
      $this->middleware->process(
         $this->requestWithBearer('neexistujici_token_abc'),
         $this->neverCalledNext(),
      );
   }

   public function testVyprslyTokenVraci401() :void {
      $userId = $this->insertUser();
      $token  = $this->insertToken($userId, expired: true);
      $this->expectException(UnauthorizedException::class);
      $this->middleware->process($this->requestWithBearer($token), $this->neverCalledNext());
   }

   public function testRevokovanyTokenVraci401() :void {
      $userId = $this->insertUser();
      $token  = $this->insertToken($userId, revoked: true);
      $this->expectException(UnauthorizedException::class);
      $this->middleware->process($this->requestWithBearer($token), $this->neverCalledNext());
   }

   public function testPlatnyTokenZavolaNext() :void {
      $userId     = $this->insertUser();
      $nextCalled = false;

      $this->middleware->process(
         $this->requestWithBearer($this->insertToken($userId)),
         function(Request $r) use (&$nextCalled) :Response {
            $nextCalled = true;

            return Response::ok([]);
         },
      );

      $this->assertTrue($nextCalled, '$next nebyl zavolán pro platný token.');
   }

   public function testPlatnyTokenNavazujeUserId() :void {
      $userId          = $this->insertUser();
      $capturedRequest = null;

      $this->middleware->process(
         $this->requestWithBearer($this->insertToken($userId)),
         function(Request $r) use (&$capturedRequest) :Response {
            $capturedRequest = $r;

            return Response::ok([]);
         },
      );

      $this->assertSame((string)$userId, $capturedRequest?->getParam('_userId'));
   }

   public function testPlatnyTokenZachovanePuvodniParams() :void {
      $userId          = $this->insertUser();
      $capturedRequest = null;

      $this->middleware->process(
         $this->requestWithBearer($this->insertToken($userId))->withParams(['id' => '42']),
         function(Request $r) use (&$capturedRequest) :Response {
            $capturedRequest = $r;

            return Response::ok([]);
         },
      );

      $this->assertNotNull($capturedRequest);
      $this->assertSame('42', $capturedRequest->getParam('id'));
      $this->assertSame((string)$userId, $capturedRequest->getParam('_userId'));
   }

   // -------------------------------------------------------------------------

   private function requestWithBearer(string $token) :Request {
      $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;

      return new Request();
   }

   /** @return callable(Request):Response */
   private function neverCalledNext() :callable {
      return function(Request $r) :Response {
         $this->fail('$next neměl být zavolán.');
      };
   }

}
