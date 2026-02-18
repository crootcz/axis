<?php declare(strict_types=1);

namespace Axis\Contract;

interface HttpClientInterface
{

   /** @param array<string, mixed> $query */
   public function get(string $path, array $query = []) :mixed;

   /** @param array<string, mixed> $body */
   public function post(string $path, array $body = []) :mixed;

   /** @param array<string, mixed> $body */
   public function put(string $path, array $body = []) :mixed;

   /** @param array<string, mixed> $body */
   public function patch(string $path, array $body = []) :mixed;

   public function delete(string $path) :mixed;

}
