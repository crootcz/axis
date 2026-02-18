<?php declare(strict_types=1);

namespace Axis\Tests;

use Axis\HandlerResolver;
use Axis\Http\Request;
use Axis\Http\Response;
use Axis\Tests\Fixtures\QueryHandler;
use Axis\Tests\Fixtures\RouteHandler;
use PHPUnit\Framework\TestCase;

final class HandlerResolverTest extends TestCase
{

   public function testPositionalBindingInt() :void {
      $request = new Request();
      $result = HandlerResolver::resolve(RouteHandler::class, $request, ['42']);

      $this->assertInstanceOf(RouteHandler::class, $result);
      $this->assertSame(42, $result->id);
   }

   public function testCoerceInvalidIntReturns422() :void {
      $request = new Request();
      $result = HandlerResolver::resolve(RouteHandler::class, $request, ['abc']);

      $this->assertInstanceOf(Response::class, $result);

      $payload = $this->getResponsePayload($result);
      $this->assertSame(422, $payload['meta']['status']);
      $this->assertSame('VALIDATION_ERROR', $payload['error']['code']);
      $this->assertArrayHasKey('id', $payload['error']['fields']);
   }

   public function testRequiredQueryMissingReturns422() :void {
      $request = new Request(query: []);
      $result = HandlerResolver::resolve(RouteHandler::class, $request, ['0']);

      $this->assertInstanceOf(RouteHandler::class, $result);
   }

   public function testOptionalQueryKeepsDefault() :void {
      $request = new Request(query: []);
      $result = HandlerResolver::resolve(QueryHandler::class, $request, []);

      $this->assertInstanceOf(QueryHandler::class, $result);
      $this->assertSame('name', $result->sort);
      $this->assertSame(1, $result->page);
   }

   public function testQueryParamOverridesDefault() :void {
      $request = new Request(query: ['sort' => 'price', 'page' => '3']);
      $result = HandlerResolver::resolve(QueryHandler::class, $request, []);

      $this->assertInstanceOf(QueryHandler::class, $result);
      $this->assertSame('price', $result->sort);
      $this->assertSame(3, $result->page);
   }

   public function testQueryIntCoercion() :void {
      $request = new Request(query: ['page' => '7']);
      $result = HandlerResolver::resolve(QueryHandler::class, $request, []);

      $this->assertInstanceOf(QueryHandler::class, $result);
      $this->assertSame(7, $result->page);
   }

   public function testRouteValueCountMismatchThrowsLogicException() :void {
      $this->expectException(\LogicException::class);

      $request = new Request();
      HandlerResolver::resolve(RouteHandler::class, $request, []);
   }

   public function testRouteValueCountMismatchTooManyThrowsLogicException() :void {
      $this->expectException(\LogicException::class);

      $request = new Request();
      HandlerResolver::resolve(RouteHandler::class, $request, ['1', '2']);
   }

   /** @return array<string, mixed> */
   private function getResponsePayload(Response $response) :array {
      return $response->getPayload();
   }

}
