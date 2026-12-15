<?php

declare(strict_types=1);

namespace App\Presentation\Events;


/**
 * The events the service listens to: its queue on the `events` exchange (named after the service)
 * and the routing key patterns bound to it. Gmail granted to mail, or its connection connected
 * again, starts the watch at once. `db:migrate` declares them; the worker consumes them.
 */
final readonly class Subscriptions
{
    public const string QUEUE = 'mail';
    /** the provider of mail's connection (its connections.yaml) */
    public const string PROVIDER = 'gmail';
    /** @var list<string> */
    public const array PATTERNS = ['connections.grant.given', 'connections.connection.connected'];
}
