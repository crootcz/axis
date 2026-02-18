<?php declare(strict_types=1);

namespace Axis\Api;

use Axis\Attribute\FromQuery;
use Axis\Contract\HandlerInterface;
use Axis\Http\PagedList;
use Axis\Http\Request;
use Axis\Http\Response;
use Axis\Resource\Product\ProductItem;

final class ProductListGet
   implements HandlerInterface
{

   #[FromQuery]
   public string $sort = 'name';

   #[FromQuery]
   public int $page = 1;

   public function handle(Request $request) :Response {
      $rows = [
         ['id' => 1, 'name' => 'Produkt A'],
         ['id' => 2, 'name' => 'Produkt B'],
      ];

      return Response::listing(
         new PagedList(
            items:   array_map(ProductItem::fromRow(...), $rows),
            page:    $this->page,
            perPage: 20,
            total:   2,
            filters: ['sort' => $this->sort],
         ),
      );
   }

}
