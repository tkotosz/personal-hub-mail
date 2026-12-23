<?php

declare(strict_types=1);

namespace App\Tests\Doubles;

use App\Domain\SenderAnswer;
use App\Domain\Senders;
use App\Domain\Unsubscribe;

/** The senders' servers: they answer what the test says, and keep the addresses they were asked at. */
final class StandInSenders implements Senders
{
    public SenderAnswer $answer = SenderAnswer::Accepted;
    /** @var list<string> */
    public array $asked = [];

    public function askToStop(Unsubscribe $unsubscribe): SenderAnswer
    {
        $this->asked[] = $unsubscribe->address;

        return $this->answer;
    }
}
