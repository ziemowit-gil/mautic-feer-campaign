<?php

declare(strict_types=1);

namespace MauticPlugin\FeerCampaignBundle\Service;

use MauticPlugin\FeerCampaignBundle\Exception\ApiException;
use MauticPlugin\FeerCampaignBundle\Exception\ConfigurationException;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Wysyłka SMS przez własną bramkę.
 *
 * Format „json”: POST {sms_gateway_url}, Authorization: Bearer {token},
 * treść {"to": "+48…", "from": "…", "message": "…"}.
 *
 * Format „serwersms” (domyślny): ten sam token Bearer, ale treść w formacie API SerwerSMS.pl v2
 * (phone, text, sender, details, utf, test) — adres domyślny IntegrationConfig::SERWERSMS_URL.
 */
class SmsGatewayClient
{
    public const TIMEOUT = 10.0;

    public function __construct(
        private HttpClientInterface $httpClient,
        private IntegrationConfig $config,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @return array{message_id: string|null, raw: array<string, mixed>}
     *
     * @throws ApiException
     * @throws ConfigurationException
     */
    public function send(string $to, string $from, string $message, string $idempotencyKey): array
    {
        $url    = $this->config->getSmsGatewayUrl();
        $token  = $this->config->getSmsToken();
        $format = $this->config->getSmsGatewayFormat();

        $headers = [
            'Authorization'   => 'Bearer '.$token,
            'Accept'          => 'application/json',
            'Idempotency-Key' => $idempotencyKey,
            'User-Agent'      => 'Mautic-FeerCampaignBundle/1.0',
        ];

        $options = [
            'headers'      => $headers,
            'timeout'      => self::TIMEOUT,
            'max_duration' => self::TIMEOUT + 5,
        ];

        if (IntegrationConfig::FORMAT_SERWERSMS === $format) {
            // Polskie znaki SerwerSMS wysyła tylko jako SMS FULL z nadawcą (utf=true, 70 znaków).
            // Bez nadawcy idzie SMS ECO, który ich nie obsługuje — wtedy zamieniamy je na łacińskie.
            $utf = false;
            if (SmsText::measure($message)['unicode']) {
                if ('' !== $from) {
                    $utf = true;
                } else {
                    $message = SmsText::stripPolishDiacritics($message);
                    $utf     = SmsText::measure($message)['unicode'];
                }
            }

            $fields = ['phone' => $to, 'text' => $message, 'details' => 'true'];
            if ('' !== $from) {
                $fields['sender'] = $from;
            }
            if ($utf) {
                $fields['utf'] = 'true';
            }
            if ($this->config->isSmsTestMode()) {
                $fields['test'] = 'true';
            }
            $options['body'] = $fields; // application/x-www-form-urlencoded
        } else {
            $options['json'] = ['to' => $to, 'from' => $from, 'message' => $message];
        }

        try {
            $response = $this->httpClient->request('POST', $url, $options);
            $status   = $response->getStatusCode();
            $content  = $response->getContent(false);
        } catch (HttpClientExceptionInterface $e) {
            $this->logger->warning('FEER SMS: błąd połączenia z bramką', ['url' => $url, 'exception' => $e]);

            throw new ApiException('Brak połączenia z bramką SMS: '.$e->getMessage(), true, null, $e);
        }

        $data = json_decode($content, true);
        $data = is_array($data) ? $data : [];

        if ($status >= 500 || 429 === $status) {
            throw new ApiException(sprintf('Bramka SMS odpowiedziała błędem %d.', $status), true, $status);
        }

        if ($status >= 400) {
            $reason = (string) ($data['error']['message'] ?? $data['message'] ?? mb_substr($content, 0, 300));
            $this->logger->error('FEER SMS: bramka odrzuciła wiadomość', ['status' => $status, 'reason' => $reason]);

            throw new ApiException(sprintf('Bramka SMS odrzuciła wiadomość (%d): %s', $status, $reason), false, $status);
        }

        return IntegrationConfig::FORMAT_SERWERSMS === $format
            ? $this->parseSerwerSms($data)
            : ['message_id' => isset($data['id']) ? (string) $data['id'] : (isset($data['message_id']) ? (string) $data['message_id'] : null), 'raw' => $data];
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array{message_id: string|null, raw: array<string, mixed>}
     *
     * @throws ApiException
     */
    private function parseSerwerSms(array $data): array
    {
        if (isset($data['error'])) {
            throw new ApiException('SerwerSMS: '.($data['error']['message'] ?? 'nieznany błąd'), false);
        }

        $item = $data['items'][0] ?? [];
        if (empty($data['success']) || (int) ($data['queued'] ?? 0) < 1) {
            $reason = (string) ($item['error_message'] ?? 'wiadomość nie została przyjęta');

            throw new ApiException('SerwerSMS: '.$reason, false);
        }

        return ['message_id' => isset($item['id']) ? (string) $item['id'] : null, 'raw' => $data];
    }
}
