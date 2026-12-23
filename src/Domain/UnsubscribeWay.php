<?php

declare(strict_types=1);

namespace App\Domain;

/** What unsubscribing takes: one request, a web page to open, or an email to send. */
enum UnsubscribeWay: string
{
    case OneClick = 'ONE_CLICK';
    case Web = 'WEB';
    case Mail = 'MAIL';
}
