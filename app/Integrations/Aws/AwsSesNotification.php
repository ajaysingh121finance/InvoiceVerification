<?php

declare(strict_types=1);

namespace App\Integrations\Aws;

use Aws\Ses\SesClient;

class AwsSesNotification
{
    public function __construct(private readonly ?SesClient $client = null) {}

    public function send(string $to, string $subject, string $bodyHtml, string $from): array
    {
        if (! $this->client) {
            throw new \RuntimeException('AWS SES is not configured.');
        }

        return $this->client->sendEmail([
            'Source' => $from,
            'Destination' => ['ToAddresses' => [$to]],
            'Message' => [
                'Subject' => ['Charset' => 'UTF-8', 'Data' => $subject],
                'Body' => ['Html' => ['Charset' => 'UTF-8', 'Data' => $bodyHtml]],
            ],
        ])->toArray();
    }
}
