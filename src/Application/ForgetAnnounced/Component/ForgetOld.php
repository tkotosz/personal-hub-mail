<?php

declare(strict_types=1);

namespace App\Application\ForgetAnnounced\Component;

use App\Application\ForgetAnnounced\Data\Forgotten;
use App\Application\ForgetAnnounced\Data\PurgeRound;
use App\Domain\ReceivedMessages;
use Psr\Clock\ClockInterface;

/** The ids announced more than 30 days ago forgotten. The store can be down: that throws. */
final readonly class ForgetOld
{
    public const string KEEP = '-30 days';

    public function __construct(private ReceivedMessages $received, private ClockInterface $clock)
    {
    }

    public function __invoke(PurgeRound $round): Forgotten
    {
        return new Forgotten($this->received->forgetBefore($this->clock->now()->modify(self::KEEP)));
    }
}
