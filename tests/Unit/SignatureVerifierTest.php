<?php

namespace Tests\Unit;

use App\Domain\Pixelforge\Support\SignatureVerifier;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SignatureVerifierTest extends TestCase
{
    private const SECRET = 'whsec_test';

    #[Test]
    public function it_accepts_a_fresh_valid_signature(): void
    {
        $body = '{"id":"evt_1"}';
        $timestamp = 1_800_000_000;
        $signature = hash_hmac('sha256', "{$timestamp}.{$body}", self::SECRET);

        $this->assertTrue(
            (new SignatureVerifier)->verify($body, "t={$timestamp},v1={$signature}", self::SECRET, $timestamp + 10),
        );
    }

    #[Test]
    public function it_rejects_stale_or_tampered_signatures(): void
    {
        $body = '{"id":"evt_1"}';
        $timestamp = 1_800_000_000;
        $signature = hash_hmac('sha256', "{$timestamp}.{$body}", self::SECRET);

        $this->assertFalse(
            (new SignatureVerifier)->verify($body, "t={$timestamp},v1={$signature}", self::SECRET, $timestamp + 301),
        );

        $this->assertFalse(
            (new SignatureVerifier)->verify('{"id":"evt_2"}', "t={$timestamp},v1={$signature}", self::SECRET, $timestamp),
        );

        $this->assertFalse(
            (new SignatureVerifier)->verify($body, 'nonsense', self::SECRET, $timestamp),
        );

        $this->assertFalse(
            (new SignatureVerifier)->verify($body, "t={$timestamp},v1={$signature}", '', $timestamp),
        );
    }
}
