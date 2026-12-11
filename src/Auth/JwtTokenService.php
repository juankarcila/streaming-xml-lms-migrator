<?php

declare(strict_types=1);

namespace LmsMigrator\Auth;

/**
 * Zero-dependency RFC 7519 HS256 JWT issuer and verifier for cross-portal
 * WordPress REST API (/wp-json/) LMS synchronization.
 */
final class JwtTokenService
{
    public function __construct(
        private readonly string $secret,
        private readonly string $issuer = 'lms-sync-gateway',
    ) {
        if (strlen($secret) < 16) {
            throw new \InvalidArgumentException('JWT secret must be at least 16 characters.');
        }
    }

    /**
     * Issue a signed HS256 JWT token.
     *
     * @param array<string, mixed> $claims
     */
    public function issue(string $subject, array $claims = [], int $ttlSeconds = 900, ?int $now = null): string
    {
        $issuedAt = $now ?? time();
        $header = ['alg' => 'HS256', 'typ' => 'JWT'];
        $payload = array_merge($claims, [
            'iss' => $this->issuer,
            'sub' => $subject,
            'iat' => $issuedAt,
            'exp' => $issuedAt + max(1, $ttlSeconds),
        ]);

        $encodedHeader = $this->base64UrlEncode(json_encode($header, JSON_THROW_ON_ERROR));
        $encodedPayload = $this->base64UrlEncode(json_encode($payload, JSON_THROW_ON_ERROR));
        $signingInput = $encodedHeader . '.' . $encodedPayload;
        $signature = hash_hmac('sha256', $signingInput, $this->secret, true);

        return $signingInput . '.' . $this->base64UrlEncode($signature);
    }

    /**
     * Verify signature, algorithm, issuer, and expiration timestamp using constant-time comparison.
     *
     * @return array<string, mixed>|null
     */
    public function verify(string $jwt, ?int $now = null): ?array
    {
        $parts = explode('.', trim($jwt));
        if (count($parts) !== 3) {
            return null;
        }

        [$encodedHeader, $encodedPayload, $encodedSig] = $parts;
        $headerRaw = $this->base64UrlDecode($encodedHeader);
        $payloadRaw = $this->base64UrlDecode($encodedPayload);
        $sigRaw = $this->base64UrlDecode($encodedSig);

        if ($headerRaw === null || $payloadRaw === null || $sigRaw === null) {
            return null;
        }

        $header = json_decode($headerRaw, true);
        $payload = json_decode($payloadRaw, true);

        if (!is_array($header) || !is_array($payload)) {
            return null;
        }
        if (($header['alg'] ?? '') !== 'HS256') {
            return null;
        }

        $expectedSig = hash_hmac('sha256', $encodedHeader . '.' . $encodedPayload, $this->secret, true);
        if (!hash_equals($expectedSig, $sigRaw)) {
            return null;
        }

        $currentTime = $now ?? time();
        if (!isset($payload['exp']) || !is_int($payload['exp']) || $payload['exp'] <= $currentTime) {
            return null;
        }
        if (($payload['iss'] ?? '') !== $this->issuer) {
            return null;
        }

        return $payload;
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $encoded): ?string
    {
        $padded = strtr($encoded, '-_', '+/');
        $remainder = strlen($padded) % 4;
        if ($remainder !== 0) {
            $padded .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode($padded, true);
        return $decoded !== false ? $decoded : null;
    }
}
