<?php

declare(strict_types=1);

namespace Byte8\Pulsar\Test\Unit\Model\Collector\LogError;

use Byte8\Pulsar\Model\Collector\LogError\InputRejectionClassifier;
use Byte8\Pulsar\Model\Collector\LogError\MessageNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class InputRejectionClassifierTest extends TestCase
{
    private InputRejectionClassifier $classifier;

    protected function setUp(): void
    {
        $this->classifier = new InputRejectionClassifier();
    }

    /**
     * The messages are the hard-coded strings from
     * Magento\Customer\Model\Validator\{Telephone,Street,City,Name} (2.4.7+),
     * as they reach exception.log via ShippingInformationManagement's
     * logger->critical($e) — sometimes wrapped by the checkout's own message.
     */
    #[DataProvider('coreMessages')]
    public function testRecognisesCoreValidatorMessages(string $message, string $field): void
    {
        self::assertSame($field, $this->classifier->classify($message));
    }

    public static function coreMessages(): array
    {
        return [
            'telephone charset' => [
                'Invalid Phone Number. Please use 0-9, +, -, (, ), ., / and space.',
                'telephone',
            ],
            'telephone length' => [
                'Invalid Phone Number. The phone number is too long. Enter no more than 255 characters.',
                'telephone',
            ],
            'street' => [
                "Invalid Street Address. Please use A-Z, a-z, 0-9, , - . ' ’ ` & spaces",
                'street',
            ],
            'city with core line break' => [
                "Invalid City. Please use letters, numbers, spaces,\n                and the following characters: - _ ' ’ . , & ( )",
                'city',
            ],
            'first name' => ['First Name is not valid!', 'firstname'],
            'last name' => ['Last Name is not valid!', 'lastname'],
            'middle name' => ['Middle Name is not valid!', 'middlename'],
            'wrapped by checkout' => [
                'The shipping information was unable to be saved. Error: "Invalid City. Please use letters"',
                'city',
            ],
        ];
    }

    #[DataProvider('ordinaryErrors')]
    public function testIgnoresOrdinaryErrors(string $message): void
    {
        self::assertNull($this->classifier->classify($message));
    }

    public static function ordinaryErrors(): array
    {
        return [
            ['Could not find a cart with ID "abc"'],
            ['SQLSTATE[HY000]: General error: 1205 Lock wait timeout exceeded'],
            ['Placing an Order failed (reason: The order was not placed)'],
            ['Invalid cityscape asset'],
        ];
    }

    public function testOperatorPatternsExtendTheBuiltInList(): void
    {
        $classifier = new InputRejectionClassifier(
            InputRejectionClassifier::parsePatterns("postcode: Invalid Postcode\n\nSomething odd\n")
        );

        self::assertSame('postcode', $classifier->classify('Invalid Postcode. Please use digits'));
        self::assertSame('other', $classifier->classify('something odd happened'));
        self::assertSame('city', $classifier->classify('Invalid City.'), 'built-ins survive');
    }

    public function testParsePatternsDropsBlankAndHalfLines(): void
    {
        self::assertSame(
            ['Invalid Postcode' => 'postcode', 'bare' => 'other'],
            InputRejectionClassifier::parsePatterns("postcode: Invalid Postcode\n: nofield\nfield:\n   \nbare")
        );
    }

    /**
     * The Getkapp 2026-11-20..24 pattern: phone rejections in bursts of 4–7
     * tries over 10–36 minutes, a few street, one city. A burst is >= 4
     * same-field hits with no more than 10 minutes between consecutive ones.
     */
    public function testSummarizeCountsFieldsAndFindsBursts(): void
    {
        $phone = 'Invalid Phone Number. Please use 0-9, +, -, (, ), ., / and space.';
        $street = "Invalid Street Address. Please use A-Z, a-z, 0-9, , - . ' ’ ` & spaces";
        $hits = [];
        // Burst 1: 5 phone tries over 12 minutes (gaps of 3 min) — one run, not a 10-min window.
        foreach ([0, 3, 6, 9, 12] as $m) {
            $hits[] = ['field' => 'telephone', 'timestamp' => self::ts('2026-11-20 10:00', $m), 'message' => $phone];
        }
        // Lone phone try two hours later.
        $hits[] = ['field' => 'telephone', 'timestamp' => self::ts('2026-11-20 12:00', 0), 'message' => $phone];
        // Burst 2: 4 tries inside 8 minutes on another day.
        foreach ([0, 2, 5, 8] as $m) {
            $hits[] = ['field' => 'telephone', 'timestamp' => self::ts('2026-11-23 15:00', $m), 'message' => $phone];
        }
        // Street: 3 spread over a day — below the burst floor.
        foreach ([0, 300, 700] as $m) {
            $hits[] = ['field' => 'street', 'timestamp' => self::ts('2026-11-23 08:00', $m), 'message' => $street];
        }

        $summary = $this->classifier->summarize($hits, new MessageNormalizer());

        self::assertSame(13, $summary['count']);
        self::assertSame(['telephone' => 10, 'street' => 3], $summary['fields']);

        self::assertCount(2, $summary['bursts']);
        self::assertSame('telephone', $summary['bursts'][0]['field']);
        self::assertSame(5, $summary['bursts'][0]['count']);
        self::assertSame(self::ts('2026-11-20 10:00', 0), $summary['bursts'][0]['from']);
        self::assertSame(self::ts('2026-11-20 10:00', 12), $summary['bursts'][0]['to']);
        self::assertSame(4, $summary['bursts'][1]['count']);

        self::assertCount(2, $summary['entries']);
        self::assertSame('INPUT', $summary['entries'][0]['level']);
        self::assertSame('telephone', $summary['entries'][0]['field']);
        self::assertSame(10, $summary['entries'][0]['count']);
        self::assertSame(64, strlen($summary['entries'][0]['signature']));
        self::assertNotSame($summary['entries'][0]['signature'], $summary['entries'][1]['signature']);
    }

    public function testSummarizeOfNothingIsEmptyButShaped(): void
    {
        self::assertSame(
            ['count' => 0, 'fields' => [], 'bursts' => [], 'entries' => []],
            $this->classifier->summarize([], new MessageNormalizer())
        );
    }

    private static function ts(string $base, int $plusMinutes): string
    {
        return (new \DateTimeImmutable($base . ':00+00:00'))
            ->modify("+{$plusMinutes} minutes")
            ->format('Y-m-d\TH:i:s.000000+00:00');
    }
}
