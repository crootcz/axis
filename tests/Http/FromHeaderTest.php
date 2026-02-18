<?php declare(strict_types=1);

namespace Axis\Tests\Http;

use Axis\HandlerResolver;
use Axis\Http\Request;
use Axis\Http\Response;
use Axis\Tests\Fixtures\HeaderHandler;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class FromHeaderTest extends TestCase
{

   public function testBindsHeaderByPropertyName() :void {
      $request = new Request(
         headers: ['Authorization' => 'Bearer token123', 'X-Api-Key' => 'secret'],
      );
      $result = HandlerResolver::resolve(HeaderHandler::class, $request, []);

      $this->assertInstanceOf(HeaderHandler::class, $result);
      $this->assertSame('Bearer token123', $result->authorization);
   }

   public function testBindsHeaderByExplicitName() :void {
      $request = new Request(
         headers: ['Authorization' => 'Bearer x', 'X-Api-Key' => 'my-key'],
      );
      $result = HandlerResolver::resolve(HeaderHandler::class, $request, []);

      $this->assertInstanceOf(HeaderHandler::class, $result);
      $this->assertSame('my-key', $result->apiKey);
   }

   public function testOptionalHeaderKeepsDefault() :void {
      $request = new Request(
         headers: ['Authorization' => 'Bearer x', 'X-Api-Key' => 'k'],
      );
      $result = HandlerResolver::resolve(HeaderHandler::class, $request, []);

      $this->assertInstanceOf(HeaderHandler::class, $result);
      $this->assertSame('cs', $result->lang);
   }

   public function testOptionalHeaderOverridesDefault() :void {
      $request = new Request(
         headers: ['Authorization' => 'Bearer x', 'X-Api-Key' => 'k', 'Accept-Language' => 'en'],
      );
      $result = HandlerResolver::resolve(HeaderHandler::class, $request, []);

      $this->assertInstanceOf(HeaderHandler::class, $result);
      $this->assertSame('en', $result->lang);
   }

   public function testMissingRequiredHeaderReturns422() :void {
      $request = new Request(
         headers: ['X-Api-Key' => 'k'],
      );
      $result = HandlerResolver::resolve(HeaderHandler::class, $request, []);

      $this->assertInstanceOf(Response::class, $result);
      $payload = $this->getPayload($result);
      $this->assertSame(422, $payload['meta']['status']);
      $this->assertArrayHasKey('authorization', $payload['error']['fields']);
   }

   public function testHeaderLookupIsCaseInsensitive() :void {
      $request = new Request(
         headers: ['AUTHORIZATION' => 'Bearer upper', 'x-api-key' => 'lower-key'],
      );
      $result = HandlerResolver::resolve(HeaderHandler::class, $request, []);

      $this->assertInstanceOf(HeaderHandler::class, $result);
      $this->assertSame('Bearer upper', $result->authorization);
      $this->assertSame('lower-key', $result->apiKey);
   }

   /** @return array<string, mixed> */
   private function getPayload(Response $response) :array {
      $reflection = new ReflectionClass($response);
      $prop = $reflection->getProperty('payload');

      return $prop->getValue($response);
   }

}
