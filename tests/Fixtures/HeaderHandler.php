<?php declare(strict_types=1);

namespace Axis\Tests\Fixtures;

use Axis\Attribute\FromHeader;
use Axis\Contract\HandlerInterface;
use Axis\Http\Request;
use Axis\Http\Response;

final class HeaderHandler implements HandlerInterface
{

   #[FromHeader]
   public string $authorization;

   #[FromHeader('X-Api-Key')]
   public string $apiKey;

   #[FromHeader('Accept-Language')]
   public string $lang = 'cs';

   public function handle(Request $request) :Response {
      return Response::ok([
         'authorization' => $this->authorization,
         'apiKey'        => $this->apiKey,
         'lang'          => $this->lang,
      ]);
   }

}
