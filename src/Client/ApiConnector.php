<?php declare(strict_types=1);

namespace Axis\Client;

use Axis\Contract\HttpClientInterface;

final class ApiConnector
   implements HttpClientInterface
{

   /** @param array<string, string> $defaultHeaders */
   public function __construct(
      private readonly string $baseUrl,
      private readonly array $defaultHeaders = [],
   ) {}

   /** @param array<string, mixed> $query */
   public function get(string $path, array $query = []) :mixed {
      return $this->request('GET', $this->buildUrl($path, $query));
   }

   /** @param array<string, mixed> $body */
   public function post(string $path, array $body = []) :mixed {
      return $this->request('POST', $this->buildUrl($path), $body);
   }

   /** @param array<string, mixed> $body */
   public function put(string $path, array $body = []) :mixed {
      return $this->request('PUT', $this->buildUrl($path), $body);
   }

   /** @param array<string, mixed> $body */
   public function patch(string $path, array $body = []) :mixed {
      return $this->request('PATCH', $this->buildUrl($path), $body);
   }

   public function delete(string $path) :mixed {
      return $this->request('DELETE', $this->buildUrl($path));
   }

   /**
    * @param non-empty-string $method
    * @param non-empty-string $url
    * @param array<string, mixed>|null $body
    */
   private function request(string $method, string $url, ?array $body = null) :mixed {
      $ch = curl_init();

      $headers = array_values(array_merge(
         ['Accept: application/json'],
         $this->defaultHeaders,
      ));

      if($body !== null){
         $headers[] = 'Content-Type: application/json';
         curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_THROW_ON_ERROR));
      }

      curl_setopt_array($ch, [
         CURLOPT_URL => $url,
         CURLOPT_CUSTOMREQUEST => $method,
         CURLOPT_RETURNTRANSFER => true,
         CURLOPT_HTTPHEADER => $headers,
         CURLOPT_TIMEOUT        => 10,
         CURLOPT_CONNECTTIMEOUT => 5,
      ]);

      $raw = curl_exec($ch);
      $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
      $curlError = curl_error($ch);
      curl_close($ch);

      if($raw === false){
         throw new ApiException($curlError, 'CONNECTION_ERROR', 0);
      }

      /** @var array<string, mixed>|null $payload */
      $payload = json_decode((string) $raw, true);

      if($payload === null){
         throw new ApiException('Neplatná JSON odpověď.', 'INVALID_RESPONSE', $status);
      }

      if(isset($payload['error'])){
         /** @var array<string, mixed> $error */
         $error = $payload['error'];
         throw new ApiException(
            (string) ($error['message'] ?? 'Chyba API.'),
            (string) ($error['code'] ?? 'UNKNOWN_ERROR'),
            $status,
            (array) ($error['fields'] ?? []),
         );
      }

      return $payload['data'] ?? null;
   }

   /** @param array<string, mixed> $query
    *  @return non-empty-string
    */
   private function buildUrl(string $path, array $query = []) :string {
      $url = rtrim($this->baseUrl, '/') . '/' . ltrim($path, '/');

      if($query !== []){
         $url .= '?' . http_build_query($query);
      }

      return $url;
   }

}
