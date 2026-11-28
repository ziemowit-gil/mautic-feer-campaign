<?php

declare(strict_types=1);

namespace MauticPlugin\FeerCampaignBundle\Service;

use MauticPlugin\FeerCampaignBundle\Exception\ApiException;
use MauticPlugin\FeerCampaignBundle\Exception\ConfigurationException;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Klient API SZO. Każde żądanie:
 * - JSON w treści, podpisany nagłówkiem X-Mautic-Signature = hash_hmac('sha256', <dokładnie wysłany JSON>, sekret),
 * - nagłówek Idempotency-Key (SZO nie powinno dublować operacji przy ponowieniu z kolejki),
 * - timeout 10 s.
 */
class SzoApiClient
{
    public const TIMEOUT = 10.0;

    public function __construct(
        private HttpClientInterface $httpClient,
        private IntegrationConfig $config,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     *
     * @throws ApiException
     * @throws ConfigurationException
     */
    public function post(string $path, array $payload, string $idempotencyKey): array
    {
        $this->config->reset(); // konsument działa długo — zawsze aktualne ustawienia z panelu
        $url    = $this->config->getSzoBaseUrl().'/'.ltrim($path, '/');
        $secret = $this->config->getSzoSecret();

        try {
            $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new ApiException('Nie udało się zakodować danych do JSON: '.$e->getMessage(), false, null, $e);
        }

        try {
            $response = $this->httpClient->request('POST', $url, [
                'headers' => [
                    'Content-Type'       => 'application/json; charset=utf-8',
                    'Accept'             => 'application/json',
                    'X-Mautic-Signature' => self::sign($body, $secret),
                    'Idempotency-Key'    => $idempotencyKey,
                    'User-Agent'         => 'Mautic-FeerCampaignBundle/1.0',
                ],
                'body'         => $body,
                'timeout'      => self::TIMEOUT,
                'max_duration' => self::TIMEOUT + 5,
            ]);

            $status  = $response->getStatusCode();
            $content = $response->getContent(false);
        } catch (HttpClientExceptionInterface $e) {
            $this->logger->warning('FEER SZO: błąd połączenia', ['url' => $url, 'exception' => $e]);

            throw new ApiException('Brak połączenia z SZO: '.$e->getMessage(), true, null, $e);
        }

        $data = json_decode($content, true);

        if ($status >= 500 || 429 === $status) {
            $this->logger->warning('FEER SZO: błąd serwera', ['url' => $url, 'status' => $status]);

            throw new ApiException(sprintf('SZO odpowiedziało błędem %d.', $status), true, $status);
        }

        if ($status >= 400) {
            $message = is_array($data) && isset($data['message']) ? (string) $data['message'] : mb_substr($content, 0, 300);
            $this->logger->error('FEER SZO: żądanie odrzucone', ['url' => $url, 'status' => $status, 'message' => $message]);

            throw new ApiException(sprintf('SZO odrzuciło żądanie (%d): %s', $status, $message), false, $status);
        }

        if (!is_array($data)) {
            throw new ApiException('SZO zwróciło odpowiedź, która nie jest JSON-em.', false, $status);
        }

        return $data;
    }

    public static function sign(string $body, string $secret): string
    {
        return hash_hmac('sha256', $body, $secret);
    }
}
