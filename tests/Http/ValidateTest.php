<?php declare(strict_types=1);

namespace Axis\Tests\Http;

use Axis\HandlerResolver;
use Axis\Http\Request;
use Axis\Http\Response;
use Axis\Tests\Fixtures\ValidateHandler;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class ValidateTest extends TestCase
{

   public function testValidEmailPasses() :void {
      $request = new Request(
         body: ['email' => 'test@example.com', 'username' => 'jan'],
         contentType: 'application/json',
      );
      $result = HandlerResolver::resolve(ValidateHandler::class, $request, []);

      $this->assertInstanceOf(ValidateHandler::class, $result);
      $this->assertSame('test@example.com', $result->email);
   }

   public function testInvalidEmailReturns422() :void {
      $request = new Request(
         body: ['email' => 'not-an-email', 'username' => 'jan'],
         contentType: 'application/json',
      );
      $result = HandlerResolver::resolve(ValidateHandler::class, $request, []);

      $this->assertInstanceOf(Response::class, $result);
      $payload = $this->getPayload($result);
      $this->assertSame(422, $payload['meta']['status']);
      $this->assertArrayHasKey('email', $payload['error']['fields']);
   }

   public function testRequiredEmailMissingReturns422() :void {
      $request = new Request(
         body: ['username' => 'jan'],
         contentType: 'application/json',
      );
      $result = HandlerResolver::resolve(ValidateHandler::class, $request, []);

      $this->assertInstanceOf(Response::class, $result);
      $payload = $this->getPayload($result);
      $this->assertArrayHasKey('email', $payload['error']['fields']);
   }

   public function testUsernameTooShortReturns422() :void {
      $request = new Request(
         body: ['email' => 'a@b.cz', 'username' => 'ab'],
         contentType: 'application/json',
      );
      $result = HandlerResolver::resolve(ValidateHandler::class, $request, []);

      $this->assertInstanceOf(Response::class, $result);
      $payload = $this->getPayload($result);
      $this->assertArrayHasKey('username', $payload['error']['fields']);
   }

   public function testUsernameTooLongReturns422() :void {
      $request = new Request(
         body: ['email' => 'a@b.cz', 'username' => str_repeat('x', 21)],
         contentType: 'application/json',
      );
      $result = HandlerResolver::resolve(ValidateHandler::class, $request, []);

      $this->assertInstanceOf(Response::class, $result);
      $payload = $this->getPayload($result);
      $this->assertArrayHasKey('username', $payload['error']['fields']);
   }

   public function testQueryIntMinValidation() :void {
      $request = new Request(
         query: ['page' => '0'],
         body: ['email' => 'a@b.cz', 'username' => 'jan'],
         contentType: 'application/json',
      );
      $result = HandlerResolver::resolve(ValidateHandler::class, $request, []);

      $this->assertInstanceOf(Response::class, $result);
      $payload = $this->getPayload($result);
      $this->assertArrayHasKey('page', $payload['error']['fields']);
   }

   public function testQueryIntMaxValidation() :void {
      $request = new Request(
         query: ['page' => '101'],
         body: ['email' => 'a@b.cz', 'username' => 'jan'],
         contentType: 'application/json',
      );
      $result = HandlerResolver::resolve(ValidateHandler::class, $request, []);

      $this->assertInstanceOf(Response::class, $result);
      $payload = $this->getPayload($result);
      $this->assertArrayHasKey('page', $payload['error']['fields']);
   }

   /** @return array<string, mixed> */
   private function getPayload(Response $response) :array {
      $reflection = new ReflectionClass($response);
      $prop = $reflection->getProperty('payload');

      return $prop->getValue($response);
   }

}
