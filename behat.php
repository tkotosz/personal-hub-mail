<?php

declare(strict_types=1);

use App\Tests\Application\ChangeConversationsContext;
use App\Tests\Application\ConversationsContext;
use App\Tests\Application\CountLabelContext;
use App\Tests\Application\CreateLabelContext;
use App\Tests\Application\EstimateConversationsContext;
use App\Tests\Application\ForgetAnnouncedContext;
use App\Tests\Application\GetConversationContext;
use App\Tests\Application\GetMessageContext;
use App\Tests\Application\ListConversationsContext;
use App\Tests\Application\ListLabelsContext;
use App\Tests\Application\MailboxContext;
use App\Tests\Application\ReadNewMailContext;
use App\Tests\Application\SaveAttachmentContext;
use App\Tests\Application\SendMailContext;
use App\Tests\Application\TakePushContext;
use App\Tests\Application\UnsubscribeFromSenderContext;
use App\Tests\Application\UpdateMessageContext;
use App\Tests\Application\WatchMailboxContext;
use App\Tests\TestContainer;
use Behat\Config\Config;
use Behat\Config\Profile;
use Behat\Config\Suite;

// The application tests: the scenarios of features/ (one feature per use case), in the business's
// words, run through the use cases on the application's own container with the in-memory stores
// and stand-ins for Gmail and the files service (TestContainer, made anew for each scenario).
// Behat gives each context, and each step, the services they name by type (`autowire`). Every
// context is listed here: the shared ones first, then one per use case. The ways in are tested
// with PHPUnit (tests/Ports/).
return new Config()->withProfile(
    new Profile('default')->withSuite(
        new Suite('application', [
            'services' => TestContainer::class . '::create',
            'autowire' => true,
        ])->withContexts(
            MailboxContext::class,
            ConversationsContext::class,
            TakePushContext::class,
            ReadNewMailContext::class,
            WatchMailboxContext::class,
            SaveAttachmentContext::class,
            SendMailContext::class,
            GetMessageContext::class,
            UpdateMessageContext::class,
            ForgetAnnouncedContext::class,
            ListConversationsContext::class,
            GetConversationContext::class,
            ListLabelsContext::class,
            CountLabelContext::class,
            EstimateConversationsContext::class,
            ChangeConversationsContext::class,
            CreateLabelContext::class,
            UnsubscribeFromSenderContext::class,
        ),
    ),
);
