<?php declare(strict_types=1);

namespace Axis\Attribute;

#[\Attribute(\Attribute::TARGET_PROPERTY)]
final readonly class Validate
{

   public function __construct(
      public ?int $min = null,
      public ?int $max = null,
      public bool $email = false,
      public ?string $pattern = null,
   ) {}

}
