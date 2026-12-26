<?php

/*
 * This file is part of the spiriitlabs/auth-log-bundle package.
 * Copyright (c) SpiriitLabs <https://www.spiriit.com/>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Spiriit\Bundle\Tests\FetchUserInformation;

use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Spiriit\Bundle\AuthLogBundle\FetchUserInformation\LocateUserInformation\InternetDataLocateMethod;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class InternetDataLocateMethodTest extends TestCase
{
    public function testLocateReturnsTheCountryWithoutAKey(): void
    {
        $response = self::response(['country' => 'FR', 'country_name' => 'France']);

        $result = (new InternetDataLocateMethod(new MockHttpClient($response)))->locate('2001:db8::1');

        self::assertNotNull($result);
        self::assertSame('France', $result->country);
        self::assertSame('FR', $result->country_code);
        self::assertNull($result->city);
        self::assertNull($result->latitude);
        self::assertNull($result->longitude);
        self::assertSame('https://api.internetdata.io/2001:db8::1', $response->getRequestUrl());
        self::assertArrayNotHasKey('authorization', $response->getRequestOptions()['normalized_headers']);
    }

    public function testLocateReturnsTheCityWithAPaidPlansKey(): void
    {
        $response = self::response([
            'country' => 'FR',
            'country_name' => 'France',
            'city' => 'Paris',
            'latitude' => 48.8566,
            'longitude' => 2.3522,
        ]);

        $result = (new InternetDataLocateMethod(new MockHttpClient($response), null, 'a-key'))->locate('192.0.2.1');

        self::assertNotNull($result);
        self::assertSame('Paris', $result->city);
        self::assertSame(48.8566, $result->latitude);
        self::assertSame(2.3522, $result->longitude);
        self::assertSame(['Authorization: Bearer a-key'], $response->getRequestOptions()['normalized_headers']['authorization']);
    }

    public function testLocateReturnsNullForAPrivateIpAddress(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('warning');

        $httpClient = new MockHttpClient(self::response(['country' => '', 'country_name' => '']));

        self::assertNull((new InternetDataLocateMethod($httpClient, $logger))->locate('192.168.1.1'));
    }

    public function testLocateStaysSilentWhenServiceRateLimits(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('warning');

        $httpClient = new MockHttpClient(new MockResponse('{"error":"quota exceeded"}', ['http_code' => 429]));

        self::assertNull((new InternetDataLocateMethod($httpClient, $logger))->locate('192.0.2.1'));
    }

    /**
     * @dataProvider failures
     */
    public function testLocateReturnsNullAndLogsWarningOnFailure(MockResponse $response): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning');

        self::assertNull((new InternetDataLocateMethod(new MockHttpClient($response), $logger))->locate('192.0.2.1'));
    }

    /**
     * @return iterable<string, array{MockResponse}>
     */
    public static function failures(): iterable
    {
        yield 'the key is refused' => [new MockResponse('{"error":"invalid API key"}', ['http_code' => 401])];
        yield 'the host does not answer' => [new MockResponse('', ['error' => 'Could not resolve host'])];
        yield 'the body is not JSON' => [new MockResponse('<html>')];
    }

    /**
     * @param array<string, mixed> $location
     */
    private static function response(array $location): MockResponse
    {
        return new MockResponse(json_encode(['location' => $location], \JSON_THROW_ON_ERROR));
    }
}
