<?php

namespace App\Integrations\Mail;

use App\Integrations\Contracts\Mailbox;
use App\Models\Integration;
use Closure;
use RuntimeException;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\Folder;

/** Reads the leads@ mailbox over IMAP. */
class ImapMailbox implements Mailbox
{
    /** Enough for a busy minute; the rest follow a minute later. */
    private const AT_ONCE = 50;

    public function eachUnread(Integration $integration, Closure $keep): void
    {
        $client = $this->connect($integration);

        try {
            foreach ($this->folder($client, $integration)->query()->unseen()->leaveUnread()->limit(self::AT_ONCE)->get() as $message) {
                $keep(IncomingMail::fromMessage($message));
                $message->setFlag('Seen');
            }
        } finally {
            $client->disconnect();
        }
    }

    public function check(Integration $integration): void
    {
        $client = $this->connect($integration);
        $this->folder($client, $integration);
        $client->disconnect();
    }

    private function connect(Integration $integration): Client
    {
        $client = (new ClientManager)->make([
            'host' => $integration->setting('host'),
            'port' => (int) $integration->setting('port', '993'),
            'encryption' => $integration->setting('encryption', 'ssl'),
            'validate_cert' => true,
            'username' => $integration->setting('username'),
            'password' => $integration->credential('password'),
            'protocol' => 'imap',
            'timeout' => 10,
        ]);

        return $client->connect();
    }

    private function folder(Client $client, Integration $integration): Folder
    {
        $name = $integration->setting('folder', 'INBOX');

        return $client->getFolderByPath($name) ?? throw new RuntimeException("Folder {$name} not found");
    }
}
