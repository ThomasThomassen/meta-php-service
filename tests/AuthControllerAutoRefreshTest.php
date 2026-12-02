<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Controllers\AuthController;
use App\Services\TokenService;
use PHPUnit\Framework\TestCase;

final class AuthControllerAutoRefreshTest extends TestCase
{
    private array $originalEnv;
    private array $originalServer;
    private array $originalGet;

    protected function setUp(): void
    {
        $this->originalEnv = $_ENV;
        $this->originalServer = $_SERVER;
        $this->originalGet = $_GET;
        $_ENV['ADMIN_TOKEN'] = 'test-admin';
        $_ENV['IG_ACCESS_TOKEN'] = 'test-token';
        $_ENV['IG_TOKEN_STORAGE'] = '';
        $_ENV['REFRESH_THRESHOLD_DAYS'] = '30';
        $_GET = ['admin_token' => 'test-admin'];
    }

    protected function tearDown(): void
    {
        $_ENV = $this->originalEnv;
        $_SERVER = $this->originalServer;
        $_GET = $this->originalGet;
    }

    public function testValidNoExpiryTokenIsNotRefreshed(): void
    {
        $service = $this->createMock(TokenService::class);
        $service->expects($this->once())->method('debugToken')
            ->with('test-token')->willReturn(['expires_at' => 0, 'is_valid' => true]);
        $service->expects($this->never())->method('refreshLongLived');

        $result = json_decode((new AuthController($service))->autoRefresh(), true);

        $this->assertFalse($result['should_refresh']);
        $this->assertTrue($result['never_expires']);
        $this->assertNull($result['expires_at']);
        $this->assertSame(200, http_response_code());
    }

    public function testInvalidNoExpiryTokenReturnsError(): void
    {
        $service = $this->createMock(TokenService::class);
        $service->method('debugToken')->willReturn(['expires_at' => 0, 'is_valid' => false]);
        $service->expects($this->never())->method('refreshLongLived');

        $result = json_decode((new AuthController($service))->autoRefresh(), true);

        $this->assertSame('auto_refresh_failed', $result['error']);
        $this->assertSame(502, http_response_code());
    }

    public function testNoExpiryTokenWithUnknownValidityReturnsError(): void
    {
        $service = $this->createMock(TokenService::class);
        $service->method('debugToken')->willReturn(['expires_at' => '0']);
        $service->expects($this->never())->method('refreshLongLived');

        $result = json_decode((new AuthController($service))->autoRefresh(), true);

        $this->assertSame('auto_refresh_failed', $result['error']);
        $this->assertSame(502, http_response_code());
    }

    public function testExpiringTokenStillRefreshes(): void
    {
        $service = $this->createMock(TokenService::class);
        $service->method('debugToken')->willReturn(['expires_at' => time() + 86400, 'is_valid' => true]);
        $service->expects($this->once())->method('refreshLongLived')
            ->with('test-token')->willReturn(['access_token' => 'new-test-token']);

        $result = json_decode((new AuthController($service))->autoRefresh(), true);

        $this->assertTrue($result['should_refresh']);
        $this->assertTrue($result['refreshed']);
    }
}
