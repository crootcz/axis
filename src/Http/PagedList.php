<?php declare(strict_types=1);

namespace Axis\Http;

use Axis\Contract\ResourceItemInterface;

final readonly class PagedList
{

   public PaginationMeta $pagination;

   /**
    * @param list<ResourceItemInterface> $items
    * @param array<string, mixed>        $filters
    */
   public function __construct(
      public array $items,
      int $page,
      int $perPage,
      int $total,
      public array $filters = [],
   ) {
      $this->pagination = new PaginationMeta($page, $perPage, $total);
   }

}
