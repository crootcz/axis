<?php declare(strict_types=1);

namespace Axis\Tests\Fixtures;

use Axis\Attribute\FromBody;
use Axis\Attribute\FromQuery;
use Axis\Attribute\Validate;
use Axis\Contract\HandlerInterface;
use Axis\Http\Request;
use Axis\Http\Response;

final class ValidateHandler implements HandlerInterface
{

   #[FromBody]
   #[Validate(email: true)]
   public string $email;

   #[FromBody]
   #[Validate(min: 3, max: 20)]
   public string $username = '';

   #[FromQuery]
   #[Validate(min: 1, max: 100)]
   public int $page = 1;

   public function handle(Request $request) :Response {
      return Response::ok(['email' => $this->email, 'username' => $this->username, 'page' => $this->page]);
   }

}
