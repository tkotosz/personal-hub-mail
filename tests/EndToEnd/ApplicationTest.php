<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

/**
 * End to end, a few on purpose: the service booted as `public/index.php` boots it, its middleware
 * included, on the test container's stores and stand-ins; the contract's endpoints answered, the
 * status read through GraphQL, and a push without a signature refused. The rules are the
 * features', the answers the port tests'.
 */
final class ApplicationTest extends TestCase
{
    public function testTheContractsEndpointsAnswer(): void
    {
        $kernel = TestContainer::kernel();

        $health = $kernel->handle(Requests::get('/health'));
        $metrics = $kernel->handle(Requests::get('/metrics'));
        $tools = $kernel->handle(Requests::get('/mcp-tools/admin.graphql'));

        self::assertSame(['status' => 'ok', 'checks' => ['database' => 'ok']], Responses::json($health));
        self::assertStringContainsString("mail_outbox_pending 0\n", (string) $metrics->getBody());
        self::assertStringContainsString("mail_watch_expires_in_seconds 0\n", (string) $metrics->getBody());
        self::assertSame('application/graphql; charset=utf-8', $tools->getHeaderLine('content-type'));
        self::assertStringContainsString('@mcpTool(name: "mail_send", confirm: "always"', (string) $tools->getBody());
        self::assertNotSame('', $health->getHeaderLine('x-correlation-id'), 'the middleware ran');
    }

    public function testTheStatusIsReadAndAPushWithoutSignatureRefused(): void
    {
        $kernel = TestContainer::kernel();

        $status = $kernel->handle(Requests::json('/graphql/admin', ['query' => '{ mailStatus { problem gaps } }']));
        $push = $kernel->handle(Requests::json('/hooks/gmail', ['message' => ['data' => '']]));

        self::assertSame(['data' => ['mailStatus' => ['problem' => null, 'gaps' => 0]]], Responses::json($status));
        self::assertSame(401, $push->getStatusCode());
    }
}
