<?php declare(strict_types=1);

namespace Axis\Tests\Http;

use Axis\Contract\ResourceItemInterface;
use Axis\Http\PagedList;
use Axis\Http\PaginationMeta;
use PHPUnit\Framework\TestCase;

final class PagedListTest extends TestCase
{

   public function testPaginaceVypocitaTotalPages() :void {
      $this->assertSame(1, (new PaginationMeta(1, 20, 0))->totalPages);
      $this->assertSame(1, (new PaginationMeta(1, 20, 1))->totalPages);
      $this->assertSame(5, (new PaginationMeta(1, 20, 100))->totalPages);
      $this->assertSame(6, (new PaginationMeta(1, 20, 101))->totalPages);
      $this->assertSame(1, (new PaginationMeta(1, 0, 50))->totalPages);
   }

   public function testPrazdnyListingMaSpravnouStrukturuJson() :void {
      $list = new PagedList(items: [], page: 1, perPage: 20, total: 0);
      $json = json_encode($list, JSON_THROW_ON_ERROR);
      $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

      $this->assertSame([], $data['items']);
      $this->assertArrayHasKey('pagination', $data);
      $this->assertSame(1, $data['pagination']['page']);
      $this->assertSame(20, $data['pagination']['perPage']);
      $this->assertSame(0, $data['pagination']['total']);
      $this->assertSame(1, $data['pagination']['totalPages']);
   }

   public function testFiltersVJsonuPouzeKdyzNeprazdne() :void {
      $bez = new PagedList(items: [], page: 1, perPage: 20, total: 0);
      $s   = new PagedList(items: [], page: 1, perPage: 20, total: 0, filters: ['sort' => 'name']);

      $dataBez = json_decode(json_encode($bez, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
      $dataS   = json_decode(json_encode($s, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);

      $this->assertSame([], $dataBez['filters']);
      $this->assertSame(['sort' => 'name'], $dataS['filters']);
   }

   public function testItemySeSerializujiPresJsonSerializable() :void {
      $item = new class implements ResourceItemInterface {
         public function jsonSerialize() :mixed {
            return ['id' => 99, 'name' => 'Test'];
         }
      };

      $list = new PagedList(items: [$item], page: 1, perPage: 20, total: 1);
      $data = json_decode(json_encode($list, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);

      $this->assertCount(1, $data['items']);
      $this->assertSame(['id' => 99, 'name' => 'Test'], $data['items'][0]);
   }

}
