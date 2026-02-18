<?php declare(strict_types=1);

namespace Axis\Tests\Integration;

use Axis\Auth\TokenService;
use Axis\Database\Db;

final class TokenServiceTest extends DatabaseTestCase
{

   public function testIssueVratiSpravnouStrukturu() :void {
      $userId = $this->insertUser();
      $result = TokenService::issue($userId);

      $this->assertSame(3600, $result->expiresIn);
      $this->assertNotEmpty($result->accessToken);
      $this->assertNotEmpty($result->refreshToken);
   }

   public function testIssueVygenerujeUnikatniTokeny() :void {
      $userId = $this->insertUser();

      $first  = TokenService::issue($userId);
      $second = TokenService::issue($userId);

      $this->assertNotSame($first->accessToken, $second->accessToken);
      $this->assertNotSame($first->refreshToken, $second->refreshToken);
   }

   public function testIssueUloziTokenDoDb() :void {
      $userId = $this->insertUser();
      $result = TokenService::issue($userId);

      $data = Db::fetch('SELECT * FROM auth_tokens WHERE access_token = %s', $result->accessToken);

      $this->assertNotNull($data);
      $this->assertSame($userId, (int)$data['user_id']);
      $this->assertNull($data['revoked_at']);
   }

   public function testRevokeByAccessNastaviRevokedAt() :void {
      $userId = $this->insertUser();
      $result = TokenService::issue($userId);

      TokenService::revokeByAccess($result->accessToken);

      $data = Db::fetch('SELECT revoked_at FROM auth_tokens WHERE access_token = %s', $result->accessToken);

      $this->assertNotNull($data);
      $this->assertNotNull($data['revoked_at']);
   }

   public function testRevokeByAccessNeovlivniJineTokeny() :void {
      $userId = $this->insertUser();

      $first  = TokenService::issue($userId);
      $second = TokenService::issue($userId);

      TokenService::revokeByAccess($first->accessToken);

      $data = Db::fetch('SELECT revoked_at FROM auth_tokens WHERE access_token = %s', $second->accessToken);

      $this->assertNotNull($data);
      $this->assertNull($data['revoked_at'], 'Druhý token neměl být revokován.');
   }

   public function testFindByRefreshVratiPlatnyZaznam() :void {
      $userId = $this->insertUser();
      $result = TokenService::issue($userId);

      $row = TokenService::findByRefresh($result->refreshToken);

      $this->assertNotNull($row);
      $this->assertSame($userId, (int)$row['user_id']);
   }

   public function testFindByRefreshVratiNullProNeexistujiciToken() :void {
      $row = TokenService::findByRefresh('neexistujici_refresh_token');

      $this->assertNull($row);
   }

   public function testFindByRefreshVratiNullProRevokovanyToken() :void {
      $userId = $this->insertUser();
      [$access, $refresh] = $this->insertTokenPair($userId);

      TokenService::revokeByAccess($access);

      $this->assertNull(TokenService::findByRefresh($refresh));
   }

   public function testFindByRefreshVratiNullProVyprslyRefresh() :void {
      $userId  = $this->insertUser();
      $access  = bin2hex(random_bytes(32));
      $refresh = bin2hex(random_bytes(32));

      Db::execute(
         'INSERT INTO auth_tokens (user_id, access_token, refresh_token, access_expires_at, refresh_expires_at)
          VALUES (%i, %s, %s, %s, %s)',
         $userId, $access, $refresh,
         date('Y-m-d H:i:s', time() + 3600),
         date('Y-m-d H:i:s', time() - 1),
      );

      $this->assertNull(TokenService::findByRefresh($refresh));
   }

}
