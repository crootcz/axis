<?php declare(strict_types=1);

namespace Axis\Tests;

use Axis\Router;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{

   private Router $router;

   protected function setUp() :void {
      $this->router = new Router(__DIR__ . '/../src/Api');
   }

   public function testResolvesProductListHandler() :void {
      $result = $this->router->resolve('GET', '/product/list');

      $this->assertNotNull($result);
      $this->assertSame(\Axis\Api\ProductListGet::class, $result['class']);
      $this->assertFileExists($result['file']);
      $this->assertSame([], $result['routeValues']);
   }

   public function testResolvesDynamicSegment() :void {
      $result = $this->router->resolve('GET', '/product/42');

      $this->assertNotNull($result);
      $this->assertSame(\Axis\Api\ProductIdGet::class, $result['class']);
      $this->assertSame(['42'], $result['routeValues']);
   }

   public function testDynamicSegmentCapturesValue() :void {
      $result = $this->router->resolve('GET', '/product/abc-123');

      $this->assertNotNull($result);
      $this->assertSame(['abc-123'], $result['routeValues']);
   }

   public function testReturnsNullForMissingEndpoint() :void {
      $result = $this->router->resolve('GET', '/nonexistent');

      $this->assertNull($result);
   }

   public function testReturnsNullForWrongHttpMethod() :void {
      $result = $this->router->resolve('POST', '/product/list');

      $this->assertNull($result);
   }

   public function testReturnsNullForRootPath() :void {
      $result = $this->router->resolve('GET', '/');

      $this->assertNull($result);
   }

   public function testReturnsNullForEmptyPath() :void {
      $result = $this->router->resolve('GET', '');

      $this->assertNull($result);
   }

   public function testFilePathPointsToCorrectDirectory() :void {
      $result = $this->router->resolve('GET', '/product/list');

      $this->assertNotNull($result);
      $this->assertStringEndsWith('ProductListGet.php', $result['file']);
      $this->assertStringContainsString('product', $result['file']);
      $this->assertStringContainsString('list', $result['file']);
   }

   public function testDynamicSegmentFileInDynamicDirectory() :void {
      $result = $this->router->resolve('GET', '/product/99');

      $this->assertNotNull($result);
      $this->assertStringContainsString('__id', $result['file']);
      $this->assertStringEndsWith('ProductIdGet.php', $result['file']);
   }

   public function testPrefixStrippedBeforeRouting() :void {
      $router = new Router(__DIR__ . '/../src/Api', 'api/v1');

      $result = $router->resolve('GET', '/api/v1/product/list');

      $this->assertNotNull($result);
      $this->assertSame(\Axis\Api\ProductListGet::class, $result['class']);
   }

   public function testPrefixMismatchReturnsNull() :void {
      $router = new Router(__DIR__ . '/../src/Api', 'api/v1');

      $result = $router->resolve('GET', '/product/list');

      $this->assertNull($result);
   }

   public function testPrefixWithDynamicSegment() :void {
      $router = new Router(__DIR__ . '/../src/Api', 'api/v1');

      $result = $router->resolve('GET', '/api/v1/product/42');

      $this->assertNotNull($result);
      $this->assertSame(['42'], $result['routeValues']);
   }

}
