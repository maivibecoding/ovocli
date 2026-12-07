<?php

declare(strict_types=1);

namespace Stelin\Tests;

use PHPUnit\Framework\TestCase;
use Stelin\Client;
use Stelin\Config;
use Stelin\Service\AuthService;
use Stelin\Tests\Fixtures\RecordingHttpClient;

final class AuthServiceTest extends TestCase
{
    public function testRequestOtpViaSmsUsesV3Endpoint(): void
    {
        $http = new RecordingHttpClient(200, json_encode([
            'response_code' => 'OV00000',
            'data' => [
                'otp' => [
                    'otp_ref_id' => 'ref-sms-1',
                    'type' => 'LOGIN',
                    'reff_type' => 'SMS',
                    'length' => 4,
                    'cooldown_period' => 60,
                ],
            ],
        ]));
        $client = new Client('device-1', $http);
        $auth = new AuthService($client);

        $res = $auth->requestOtp('+62812345678', 'device-1', 'SMS');

        self::assertSame('ref-sms-1', $res['otp']['otp_ref_id']);
        self::assertStringContainsString('v3/user/accounts/otp', (string) $http->lastUrl);

        $sent = json_decode((string) $http->lastBody, true);
        self::assertSame('+62812345678', $sent['msisdn']);
        self::assertSame('device-1', $sent['device_id']);
        self::assertSame(Config::CHANNEL_CODE, $sent['channel_code']);
        self::assertArrayHasKey('otp', $sent);
    }

    public function testRequestOtpViaWhatsAppUsesV4OnboardingEndpoint(): void
    {
        $http = new RecordingHttpClient(200, json_encode([
            'response_code' => 'OV00000',
            'data' => [
                'auth_type' => 'OTP_PIN',
                'otp' => [
                    'otp_ref_id' => 'ref-wa-1',
                    'type' => 'LOGIN',
                    'reff_type' => 'WHATSAPP',
                    'length' => 4,
                    'cooldown_period' => 60,
                ],
                'otp_health_status' => [
                    'available_options' => ['WhatsApp', 'SMS'],
                ],
            ],
        ]));
        $client = new Client('device-1', $http);
        $auth = new AuthService($client);

        $res = $auth->requestOtp('+62812345678', 'device-1', 'WhatsApp');

        self::assertSame('ref-wa-1', $res['otp']['otp_ref_id']);
        self::assertStringContainsString('v4/api/oauth/otp/onboardingType', (string) $http->lastUrl);

        $sent = json_decode((string) $http->lastBody, true);
        self::assertSame('+62812345678', $sent['msisdn']);
        self::assertSame('device-1', $sent['device_id']);
        self::assertSame(Config::CHANNEL_CODE, $sent['channel_code']);
        self::assertSame('WhatsApp', $sent['otp']['channel']);
        self::assertSame('ID', $sent['otp']['locale']);
        self::assertSame('', $sent['otp']['sms_hash']);
    }

    public function testRequestWhatsAppOtpDirectMethod(): void
    {
        $http = new RecordingHttpClient(200, json_encode([
            'response_code' => 'OV00000',
            'data' => [
                'auth_type' => 'OTP_PIN',
                'otp' => [
                    'otp_ref_id' => 'ref-wa-direct',
                    'type' => 'LOGIN',
                    'reff_type' => 'WHATSAPP',
                ],
            ],
        ]));
        $client = new Client('device-1', $http);
        $auth = new AuthService($client);

        $res = $auth->requestWhatsAppOtp('+62812345678', 'device-1');

        self::assertSame('ref-wa-direct', $res['otp']['otp_ref_id']);
        self::assertStringContainsString('v4/api/oauth/otp/onboardingType', (string) $http->lastUrl);
    }

    public function testResolveOnboardingTypeRoutesToV4Endpoint(): void
    {
        $http = new RecordingHttpClient(200, json_encode([
            'response_code' => 'OV00000',
            'data' => [
                'auth_type' => 'PIN',
                'otp' => null,
            ],
        ]));
        $client = new Client('device-1', $http);
        $auth = new AuthService($client);

        $res = $auth->resolveOnboardingType('+62812345678', 'device-1');

        self::assertSame('PIN_ENTRY', $res['next']);
        self::assertSame('PIN', $res['authType']);
        self::assertStringContainsString('v4/api/oauth/otp/onboardingType', (string) $http->lastUrl);
    }
}
