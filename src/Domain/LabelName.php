<?php

declare(strict_types=1);

namespace App\Domain;

/** The name of a new label: 1 to 225 characters (Gmail's most); a slash puts it under another. */
final readonly class LabelName
{
    private const int MOST = 225;

    private function __construct(private string $name)
    {
    }

    public static function from(string $name): self|InvalidLabelName
    {
        $name = trim($name);

        return match (true) {
            $name === '' => new InvalidLabelName('A label needs a name.'),
            mb_strlen($name) > self::MOST => new InvalidLabelName('A label\'s name has at most 225 characters.'),
            default => new self($name),
        };
    }

    public function asString(): string
    {
        return $this->name;
    }

    public function equals(self $other): bool
    {
        return $this->name === $other->name;
    }
}
