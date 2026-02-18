<?php declare(strict_types=1);

namespace Axis\Api;

use Axis\Attribute\FromRoute;
use Axis\Contract\HandlerInterface;
use Axis\Http\Request;
use Axis\Http\Response;

final class ProductIdGet
   implements HandlerInterface
{

   #[FromRoute]
   public int $id;

   public function handle(Request $request) :Response {
      return Response::ok(['id' => $this->id, 'name' => 'Produkt ' . $this->id]);
   }

}
