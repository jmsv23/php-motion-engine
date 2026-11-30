<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Tests\Unit;

use JmFenixDev\MotionComposition\Kit\FieldSchema;
use JmFenixDev\MotionComposition\Kit\IconSet;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FieldSchema::class)]
final class FieldSchemaTest extends TestCase
{
    private function schema(): FieldSchema
    {
        return new FieldSchema([
            'title' => ['type' => 'text', 'required' => true, 'maxLength' => 10],
            'size' => ['type' => 'enum', 'values' => ['m', 'l']],
            'count' => ['type' => 'number', 'default' => 3],
            'show' => ['type' => 'bool'],
            'icon' => ['type' => 'icon'],
            'image' => ['type' => 'image'],
            'items' => ['type' => 'list', 'min' => 2, 'max' => 3, 'of' => ['type' => 'object', 'fields' => [
                'text' => ['type' => 'text', 'required' => true],
                'icon' => ['type' => 'icon', 'default' => 'check'],
            ]]],
        ]);
    }

    /**
     * @param array<string, mixed> $values
     * @param list<string> $errors
     * @return array<string, mixed>
     */
    private function validate(array $values, array &$errors): array
    {
        $resolve = static fn (string $p): ?string => $p === 'pic.png' ? '/abs/pic.png' : ($p === 'notes.txt' ? '/abs/notes.txt' : null);
        return $this->schema()->validate($values, new IconSet([IconSet::kitDir()]), $resolve, 'f', $errors);
    }

    public function testValidValuesAreNormalised(): void
    {
        $errors = [];
        $out = $this->validate([
            'title' => 'Hello',
            'size' => 'l',
            'show' => false,
            'icon' => 'bolt',
            'image' => 'pic.png',
            'items' => [['text' => 'One'], ['text' => 'Two', 'icon' => 'star']],
        ], $errors);

        self::assertSame([], $errors);
        self::assertSame(3, $out['count'], 'default filled in');
        self::assertSame('/abs/pic.png', $out['image'], 'image path resolved');
        self::assertSame([['text' => 'One', 'icon' => 'check'], ['text' => 'Two', 'icon' => 'star']], $out['items']);
    }

    public function testEveryProblemIsReportedWithItsPath(): void
    {
        $errors = [];
        $this->validate([
            'size' => 'xl',
            'count' => 'three',
            'show' => 'yes',
            'icon' => 'unicorn',
            'image' => 'notes.txt',
            'items' => [['icon' => 'bolt']],
            'colour' => 'red',
        ], $errors);

        self::assertSame([
            'f.colour: unknown field (fields: title, size, count, show, icon, image, items)',
            'f.title: required',
            'f.size: must be one of "m", "l"',
            'f.count: must be a number',
            'f.show: must be true or false',
            'f.icon: unknown icon "unicorn" (see motion-compose catalog)',
            'f.image: notes.txt is not an image (png, jpg, gif, webp, svg, avif)',
            'f.items: needs 2 to 3 items, has 1',
            'f.items[0].text: required',
        ], $errors);
    }

    public function testTextLimitsAndMissingImages(): void
    {
        $errors = [];
        $this->validate(['title' => 'Far too long a title', 'image' => 'gone.png', 'items' => []], $errors);
        self::assertSame([
            'f.title: 20 characters, at most 10',
            'f.image: gone.png does not exist',
            'f.items: needs 2 to 3 items, has 0',
        ], $errors);
    }

    public function testDescribeListsFieldsForTheCatalog(): void
    {
        $lines = $this->schema()->describe();
        self::assertSame('  title      text ≤10, required', $lines[0]);
        self::assertSame('  size       one of m|l', $lines[1]);
        self::assertSame('  items      list of object (2–3)', $lines[6]);
        self::assertSame('      text       text, required', $lines[7]);
        self::assertSame('      icon       icon, default "check"', $lines[8]);
    }
}
