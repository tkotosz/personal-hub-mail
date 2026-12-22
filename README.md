# mail

The [personal-hub](https://github.com/tkotosz/personal-hub) app for the owner's Gmail. When new
mail arrives, Gmail tells the hub within seconds (Gmail's push, no polling), and mail announces
each new message once as the event `mail.message.received`, so the owner's automations rules can
react ("when an electricity bill arrives, put its PDF into the bills import folder"). It also
reads a message, saves an attachment to the hub's files, archives or labels a message, and sends
mail from the owner's Gmail.
Headless: Claude's tools `mail_*` and the admin app's Mail screen. Built with the
[Turnout](https://turnout.readthedocs.io/) framework.

## How new mail is found

1. A **watch** (`users.watch`) makes Gmail publish every change of the mailbox to a Google Cloud
   Pub/Sub topic. Gmail ends a watch after 7 days: the worker renews it daily, and starts it at
   once when Gmail is granted to mail (connections' `connections.grant.given`) or the owner asks
   (`renewMailWatch`).
2. A Pub/Sub **push subscription** POSTs each change to `https://<API_HOST>/hooks/gmail`, signed
   with an OpenID Connect token of a service account. mail checks the signature against Google's
   keys, the audience (that URL), the service account and that its address is verified, keeps the
   newest point of the mailbox's history it names, and answers 204 at once. Anything else is 401.
3. The **worker** then reads the history since the last point read (`users.history.list`,
   `messageAdded`) and announces each new message once. New mail is anything added that is no
   draft, nothing the owner sent (mail to the owner's own address too), no spam, nothing in the
   trash and no chat; mail a Gmail filter archives counts. Gmail filters stay the owner's way to
   sort mail: a filter labels the bills, a rule checks the label.
4. **Nothing is lost:** each push makes the worker read everything since the last point, so a
   dropped push is picked up by the next one, and every watch renewal reads once more (a dropped
   last push waits at most a day). When Gmail no longer has the history (it keeps about a week),
   the mail received since the last read is searched instead (`messages.list`) and the gap counted.
5. Without a connection, or when Gmail does not answer, the problem is kept (`mailStatus`) and
   the next read waits a minute; a failed watch is tried again after an hour.

mail keeps no copy of a message: only the mailbox's state (history point, watch, last problem)
and the ids of the messages announced, for 30 days.

## The events

`mail.message.received`, `subject` = Gmail's message id, `data`:

```json
{
  "id": "18c1f2a3b4c5d6e7",
  "threadId": "18c1f2a3b4c5d6e7",
  "from": { "address": "billing@example.org", "name": "Example Energy" },
  "to": [{ "address": "owner@example.org", "name": null }],
  "subject": "Your December bill",
  "receivedAt": "2026-12-15T08:00:00.000Z",
  "labels": ["INBOX", "Bills"],
  "attachments": [{ "name": "bill.pdf", "mimeType": "application/pdf", "size": 48213 }]
}
```

More than the hub's usual thin event, so a rule's `check` can test sender, subject and labels
without a call first; the body is never in the event (`mail_get` reads it).

What mail itself changed in the mailbox is announced too, `subject` = the message's id; never what
the owner does in Gmail:

- `mail.message.archived` `{ "id" }`: it left the inbox;
- `mail.message.labeled` `{ "id", "added", "removed" }`: labels added or taken away, by name;
- `mail.message.sent` `{ "id" }`: mail sent.

Marking a message read or unread, or moving it back to the inbox, announces nothing. Gmail made the
change by then, so an event that cannot be recorded is lost (a warning in the log), and the change
still succeeds: a caller told otherwise would send the same mail again.

## Tools and API

- `mail_status` (`mailStatus`): the problem, the watch and its expiry, the last push and read,
  gaps, the messages announced last.
- `mail_get` (`mailMessage`): a message's headers, labels, attachments and plain-text body.
- `mail_save_attachment` (`saveMailAttachment`): an attachment to
  `mail/attachments/<yyyy-mm>/<message id>/<name>` in the hub's files; saving it again gives the
  same file. A rule moves it on with `files_move`.
- `mail_update` (`updateMailMessage`): one message (not its conversation) archived (`inbox:
  false`) or moved back to the inbox, marked read or unread, labels added or taken away by name (a
  label that does not exist is `LABEL_NOT_FOUND`: mail never makes labels). Gives the labels
  afterwards; a change into the state the message is in already succeeds, so a retried rule step is
  harmless. Never trashes or deletes, and trash, spam, drafts, sent mail and chats are left to
  Gmail. A change is no new mail: it is never announced as received.
- `mail_send` (`sendMail`), marked `confirm: "always"`: mail to 1 to 20 addresses, a subject, plain
  text, files from `mail/` attached (at most 10, 18 MB in all). Notifying the owner is the
  notifier's job, not this.
- `renewMailWatch`: the watch now (the Mail screen's button).

## Gmail's push

Once per Google Cloud project, the one whose OAuth client the Gmail connection uses (the watch's
topic must be in that project). With `gcloud`, `<project>` and `<api host>` filled in:

```sh
gcloud services enable gmail.googleapis.com pubsub.googleapis.com --project <project>
gcloud pubsub topics create gmail-push --project <project>
gcloud pubsub topics add-iam-policy-binding gmail-push --project <project> \
  --member=serviceAccount:gmail-api-push@system.gserviceaccount.com --role=roles/pubsub.publisher
gcloud iam service-accounts create gmail-push-sender --project <project> \
  --display-name="Signs Gmail push deliveries to the hub"
gcloud pubsub subscriptions create gmail-push-hub --project <project> --topic gmail-push \
  --push-endpoint=https://<api host>/hooks/gmail \
  --push-auth-service-account=gmail-push-sender@<project>.iam.gserviceaccount.com \
  --push-auth-token-audience=https://<api host>/hooks/gmail \
  --expiration-period=never --ack-deadline=10
```

Then `~/.config/personal-hub/mail-push.env` (private, never in git) holds
`MAIL_PUBSUB_TOPIC=projects/<project>/topics/gmail-push` and
`MAIL_PUSH_SENDER=gmail-push-sender@<project>.iam.gserviceaccount.com`; `make deploy` writes them
into the server's `.env`. The connection: on the admin app's Connections screen, a connection
"Gmail" of the provider `gmail` (`public/connections.yaml`) with a client of the same project,
the scopes `gmail.modify` (reading and label changes; it covers what `gmail.readonly` allows) and
`gmail.send`, granted to mail. A connection made before `mail_update` (with `gmail.readonly` and
`gmail.send`) keeps reading and sending; `mail_update` answers `MISSING_SCOPE` until the owner
makes a new connection with `gmail.modify` too and grants it to mail. Use stays well inside Pub/Sub's
free 10 GiB a month.

## Running it

personal-hub runs beside it (`../personal-hub`, `make up` there):

```sh
make up        # .env.docker with its database, broker user and token (bin/add-service), build, start, compose the schemas
make test      # Behat and PHPUnit in containers, with a PostgreSQL of its own (ports 59300-59399)
make lint      # PHPStan (level max, the layers) and PHPCS
make down
make deploy    # the latest main commit to the server, once its image is on Docker Hub
```

Locally Gmail's push is not set up: the watch says `NOT_CONFIGURED`. In personal-hub,
`make contract-verify` checks it with the other services.

## Failed runs

A run where a step threw (a request, Gmail's push included, a command, a use case run from a
resolver, the event handler or the worker) is kept as a file in `var/traces/`, on the volume
`mail-traces` (`compose.yaml`; it lasts across deploys, in `/opt/services/mail` on the server too).
Only the failed runs, without values (nothing of a message is kept): what ran, on which rail, how
long, and what threw where. At most 200 a pipeline, the oldest removed first. The tests keep none.

The log line of a step that threw names its run (`runId` beside `traceId`); so does its span in
the monitoring (`turnout.run_id`): every run and each of its stages is a span
(`tkotosz/turnout-opentelemetry`), nested in the request's or the event's span. The run's file is
`var/traces/<pipeline>/<runId>.json`, its pipeline's document in `var/traces/_pipelines/`.

To replay one, copy the pipeline's folder and `_pipelines/` from the server (personal-hub's
`bin/run-fetch <service> <run id>` copies them into its `var/runs/<service>/`), then, here, on
the host:

```sh
vendor/bin/turnout view --traces ../personal-hub/var/runs/mail   # on boards, in the browser
vendor/bin/turnout run <run id> --traces ../personal-hub/var/runs/mail   # as text
```

Locally (`make up`) the runs stay in the local volume: `docker compose --env-file .env.docker exec
mail vendor/bin/turnout runs --failed`.

## Layout and tests

As the Turnout skeleton (see `AGENTS.md`): `src/Domain/` (the mailbox, messages, the Gmail and
files interfaces), `src/Application/<UseCase>/` (`TakePush`, `ReadNewMail`, `WatchMailbox`,
`GetMessage`, `SaveAttachment`, `SendMail`, `ShowStatus`, `ForgetAnnounced`),
`src/Infrastructure/` (PostgreSQL, in memory, Gmail's REST API, Google's push signature, the
files service), and the ways in: `src/Presentation/Http/` (GraphQL, the push endpoint),
`src/Presentation/Cli/` (`db:migrate`, `worker:run`) and `src/Presentation/Events/`. Tests:
`features/` (Behat: the rules, with a stand-in Gmail), `tests/Unit/`, `tests/Ports/`,
`tests/Contract/` (in memory and PostgreSQL), `tests/Adapters/` (the Gmail, push and files
adapters against the services' documented answers), `tests/EndToEnd/`; the layers and the
conventions in `tests/Architecture/`. Every message, address and key in them is made up.
