<?php declare(strict_types=1);

namespace Axis\Tests\Fixtures;

use Axis\Attribute\FromQuery;
use Axis\Contract\HandlerInterface;
use Axis\Http\Request;
use Axis\Http\Response;

final class QueryHandler implements HandlerInterface
{

   #[FromQuery]
   public string $sort = 'name';

   #[FromQuery]
   public int $page = 1;

   public function handle(Request $request) :Response {
      return Response::ok(['sort' => $this->sort, 'page' => $this->page]);
   }

}
