<?php declare(strict_types=1);

namespace Axis\Client;

use Axis\Contract\HttpClientInterface;
use Axis\Http\Request;
use Axis\Http\Response;
use Axis\Router;

/**
 * Volá handlery přímo v paměti — bez HTTP requestu.
 * Middleware (auth, rate limit), validace a výjimky běží identicky jako přes HTTP.
 */
final readonly class InternalApiConnector
   implements HttpClientInterface
{

   public function __construct(private Router $router) {}

   /** @param array<string, mixed> $query */
   public function get(string $path, array $query = []) :mixed {
      return $this->call('GET', $path, query: $query);
   }

   /** @param array<string, mixed> $body */
   public function post(string $path, array $body = []) :mixed {
      return $this->call('POST', $path, body: $body);
   }

   /** @param array<string, mixed> $body */
   public function put(string $path, array $body = []) :mixed {
      return $this->call('PUT', $path, body: $body);
   }

   /** @param array<string, mixed> $body */
   public function patch(string $path, array $body = []) :mixed {
      return $this->call('PATCH', $path, body: $body);
   }

   public function delete(string $path) :mixed {
      return $this->call('DELETE', $path);
   }

   /**
    * @param array<string, mixed> $query
    * @param array<string, mixed> $body
    */
   private function call(string $method, string $path, array $query = [], array $body = []) :mixed {
      $request = new Request(
         method: $method,
         path: $path,
         query: $query,
         body: $body !== [] ? $body : null,
         contentType: $body !== [] ? 'application/json' : null,
      );

      $response = $this->router->run($method, $path, $request);

      return $this->unwrap($response);
   }

   /** Rozbalí envelope — vrátí data, nebo hodí ApiException. */
   private function unwrap(Response $response) :mixed {
      $payload = $response->getPayload();

      if(isset($payload['error'])){
         /** @var array<string, mixed> $error */
         $error = $payload['error'];
         throw new ApiException(
            (string) ($error['message'] ?? 'Chyba API.'),
            (string) ($error['code'] ?? 'UNKNOWN_ERROR'),
            (int) ($payload['meta']['status'] ?? 400),
            (array) ($error['fields'] ?? []),
         );
      }

      return $payload['data'] ?? null;
   }

}
