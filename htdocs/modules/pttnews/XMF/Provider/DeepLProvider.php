<?php declare(strict_types=1);

namespace Xmf\Ptt\Provider;

use Xmf\Ptt\AutoTranslateProviderInterface;
use Xmf\Ptt\QuotaManager;
use Xmf\Ptt\CostLedger;

/**
 * Minimal DeepL provider (REST API). For production you’ll likely wrap this with Guzzle/cURL.
 */
final class DeepLProvider implements AutoTranslateProviderInterface
{
    public function __construct(
        private string $apiKey,
        private ?QuotaManager $quota = null,
        private ?CostLedger $ledger = null
    ) {
    }

    public function getName(): string
    {
        return 'deepl';
    }

    /** @inheritDoc */
    public function translateBatch(array $texts, string $sourceLocale, string $targetLocale): array
    {
        $texts = array_values($texts);
        if (!$texts) {
            return [];
        }

        $chars = array_sum(array_map('mb_strlen', $texts));
        if ($this->quota && !$this->quota->allow('deepl', $chars)) {
            throw new \RuntimeException('DeepL quota exceeded');
        }

        $url = 'https://api-free.deepl.com/v2/translate';
        $params = [
            'auth_key'    => $this->apiKey,
            'source_lang' => strtoupper(substr($sourceLocale, 0, 2)),
            'target_lang' => strtoupper(substr($targetLocale, 0, 2)),
        ];
        foreach ($texts as $t) {
            $params['text'][] = $t;
        }

        $opts = [
            'http' => [
                'method'  => 'POST',
                'header'  => "Content-type: application/x-www-form-urlencoded\r\n",
                'content' => http_build_query($params),
                'timeout' => 15,
            ],
        ];

        $raw = @file_get_contents($url, false, stream_context_create($opts));
        if ($raw === false) {
            throw new \RuntimeException('DeepL request failed');
        }

        $json = json_decode($raw, true);
        if (!isset($json['translations']) || !is_array($json['translations'])) {
            throw new \RuntimeException('DeepL unexpected response');
        }

        $out = [];
        foreach ($json['translations'] as $row) {
            $out[] = (string)$row['text'];
        }

        if ($this->ledger) {
            $this->ledger->record('deepl', $targetLocale, $chars, 0);
        }
        if ($this->quota) {
            $this->quota->consume('deepl', $chars);
        }

        return $out;
    }
}
