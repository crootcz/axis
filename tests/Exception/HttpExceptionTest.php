<?php declare(strict_types=1);

namespace Axis\Tests\Exception;

use Axis\Exception\ConflictException;
use Axis\Exception\ForbiddenException;
use Axis\Exception\HttpException;
use Axis\Exception\NotFoundException;
use Axis\Exception\UnauthorizedException;
use PHPUnit\Framework\TestCase;

final class HttpExceptionTest extends TestCase
{

   public function testNotFoundExceptionDefaults() :void {
      $e = new NotFoundException();

      $this->assertInstanceOf(HttpException::class, $e);
      $this->assertSame(404, $e->statusCode);
      $this->assertSame('NOT_FOUND', $e->errorCode);
      $this->assertNotEmpty($e->getMessage());
   }

   public function testNotFoundExceptionCustomMessage() :void {
      $e = new NotFoundException('Produkt nenalezen.');

      $this->assertSame('Produkt nenalezen.', $e->getMessage());
      $this->assertSame(404, $e->statusCode);
   }

   public function testUnauthorizedException() :void {
      $e = new UnauthorizedException();

      $this->assertSame(401, $e->statusCode);
      $this->assertSame('UNAUTHORIZED', $e->errorCode);
   }

   public function testForbiddenException() :void {
      $e = new ForbiddenException();

      $this->assertSame(403, $e->statusCode);
      $this->assertSame('FORBIDDEN', $e->errorCode);
   }

   public function testConflictException() :void {
      $e = new ConflictException();

      $this->assertSame(409, $e->statusCode);
      $this->assertSame('CONFLICT', $e->errorCode);
   }

   public function testIsRuntimeException() :void {
      $e = new NotFoundException();

      $this->assertInstanceOf(\RuntimeException::class, $e);
   }

}
