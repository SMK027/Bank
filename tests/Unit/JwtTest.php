<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;
use App\Support\Jwt;

/**
 * Tests de la classe JWT.
 */
class JwtTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['bank.jwt_secret' => 'test_secret_key_for_jwt_at_least_32_characters_long']);
    }

    public function testEncodeReturnsString(): void
    {
        $token = Jwt::encode(['user_id' => 1, 'username' => 'alice']);
        $this->assertIsString($token);
        $this->assertNotEmpty($token);
    }

    public function testEncodeReturnsThreeParts(): void
    {
        $token = Jwt::encode(['user_id' => 1]);
        $parts = explode('.', $token);
        $this->assertCount(3, $parts);
    }

    public function testDecodeReturnsPayload(): void
    {
        $token = Jwt::encode(['user_id' => 42, 'username' => 'bob']);
        $payload = Jwt::decode($token);

        $this->assertIsArray($payload);
        $this->assertSame(42, $payload['user_id']);
        $this->assertSame('bob', $payload['username']);
    }

    public function testDecodeReturnsNullForInvalidToken(): void
    {
        $this->assertNull(Jwt::decode('invalid.token.here'));
    }

    public function testDecodeReturnsNullForTamperedToken(): void
    {
        $token = Jwt::encode(['user_id' => 1]);
        // Modifier la signature
        $parts = explode('.', $token);
        $parts[2] = 'tampered_signature';
        $tampered = implode('.', $parts);

        $this->assertNull(Jwt::decode($tampered));
    }

    public function testDecodeReturnsNullForExpiredToken(): void
    {
        // TTL de -1 seconde = expiré immédiatement
        $token = Jwt::encode(['user_id' => 1], -1);
        $this->assertNull(Jwt::decode($token));
    }

    public function testDecodeReturnsNullForMalformedString(): void
    {
        $this->assertNull(Jwt::decode('not-a-jwt'));
    }

    public function testPayloadContainsIatAndExp(): void
    {
        $token = Jwt::encode(['user_id' => 1], 3600);
        $payload = Jwt::decode($token);

        $this->assertArrayHasKey('iat', $payload);
        $this->assertArrayHasKey('exp', $payload);
        $this->assertSame($payload['iat'] + 3600, $payload['exp']);
    }
}
