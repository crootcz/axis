<?php declare(strict_types=1);

namespace Axis\Auth;

final readonly class TokenPair
   implements \JsonSerializable
{

   public function __construct(
      public string $accessToken,
      public string $refreshToken,
      public int $expiresIn,
   ) {}

   public function jsonSerialize() :mixed {
      return [
         'accessToken'  => $this->accessToken,
         'refreshToken' => $this->refreshToken,
         'expiresIn'    => $this->expiresIn,
      ];
   }

}
