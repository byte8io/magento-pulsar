<?php

declare(strict_types=1);

namespace Byte8\Pulsar\Model\Collector\LogError;

/**
 * Recognises Magento's own customer-input validation messages in the logs.
 *
 * Since 2.4.7 the checkout address validators (telephone, street, city, name)
 * reject input outside a character allowlist, and the shipping-information
 * endpoint logs the rejection at CRITICAL before returning it to the shopper as
 * an input error. A customer typing "5+7" in a street or pasting a
 * non-breaking space into a city therefore lands in exception.log next to real
 * faults. These lines are expected store behaviour, not incidents: they must
 * not flip the collector to critical and must not raise a "new log error type"
 * alert. They are still worth seeing — the same rejection repeating several
 * times in a few minutes is one shopper stuck on the form — so they are counted
 * per field and reported separately.
 *
 * Pure function of its input (no Magento dependencies), unit-tested outside a
 * Magento install.
 */
class InputRejectionClassifier
{
    /** Same-field rejections no further apart than this are one shopper retrying. */
    public const BURST_GAP_SECONDS = 600;

    /** Minimum size of such a run to report it as a burst. */
    public const BURST_MIN_COUNT = 4;

    /** Distinct messages reported per run. */
    public const MAX_ENTRIES = 10;

    /**
     * Built-in patterns: the opening words of each core validator message,
     * matched on word boundaries so "Invalid cityscape" is not a city
     * rejection. Taken from Magento\Customer\Model\Validator\{Telephone,
     * Street,City,Name}; the strings are hard-coded English in core (not passed
     * through __()), so they are stable across store locales.
     */
    private const BUILTIN_PATTERNS = [
        '/\binvalid phone number\b/iu' => 'telephone',
        '/\binvalid street address\b/iu' => 'street',
        '/\binvalid city\b/iu' => 'city',
        '/\bfirst name is not valid\b/iu' => 'firstname',
        '/\blast name is not valid\b/iu' => 'lastname',
        '/\bmiddle name is not valid\b/iu' => 'middlename',
    ];

    /** @var array<string, string> regex => field */
    private array $patterns;

    /**
     * @param array<string, string> $extraPatterns operator patterns, substring => field
     */
    public function __construct(array $extraPatterns = [])
    {
        $this->patterns = self::BUILTIN_PATTERNS;
        foreach ($extraPatterns as $substring => $field) {
            $substring = trim((string) $substring);
            $field = strtolower(trim((string) $field));
            if ($substring !== '' && $field !== '') {
                $this->patterns['/' . preg_quote($substring, '/') . '/iu'] = $field;
            }
        }
    }

    /**
     * The rejected field when the message is a customer-input validation
     * message, null when it is an ordinary error.
     */
    public function classify(string $message): ?string
    {
        foreach ($this->patterns as $regex => $field) {
            if (preg_match($regex, $message) === 1) {
                return $field;
            }
        }

        return null;
    }

    /**
     * Parse operator-configured patterns: one per line, "field: substring".
     * A line without a colon is kept under the field "other".
     *
     * @return array<string, string> substring => field
     */
    public static function parsePatterns(string $raw): array
    {
        $parsed = [];
        foreach (preg_split('/\r\n|\r|\n/', $raw) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $colon = strpos($line, ':');
            if ($colon === false) {
                $parsed[$line] = 'other';
                continue;
            }
            $field = trim(substr($line, 0, $colon));
            $substring = trim(substr($line, $colon + 1));
            if ($field !== '' && $substring !== '') {
                $parsed[$substring] = $field;
            }
        }

        return $parsed;
    }

    /**
     * Aggregate the rejections captured this run.
     *
     * @param list<array{field: string, timestamp: string, message: string}> $hits
     * @return array{
     *   count: int,
     *   fields: array<string, int>,
     *   bursts: list<array{field: string, count: int, from: string, to: string}>,
     *   entries: list<array{signature: string, level: string, field: string, message: string,
     *     count: int, first_seen: string, last_seen: string}>
     * }
     */
    public function summarize(array $hits, MessageNormalizer $normalizer): array
    {
        $fields = [];
        $entries = [];
        $byField = [];

        foreach ($hits as $hit) {
            $field = $hit['field'];
            $fields[$field] = ($fields[$field] ?? 0) + 1;
            $byField[$field][] = $hit['timestamp'];

            $signature = hash('sha256', 'INPUT:' . $normalizer->normalize($hit['message']));
            if (isset($entries[$signature])) {
                $entries[$signature]['count']++;
                $entries[$signature]['first_seen'] = min($entries[$signature]['first_seen'], $hit['timestamp']);
                $entries[$signature]['last_seen'] = max($entries[$signature]['last_seen'], $hit['timestamp']);
            } else {
                $entries[$signature] = [
                    'signature' => $signature,
                    'level' => 'INPUT',
                    'field' => $field,
                    'message' => $hit['message'],
                    'count' => 1,
                    'first_seen' => $hit['timestamp'],
                    'last_seen' => $hit['timestamp'],
                ];
            }
        }

        arsort($fields);
        usort($entries, static fn(array $a, array $b): int => $b['count'] <=> $a['count']);

        return [
            'count' => count($hits),
            'fields' => $fields,
            'bursts' => $this->findBursts($byField),
            'entries' => array_slice(array_values($entries), 0, self::MAX_ENTRIES),
        ];
    }

    /**
     * Runs of >= BURST_MIN_COUNT same-field rejections where consecutive hits are
     * no more than BURST_GAP_SECONDS apart (a shopper retrying every few minutes
     * for half an hour is one run). Without the submitted values Pulsar cannot
     * tell one shopper from a bot, but either way it is the signal that the
     * validator is turning people away.
     *
     * @param array<string, list<string>> $byField field => ISO-8601 timestamps
     * @return list<array{field: string, count: int, from: string, to: string}>
     */
    private function findBursts(array $byField): array
    {
        $bursts = [];
        foreach ($byField as $field => $timestamps) {
            $epochs = [];
            foreach ($timestamps as $ts) {
                $epoch = strtotime($ts);
                if ($epoch !== false) {
                    $epochs[$ts] = $epoch;
                }
            }
            asort($epochs);
            $ordered = array_keys($epochs);
            $n = count($ordered);
            $i = 0;
            while ($i < $n) {
                $j = $i;
                while ($j + 1 < $n && $epochs[$ordered[$j + 1]] - $epochs[$ordered[$j]] <= self::BURST_GAP_SECONDS) {
                    $j++;
                }
                $run = $j - $i + 1;
                if ($run >= self::BURST_MIN_COUNT) {
                    $bursts[] = [
                        'field' => $field,
                        'count' => $run,
                        'from' => $ordered[$i],
                        'to' => $ordered[$j],
                    ];
                }
                $i = $j + 1;
            }
        }

        return $bursts;
    }
}
