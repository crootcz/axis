<?php declare(strict_types=1);

namespace Axis\Resource\Product;

use Axis\Contract\ResourceItemInterface;

final readonly class ProductItem
   implements ResourceItemInterface
{

   /** @param array<string, mixed> $row */
   public static function fromRow(array $row) :self {
      return new self((int)$row['id'], (string)$row['name']);
   }

   private function __construct(
      private int $id,
      private string $name,
   ) {}

   public function jsonSerialize() :mixed {
      return [
         'id'   => $this->id,
         'name' => $this->name,
      ];
   }

}
