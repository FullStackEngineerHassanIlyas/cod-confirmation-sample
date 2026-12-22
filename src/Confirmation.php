<?php

declare(strict_types=1);

namespace CodConfirmation;

use DateTimeImmutable;

/** Proof that the buyer said yes: on their own link, or on a phone call that a named person recorded. */
final readonly class Confirmation
{
    private function __construct(
        public DateTimeImmutable $at,
        public ?string $calledBy = null,
        public ?string $note = null,
    ) {}

    public static function onLink(DateTimeImmutable $at): self
    {
        return new self($at);
    }

    public static function byPhone(string $calledBy, string $note, DateTimeImmutable $at): self
    {
        if (trim($calledBy) === '' || trim($note) === '') {
            throw new OrderRefused('Write who called the buyer and what the buyer said.');
        }

        return new self($at, trim($calledBy), trim($note));
    }

    /** @param array{at: string, calledBy: ?string, note: ?string} $saved */
    public static function fromArray(array $saved): self
    {
        return new self(new DateTimeImmutable($saved['at']), $saved['calledBy'], $saved['note']);
    }

    /** @return array{at: string, calledBy: ?string, note: ?string} */
    public function toArray(): array
    {
        return ['at' => $this->at->format(DATE_ATOM), 'calledBy' => $this->calledBy, 'note' => $this->note];
    }
}
