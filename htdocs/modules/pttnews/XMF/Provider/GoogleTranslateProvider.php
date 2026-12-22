<?php declare(strict_types=1);

namespace Xmf\Ptt\Provider;

use Xmf\Ptt\AutoTranslateProviderInterface;
use Xmf\Ptt\QuotaManager;
use Xmf\Ptt\CostLedger;

/**
 * Minimal Google Translate v2 provider (REST).
 */
final class GoogleTranslateProvider implements AutoTranslateProviderInterface
{
    public function __construct(
        private string $apiKey,
        private ?QuotaManager $quota = null,
        private ?CostLedger $ledger = null
    ) {
    }

    public function getName(): string
    {
        return 'google';
    }

    /** @inheritDoc */
    public function translateBatch(array $texts, string $sourceLocale, string $targetLocale): array
    {
        $texts = array_values($texts);
        if (!$texts) {
            return [];
        }

        $chars = array_sum(array_map('mb_strlen', $texts));
        if ($this->quota && !$this->quota->allow('google', $chars)) {
            throw new \RuntimeException('Google quota exceeded');
        }

        $url = 'https://translation.googleapis.com/language/translate/v2';
        $payload = [
            'q'      => $texts,
            'source' => substr($sourceLocale, 0, 2),
            'target' => substr($targetLocale, 0, 2),
            'format' => 'text',
            'key'    => $this->apiKey,
        ];

        $opts = [
            'http' => [
                'method'  => 'POST',
                'header'  => "Content-Type: application/json\r\n",
                'content' => json_encode($payload, JSON_UNESCAPED_UNICODE),
                'timeout' => 15,
            ],
        ];

        $raw = @file_get_contents($url, false, stream_context_create($opts));
        if ($raw === false) {
            throw new \RuntimeException('Google request failed');
        }

        $json = json_decode($raw, true);
        if (!isset($json['data']['translations']) || !is_array($json['data']['translations'])) {
            throw new \RuntimeException('Google unexpected response');
        }

        $out = [];
        foreach ($json['data']['translations'] as $row) {
            $out[] = (string)$row['translatedText'];
        }

        if ($this->ledger) {
            $this->ledger->record('google', $targetLocale, $chars, 0);
        }
        if ($this->quota) {
            $this->quota->consume('google', $chars);
        }

        return $out;
    }
}
