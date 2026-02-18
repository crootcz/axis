<?php declare(strict_types=1);

namespace Axis\Api;

use Axis\Contract\HandlerInterface;
use Axis\Exception\ForbiddenException;
use Axis\Http\Request;
use Axis\Http\Response;
use Axis\OpenApi\Generator;

final class OpenapiGet
   implements HandlerInterface
{

   public function handle(Request $request) :Response {
      if(($_ENV['APP_ENV'] ?? 'prod') !== 'dev'){
         throw new ForbiddenException('OpenAPI spec je dostupný jen v dev prostředí.');
      }

      $config = require __DIR__ . '/../../../config/app.php';

      $generator = new Generator(
         apiDir:  __DIR__ . '/../../Api',
         prefix:  $config['api']['prefix'],
         title:   $config['openapi']['title'],
         version: $config['openapi']['version'],
      );

      return Response::ok($generator->generate());
   }

}
