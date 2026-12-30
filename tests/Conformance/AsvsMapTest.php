<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Conformance;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** OWASP ASVS 5.0.0: SECURITY.md gives each requirement of levels 1 and 2 one place, with a test or with a reason (Specification §22). */
final class AsvsMapTest extends TestCase
{
    /** The levels by section: the third digit of '1.2' is the level of V1.2.3. */
    private const array LEVELS = [
        '1.1' => '22', '1.2' => '1111122223', '1.3' => '112222222223', '1.4' => '222', '1.5' => '123',
        '2.1' => '122', '2.2' => '112', '2.3' => '12223', '2.4' => '23',
        '3.1' => '3', '3.2' => '113', '3.3' => '12223', '3.4' => '11222233', '3.5' => '11122333', '3.6' => '3', '3.7' => '22333',
        '4.1' => '12233', '4.2' => '23333', '4.3' => '22', '4.4' => '1222',
        '5.1' => '2', '5.2' => '112333', '5.3' => '113', '5.4' => '222',
        '6.1' => '122', '6.2' => '111111112222', '6.3' => '11223333', '6.4' => '112233', '6.5' => '22222333', '6.6' => '2223', '6.7' => '33', '6.8' => '2222',
        '7.1' => '222', '7.2' => '1111', '7.3' => '22', '7.4' => '11222', '7.5' => '223', '7.6' => '22',
        '8.1' => '1233', '8.2' => '1123', '8.3' => '133', '8.4' => '23',
        '9.1' => '111', '9.2' => '1222',
        '10.1' => '22', '10.2' => '223', '10.3' => '22223', '10.4' => '1111122222233333', '10.5' => '22222', '10.6' => '22', '10.7' => '222',
        '11.1' => '2233', '11.2' => '22233', '11.3' => '11233', '11.4' => '1222', '11.5' => '23', '11.6' => '23', '11.7' => '33',
        '12.1' => '12233', '12.2' => '11', '12.3' => '22223',
        '13.1' => '2333', '13.2' => '222223', '13.3' => '2233', '13.4' => '1222233',
        '14.1' => '22', '14.2' => '12223333', '14.3' => '122',
        '15.1' => '12233', '15.2' => '12233', '15.3' => '1222222', '15.4' => '3333',
        '16.1' => '2', '16.2' => '22222', '16.3' => '2222', '16.4' => '222', '16.5' => '2223',
        '17.1' => '23', '17.2' => '22223333', '17.3' => '22',
    ];

    #[Test]
    public function everyRequirementOfLevelsOneAndTwoHasOnePlace(): void
    {
        $expected = [];
        foreach (self::LEVELS as $section => $levels) {
            foreach (str_split($levels) as $index => $level) {
                if ('3' !== $level) {
                    $expected[] = "V{$section}." . ($index + 1);
                }
            }
        }

        $policy = (string) file_get_contents(__DIR__ . '/../../SECURITY.md');
        $tested = self::named($policy, '/^\| (V\d[^|]*) \| [^|]* \| /m');
        $others = self::named($policy, '/^\| (V\d[^|]*) \| [^|]* \|$/m');

        self::assertCount(253, $expected);
        self::assertSame([], array_values(array_diff($expected, $tested, $others)), 'without a place');
        self::assertSame([], array_values(array_intersect($others, $tested)), 'in both tables');
        self::assertSame(array_values(array_unique($others)), $others, 'in two rows');
    }

    /** @return list<string> the requirements in the first cells of a table */
    private static function named(string $policy, string $rows): array
    {
        preg_match_all($rows, $policy, $cells);
        preg_match_all('/V(\d+(?:\.\d+)*)(?:–V\d+\.\d+\.(\d+))?/u', implode(', ', $cells[1]), $names, \PREG_SET_ORDER);
        $named = [];
        foreach ($names as $name) {
            array_push($named, ...self::requirements($name[1], isset($name[2]) ? (int) $name[2] : null));
        }

        return $named;
    }

    /** @return list<string> those of a chapter (3), of a section (14.3), of a range (1.2.5 to 8), or one (1.2.4) */
    private static function requirements(string $name, ?int $last): array
    {
        $parts = explode('.', $name);
        if (3 === \count($parts)) {
            $numbers = range((int) $parts[2], $last ?? (int) $parts[2]);

            return array_map(static fn(int $number): string => "V{$parts[0]}.{$parts[1]}.{$number}", $numbers);
        }

        $found = [];
        foreach (self::LEVELS as $section => $levels) {
            if (str_starts_with("{$section}.", "{$name}.")) {
                array_push($found, ...array_map(static fn(int $number): string => "V{$section}.{$number}", range(1, \strlen($levels))));
            }
        }

        return $found;
    }
}
