<?php

declare(strict_types=1);

namespace MauticPlugin\FeerCampaignBundle\Service;

use Mautic\PluginBundle\Helper\IntegrationHelper;
use MauticPlugin\FeerCampaignBundle\Exception\ConfigurationException;
use MauticPlugin\FeerCampaignBundle\Integration\FeerCampaignIntegration;

/**
 * Odczyt (odszyfrowanych) ustawień karty „FEER – Integracja SZO i SMS”.
 */
class IntegrationConfig
{
    public const SZO_API_BASE_URL   = 'szo_api_base_url';
    public const SZO_HMAC_SECRET    = 'szo_hmac_secret';
    public const SMS_GATEWAY_URL    = 'sms_gateway_url';
    public const SMS_API_TOKEN      = 'sms_api_token';
    public const SMS_DEFAULT_SENDER = 'sms_default_sender';
    public const SMS_GATEWAY_FORMAT = 'sms_gateway_format';
    public const SMS_TEST_MODE      = 'sms_test_mode';

    /** Adres wysyłki SerwerSMS.pl używany, gdy przy tym formacie pole adresu jest puste. */
    public const SERWERSMS_URL = 'https://api2.serwersms.pl/messages/send_sms.json';

    public const FORMAT_JSON      = 'json';
    public const FORMAT_SERWERSMS = 'serwersms';

    /** Nadawca alfanumeryczny: 1–11 znaków (litery, cyfry, spacja, kropka, myślnik). */
    public const SENDER_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9 .\-]{0,10}$/';

    /** @var array<string, mixed>|null */
    private ?array $keys = null;

    public function __construct(private IntegrationHelper $integrationHelper)
    {
    }

    public function isPublished(): bool
    {
        $integration = $this->integrationHelper->getIntegrationObject(FeerCampaignIntegration::NAME);

        return $integration && $integration->getIntegrationSettings()->getIsPublished();
    }

    public function isSzoConfigured(): bool
    {
        try {
            $this->getSzoBaseUrl();
            $this->getSzoSecret();

            return true;
        } catch (ConfigurationException) {
            return false;
        }
    }

    public function isSmsConfigured(): bool
    {
        try {
            $this->getSmsGatewayUrl();
            $this->getSmsToken();

            return true;
        } catch (ConfigurationException) {
            return false;
        }
    }

    /**
     * @throws ConfigurationException
     */
    public function getSzoBaseUrl(): string
    {
        return rtrim($this->requireHttpsUrl(self::SZO_API_BASE_URL), '/');
    }

    /**
     * @throws ConfigurationException
     */
    public function getSzoSecret(): string
    {
        return $this->require(self::SZO_HMAC_SECRET);
    }

    /**
     * @throws ConfigurationException
     */
    public function getSmsGatewayUrl(): string
    {
        if (self::FORMAT_SERWERSMS === $this->getSmsGatewayFormat()
            && '' === trim((string) ($this->getKeys()[self::SMS_GATEWAY_URL] ?? ''))
        ) {
            if (!$this->isPublished()) {
                throw new ConfigurationException('Integracja „FEER – Integracja SZO i SMS” jest wyłączona.');
            }

            return self::SERWERSMS_URL;
        }

        return $this->requireHttpsUrl(self::SMS_GATEWAY_URL);
    }

    /**
     * @throws ConfigurationException
     */
    public function getSmsToken(): string
    {
        return $this->require(self::SMS_API_TOKEN);
    }

    public function getSmsDefaultSender(): string
    {
        $sender = trim((string) ($this->getKeys()[self::SMS_DEFAULT_SENDER] ?? ''));

        return 1 === preg_match(self::SENDER_PATTERN, $sender) ? $sender : '';
    }

    public function getSmsGatewayFormat(): string
    {
        $format = (string) ($this->getKeys()[self::SMS_GATEWAY_FORMAT] ?? self::FORMAT_SERWERSMS);

        return self::FORMAT_JSON === $format ? self::FORMAT_JSON : self::FORMAT_SERWERSMS;
    }

    /**
     * Tryb testowy SerwerSMS (parametr test=true: walidacja bez wysyłki i opłat).
     */
    public function isSmsTestMode(): bool
    {
        return '1' === (string) ($this->getKeys()[self::SMS_TEST_MODE] ?? '0');
    }

    /**
     * Konsument Messengera działa długo — po zmianie ustawień w panelu trzeba wczytać je od nowa.
     */
    public function reset(): void
    {
        $this->keys = null;
    }

    /**
     * @throws ConfigurationException
     */
    private function require(string $key): string
    {
        if (!$this->isPublished()) {
            throw new ConfigurationException('Integracja „FEER – Integracja SZO i SMS” jest wyłączona.');
        }

        $value = trim((string) ($this->getKeys()[$key] ?? ''));
        if ('' === $value) {
            throw new ConfigurationException(sprintf('Brak ustawienia „%s” w integracji FEER.', $key));
        }

        return $value;
    }

    /**
     * @throws ConfigurationException
     */
    private function requireHttpsUrl(string $key): string
    {
        $url = $this->require($key);
        if (!filter_var($url, FILTER_VALIDATE_URL) || 'https' !== strtolower((string) parse_url($url, PHP_URL_SCHEME))) {
            throw new ConfigurationException(sprintf('Ustawienie „%s” musi być adresem https://.', $key));
        }

        return $url;
    }

    /**
     * @return array<string, mixed>
     */
    private function getKeys(): array
    {
        if (null === $this->keys) {
            $integration = $this->integrationHelper->getIntegrationObject(FeerCampaignIntegration::NAME);
            $this->keys  = $integration ? (array) $integration->getDecryptedApiKeys() : [];
        }

        return $this->keys;
    }
}
