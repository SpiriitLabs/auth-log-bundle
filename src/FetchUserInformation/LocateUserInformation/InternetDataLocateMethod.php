<?php

/*
 * This file is part of the spiriitlabs/auth-log-bundle package.
 * Copyright (c) SpiriitLabs <https://www.spiriit.com/>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Spiriit\Bundle\AuthLogBundle\FetchUserInformation\LocateUserInformation;

use Psr\Log\LoggerInterface;
use Spiriit\Bundle\AuthLogBundle\FetchUserInformation\FetchUserInformationMethodInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The city and the coordinates are only answered with the API key of a paid plan.
 */
class InternetDataLocateMethod implements FetchUserInformationMethodInterface
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly ?LoggerInterface $logger = null,
        #[\SensitiveParameter]
        private readonly ?string $apiKey = null,
    ) {
    }

    public function locate(string $ipAddress): ?LocateValues
    {
        try {
            $response = $this->httpClient->request(
                'GET',
                'https://api.internetdata.io/'.$ipAddress,
                $this->apiKey ? ['auth_bearer' => $this->apiKey] : []
            );

            if (429 === $response->getStatusCode()) {
                return null;
            }

            $location = $response->toArray()['location'];

            // a private or reserved IP address has no country
            if ('' === $location['country']) {
                return null;
            }

            return new LocateValues(
                country: $location['country_name'],
                country_code: $location['country'],
                city: $location['city'] ?? null,
                latitude: $location['latitude'] ?? null,
                longitude: $location['longitude'] ?? null
            );
        } catch (\Throwable $exception) {
            $this->logger?->warning('IP geolocation failed: {message}', [
                'message' => $exception->getMessage(),
                'exception' => $exception,
            ]);

            return null;
        }
    }
}
