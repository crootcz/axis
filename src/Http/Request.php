<?php declare(strict_types=1);

namespace Axis\Http;

final class Request
{

   /** @var array<string, mixed>|null */
   private ?array $bodyCache = null;

   private bool $jsonParseError = false;

   /**
    * @param array<string, mixed>|null  $query      Injected query (null = čte z $_GET)
    * @param array<string, mixed>|null  $body       Injected body (null = čte z php://input nebo $_POST)
    * @param array<string, string>|null $headers    Injected hlavičky (null = čte z $_SERVER HTTP_*)
    * @param array<string, string>      $params     Route parametry (nastavuje Router přes withParams)
    */
   public function __construct(
      private readonly ?string $method = null,
      private readonly ?string $path = null,
      private readonly ?array $query = null,
      private readonly ?array $body = null,
      private readonly ?string $contentType = null,
      private readonly ?array $headers = null,
      private array $params = [],
   ) {}

   public function getMethod() :string {
      return $this->method ?? strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
   }

   public function getPath() :string {
      if($this->path !== null){
         return $this->path;
      }

      $uri = $_SERVER['REQUEST_URI'] ?? '/';
      $pos = strpos((string) $uri, '?');

      return $pos !== false ? substr((string) $uri, 0, $pos) : (string) $uri;
   }

   public function getParam(string $name) :?string {
      return $this->params[$name] ?? null;
   }

   /** @return array<string, string> */
   public function getParams() :array {
      return $this->params;
   }

   public function getQuery(?string $name = null) :mixed {
      $data = $this->query ?? $_GET;

      if($name === null){
         return $data;
      }

      return $data[$name] ?? null;
   }

   public function getContentType() :string {
      return $this->contentType ?? (string) ($_SERVER['CONTENT_TYPE'] ?? '');
   }

   /** @return array<string, mixed> */
   public function getBody() :array {
      if($this->body !== null){
         return $this->body;
      }

      if($this->bodyCache === null){
         $contentType = $this->getContentType();

         if(str_contains($contentType, 'application/x-www-form-urlencoded')
            || str_contains($contentType, 'multipart/form-data')
         ){
            $this->bodyCache = $_POST;
         } else {
            $input = file_get_contents('php://input') ?: '{}';
            try {
               $decoded = json_decode($input, true, 32, JSON_THROW_ON_ERROR);
               $this->bodyCache = is_array($decoded) ? $decoded : [];
            } catch(\JsonException){
               $this->jsonParseError = true;
               $this->bodyCache = [];
            }
         }
      }

      return $this->bodyCache;
   }

   public function hasJsonParseError() :bool {
      return $this->jsonParseError;
   }

   public function getHeader(string $name) :?string {
      if($this->headers !== null){
         $normalized = strtolower($name);
         foreach($this->headers as $key => $value){
            if(strtolower($key) === $normalized) return $value;
         }
         return null;
      }

      $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));

      if(isset($_SERVER[$key])){
         return $_SERVER[$key];
      }

      // Fallback pro Authorization na Apache/FastCGI konfiguracích
      if(strtolower($name) === 'authorization' && isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])){
         return $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
      }

      return null;
   }

   /** @param array<string, string> $params */
   public function withParams(array $params) :static {
      $clone = clone $this;
      $clone->params = $params;

      return $clone;
   }

}
