<?php declare(strict_types=1);

namespace Axis\Auth;

use Axis\Database\Db;
use Axis\Exception\AuthException;

final class TokenService
{

   private const int ACCESS_TTL  = 3600;     // 1 hodina
   private const int REFRESH_TTL = 2592000;  // 30 dní

   public static function issue(int $userId) :TokenPair {
      $access  = bin2hex(random_bytes(32));
      $refresh = bin2hex(random_bytes(32));

      $accessExpires  = date('Y-m-d H:i:s', time() + self::ACCESS_TTL);
      $refreshExpires = date('Y-m-d H:i:s', time() + self::REFRESH_TTL);

      Db::execute(
         'INSERT INTO auth_tokens (user_id, access_token, refresh_token, access_expires_at, refresh_expires_at)
          VALUES (%i, %s, %s, %s, %s)',
         $userId, $access, $refresh, $accessExpires, $refreshExpires,
      );

      return new TokenPair($access, $refresh, self::ACCESS_TTL);
   }

   /** Revokuje záznam podle access_token. */
   public static function revokeByAccess(string $token) :void {
      Db::execute(
         'UPDATE auth_tokens SET revoked_at = CURRENT_TIMESTAMP WHERE access_token = %s AND revoked_at IS NULL',
         $token,
      );
   }

   /** @return array<string, mixed>|null */
   public static function findByRefresh(string $token) :?array {
      return Db::fetch(
         'SELECT * FROM auth_tokens
          WHERE refresh_token = %s
            AND refresh_expires_at > CURRENT_TIMESTAMP
            AND revoked_at IS NULL',
         $token,
      );
   }

   /**
    * Atomická rotace refresh tokenu — SELECT FOR UPDATE zabrání race condition
    * při paralelních requestech se stejným tokenem (TOCTOU).
    */
   public static function rotateRefresh(string $refreshToken) :TokenPair {
      /** @var TokenPair */
      return Db::transaction(function() use ($refreshToken) :TokenPair {
         $row = Db::fetch(
            'SELECT * FROM auth_tokens
             WHERE refresh_token = %s
               AND refresh_expires_at > CURRENT_TIMESTAMP
               AND revoked_at IS NULL
             FOR UPDATE',
            $refreshToken,
         );

         if($row === null){
            throw new AuthException('INVALID_TOKEN', 'Refresh token je neplatný nebo vypršel.');
         }

         Db::execute(
            'UPDATE auth_tokens SET revoked_at = CURRENT_TIMESTAMP WHERE id = %i',
            (int)$row['id'],
         );

         return self::issue((int)$row['user_id']);
      });
   }

}
