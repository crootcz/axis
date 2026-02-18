<?php declare(strict_types=1);

namespace Axis;

use Axis\Attribute\Log;
use Axis\Attribute\Middleware;
use Axis\Contract\HandlerInterface;
use Axis\Http\Request;
use Axis\Http\Response;
use Axis\Log\Logger;

final readonly class Router
{

   public function __construct(
      private string $apiDir,
      private string $prefix = '',
   ) {}

   public function dispatch() :never {
      $request = new Request();

      // X-Request-ID — validujeme příchozí (CR/LF injection), nebo generujeme nové
      $incoming = $request->getHeader('X-Request-ID');
      $requestId = ($incoming !== null && preg_match('/^[a-zA-Z0-9._-]{1,64}$/', $incoming))
         ? $incoming
         : bin2hex(random_bytes(8));
      header('X-Request-ID: ' . $requestId);

      $this->run($request->getMethod(), $request->getPath(), $request, $requestId)->send();
      exit;
   }

   /**
    * Spustí kompletní pipeline (resolve → middleware → handler → log) a vrátí Response.
    * Sdíleno s InternalApiConnector — middleware běží identicky jako při HTTP volání.
    */
   public function run(string $method, string $path, Request $request, ?string $requestId = null) :Response {
      $resolved = $this->resolve($method, $path);

      if($resolved === null){
         return Response::error('NOT_FOUND', 'Endpoint not found', 404);
      }

      require_once $resolved['file'];

      /** @var class-string $handlerClass */
      $handlerClass = $resolved['class'];

      if(!is_a($handlerClass, HandlerInterface::class, true)){
         return Response::error('INTERNAL_ERROR', 'Handler does not implement HandlerInterface', 500);
      }

      $handlerOrResponse = HandlerResolver::resolve($handlerClass, $request, $resolved['routeValues']);

      if($handlerOrResponse instanceof Response){
         return $handlerOrResponse;
      }

      $handler = $handlerOrResponse;
      $reflection = HandlerResolver::getReflection($handlerClass);
      $attributes = $reflection->getAttributes(Middleware::class);

      $next = fn(Request $req) :Response => $handler->handle($req);

      foreach(array_reverse($attributes) as $attribute){
         $middlewareAttr = $attribute->newInstance();
         $middlewareClass = $middlewareAttr->class;
         $middlewareInstance = new $middlewareClass($middlewareAttr->options);
         assert($middlewareInstance instanceof \Axis\Contract\MiddlewareInterface);
         $currentNext = $next;
         $next = (fn(Request $req) :Response => $middlewareInstance->process($req, $currentNext));
      }

      $shouldLog = $reflection->getAttributes(Log::class) !== [];
      $start = $shouldLog ? hrtime(true) : 0;

      $response = $next($request);

      if($shouldLog){
         $ms = round((hrtime(true) - $start) / 1_000_000, 2);
         Logger::info('request', [
            'method'      => $request->getMethod(),
            'path'        => $request->getPath(),
            'status'      => $response->getStatus(),
            'duration_ms' => $ms,
            'request_id'  => $requestId,
         ]);
      }

      if($response->getAuditEvent() !== null){
         Logger::info('audit', [
            'event'      => $response->getAuditEvent(),
            'context'    => $response->getAuditContext(),
            'ip'         => $_SERVER['REMOTE_ADDR'] ?? null,
            'status'     => $response->getStatus(),
            'request_id' => $requestId,
         ]);
      }

      return $response;
   }

   /**
    * Rozřeší HTTP metodu a cestu na handler.
    *
    * @return array{class: string, file: string, routeValues: list<string>}|null
    */
   public function resolve(string $method, string $path) :?array {
      if($this->prefix !== ''){
         $normalizedPrefix = '/' . trim($this->prefix, '/');

         if(!str_starts_with($path, $normalizedPrefix)){
            return null;
         }

         $path = substr($path, strlen($normalizedPrefix));
      }

      $segments = array_values(array_filter(explode('/', $path)));

      if($segments === []){
         return null;
      }

      $currentDir = $this->apiDir;
      $routeValues = [];
      $classNameParts = [];

      foreach($segments as $segment){
         // Odmítni path traversal a nevalidní znaky
         if(!preg_match('/^[a-zA-Z0-9_-]+$/', $segment)){
            return null;
         }

         if(is_dir($currentDir . '/' . $segment)){
            $currentDir .= '/' . $segment;
            $classNameParts[] = $this->toCamelCase($segment);
         } else {
            $dynamicDir = $this->findDynamicDir($currentDir);

            if($dynamicDir === null){
               return null;
            }

            $routeValues[] = $segment;
            $currentDir = $dynamicDir;
            $paramName = substr(basename($dynamicDir), 2);
            $classNameParts[] = $this->toCamelCase($paramName);
         }
      }

      $httpMethod = ucfirst(strtolower($method));
      $className = implode('', $classNameParts) . $httpMethod;
      $fullClass = 'Axis\\Api\\' . $className;
      $filePath = $currentDir . '/' . $className . '.php';

      if(!file_exists($filePath)){
         return null;
      }

      return [
         'class' => $fullClass,
         'file' => $filePath,
         'routeValues' => $routeValues,
      ];
   }

   private function findDynamicDir(string $dir) :?string {
      $dirs = glob($dir . '/__*', GLOB_ONLYDIR);

      if($dirs === false || $dirs === []){
         return null;
      }

      if(count($dirs) > 1){
         throw new \LogicException(sprintf(
            'Více __* adresářů nalezeno v %s: %s',
            $dir,
            implode(', ', $dirs),
         ));
      }

      return $dirs[0];
   }

   private function toCamelCase(string $segment) :string {
      $parts = preg_split('/[-_]+/', $segment) ?: [$segment];

      return implode('', array_map(ucfirst(...), $parts));
   }

}
