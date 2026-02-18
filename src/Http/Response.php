<?php declare(strict_types=1);

namespace Axis\Http;

final class Response
{

   private ?string $auditEvent = null;

   /** @var array<string, mixed> */
   private array $auditContext = [];

   /** @param array<string, mixed> $payload */
   private function __construct(
      private readonly array $payload,
      private readonly int $status,
   ) {}

   public static function listing(PagedList $data, int $status = 200) :self {
      return new self([
         'data' => $data,
         'meta' => [
            'status' => $status,
            'timestamp' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
         ],
      ], $status);
   }

   public static function ok(mixed $data, int $status = 200) :self {
      return new self([
         'data' => $data,
         'meta' => [
            'status' => $status,
            'timestamp' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
         ],
      ], $status);
   }

   public static function error(string $code, string $message, int $status = 400) :self {
      return new self([
         'error' => [
            'code' => $code,
            'message' => $message,
         ],
         'meta' => [
            'status' => $status,
            'timestamp' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
         ],
      ], $status);
   }

   /** @param array<string, string> $fields */
   public static function validationError(array $fields) :self {
      return new self([
         'error' => [
            'code' => 'VALIDATION_ERROR',
            'message' => 'Validace selhala.',
            'fields' => $fields,
         ],
         'meta' => [
            'status' => 422,
            'timestamp' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
         ],
      ], 422);
   }

   /** @param array<string, mixed> $context */
   public function withAudit(string $event, array $context = []) :self {
      $clone = clone $this;
      $clone->auditEvent = $event;
      $clone->auditContext = $context;
      return $clone;
   }

   /** @return array<string, mixed> */
   public function getPayload() :array {
      return $this->payload;
   }

   public function getAuditEvent() :?string {
      return $this->auditEvent;
   }

   /** @return array<string, mixed> */
   public function getAuditContext() :array {
      return $this->auditContext;
   }

   public function getStatus() :int {
      return $this->status;
   }

   public function send() :void {
      http_response_code($this->status);
      header('Content-Type: application/json; charset=utf-8');
      echo json_encode($this->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
   }

}
