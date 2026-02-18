<?php declare(strict_types=1);

namespace Axis\Attribute;

#[\Attribute(\Attribute::TARGET_PROPERTY)]
final readonly class FromHeader
{

   public function __construct(
      public ?string $name = null,
   ) {}

}
