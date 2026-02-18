<?php declare(strict_types=1);

namespace Axis\Attribute;

#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::IS_REPEATABLE)]
final readonly class Middleware
{

   /** @param array<string, mixed> $options */
   public function __construct(
      public string $class,
      public array $options = [],
   ) {}

}
