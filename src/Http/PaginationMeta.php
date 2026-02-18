<?php declare(strict_types=1);

namespace Axis\Http;

final readonly class PaginationMeta
{

   public int $totalPages;

   public function __construct(
      public int $page,
      public int $perPage,
      public int $total,
   ) {
      $this->totalPages = $this->perPage > 0
         ? max(1, (int)ceil($this->total / $this->perPage))
         : 1;
   }

}
