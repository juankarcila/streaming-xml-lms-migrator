<?php

declare(strict_types=1);

namespace LmsMigrator\Tests\Unit;

use LmsMigrator\Auth\JwtTokenService;
use PHPUnit\Framework\TestCase;

final class JwtTokenServiceTest extends TestCase
{
    public function testIssuesVerifiesAndRejectsExpiredOrTamperedHs256Jwt(): void
    {
        $service = new JwtTokenService('super-secret-signing-key-2026-test', 'lms-gateway');
        $now = 1_765_000_000;

        $token = $service->issue('student-4821', ['role' => 'student', 'scope' => 'enrollments:read'], 600, $now);
        $verified = $service->verify($token, $now + 120);

        self::assertIsArray($verified);
        self::assertSame('student-4821', $verified['sub']);
        self::assertSame('lms-gateway', $verified['iss']);
        self::assertSame('enrollments:read', $verified['scope']);

        // Expired token rejected
        self::assertNull($service->verify($token, $now + 601));

        // Tampered payload rejected
        $parts = explode('.', $token);
        $parts[1] = rtrim(strtr(base64_encode('{"sub":"admin","iss":"lms-gateway","exp":9999999999}'), '+/', '-_'), '=');
        self::assertNull($service->verify(implode('.', $parts), $now + 10));
    }
}
